<?php

namespace App\Modules\Admin\Services;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\CockpitMapService;
use App\Modules\Shared\Services\Maps\BaseMapBuilder;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
use App\Modules\Shared\Services\ShipmentGps;
use App\Modules\Shared\Services\UserTimezoneService;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class AdminMapService
{
    public function __construct(private readonly BaseMapBuilder $builder) {}

    private const INACTIVE_SHIPMENTS = [
        OpsCargoBooking::STATUS_DRAFT, OpsCargoBooking::STATUS_CANCELLED,
        OpsCargoBooking::STATUS_DELIVERED, OpsCargoBooking::STATUS_FAILED,
    ];

    public function activeShipments(): Builder
    {
        return OpsCargoBooking::paidSettled()->whereNotIn('cargo_status', self::INACTIVE_SHIPMENTS);
    }

    public function buildCockpitSummaryPayload(?string $focusBookingId = null): array
    {
        $pending = OpsIncidentEscalation::query()
            ->whereIn('approval_status', OpsIncidentEscalation::PENDING_STATUSES)
            ->whereNotNull('cargo_booking_id')
            ->selectRaw('cargo_booking_id, count(*) as pending_tickets')
            ->groupBy('cargo_booking_id');

        $bookings = OpsCargoBooking::query()
            ->select('ops_cargo_bookings.*', 'pending.pending_tickets')
            ->leftJoinSub($pending, 'pending', 'pending.cargo_booking_id', '=', 'ops_cargo_bookings.id')
            ->withExists(['invoices as paid_settled' => fn ($query) => $query->where('payment_status', AdmInvoice::STATUS_PAID_SETTLED)])
            ->with(['shipper:id,name', 'route.originPort', 'route.destinationPort', 'originHub', 'destinationHub',
                'physicalHubEvents' => fn ($query) => $query->limit(1)])
            ->where(fn ($query) => $query
                ->where(fn ($active) => $active->paidSettled()->whereNotIn('cargo_status', self::INACTIVE_SHIPMENTS))
                ->orWhereNotNull('pending.pending_tickets'))
            ->latest('ops_cargo_bookings.created_at')
            ->orderBy('ops_cargo_bookings.id')
            ->get();

        $rows = $bookings->map(fn (OpsCargoBooking $booking): array => $this->cockpitShipment($booking));
        $active = $rows->filter(fn (array $row): bool => $row['active']);
        $actionable = $rows->filter(fn (array $row): bool => $row['pending_tickets'] > 0);
        $focused = $focusBookingId ? $rows->firstWhere('id', $focusBookingId) : null;

        return [
            'role' => 'admin',
            'mode' => 'admin_shipments',
            'default_layer' => 'cargo',
            'generated_at' => now()->format('H:i:s'),
            'focused_booking' => ($focused && $focused['lat'] !== null)
                ? ['id' => $focused['id'], 'tracking_number' => $focused['title']]
                : null,
            'layers' => [
                'cargo' => $this->shipmentLayer(__('Active'), $active),
                'actionable' => $this->shipmentLayer(__('Needs Admin Action'), $actionable),
            ],
        ];
    }

    private function shipmentLayer(string $label, SupportCollection $rows): array
    {
        $items = $rows->filter(fn (array $row): bool => $row['lat'] !== null && $row['lng'] !== null)->values();

        return [
            'label' => $label,
            'description' => '',
            'rows' => $rows->values()->all(),
            'items' => $items->all(),
            'unmapped_count' => $rows->count() - $items->count(),
        ];
    }

    private function cockpitShipment(OpsCargoBooking $booking): array
    {
        $gps = app(ShipmentGps::class)->evidence($booking);
        $entry = $booking->physicalHubEvents->first();
        $timezone = app(UserTimezoneService::class);
        $viewer = Auth::guard('admin')->user();
        $hub = $entry ? [
            'id' => $entry->location_hub_id,
            'name' => $entry->location_name ?? $entry->location_hub_id,
            'latitude' => (float) $entry->latitude,
            'longitude' => (float) $entry->longitude,
            'recorded_at' => $entry->effectiveTimestamp()?->toIso8601String(),
            'display_time' => $timezone->format($entry->effectiveTimestamp(), $viewer, 'd M, H:i T'),
        ] : null;

        if ($gps) {
            $gps['display_time'] = $timezone->format($gps['measured_at'], $viewer, 'd M, H:i T');
        }
        $pin = $gps ?? $hub;
        $pending = (int) $booking->pending_tickets;
        $origin = $booking->originHub?->id ?? $booking->route?->originPort?->id;
        $destination = $booking->destinationHub?->id ?? $booking->route?->destinationPort?->id;

        return [
            'id' => $booking->id,
            'kind' => 'cargo',
            'marker_type' => $pending > 0 ? 'admin_action' : 'cargo',
            'title' => $booking->tracking_number,
            'subtitle' => $booking->shipper?->name ?? __('Shipper'),
            'status' => $booking->cargo_status,
            'active' => $booking->paid_settled && ! in_array($booking->cargo_status, self::INACTIVE_SHIPMENTS, true),
            'pending_tickets' => $pending,
            'meta' => implode(' → ', array_filter([$origin, $destination])),
            'lat' => $pin['latitude'] ?? null,
            'lng' => $pin['longitude'] ?? null,
            'gps' => $gps,
            'hub' => $hub,
            'detail_url' => route('admin.shipments.show', ['booking' => $booking->id], false),
        ];
    }

    /**
     * Sub-menu 1: Routes & Cargo Map across all active paid corridors.
     *
     * @return array<string, mixed>
     */
    public function buildRoutesCargoPayload(?string $focusBookingId = null): array
    {
        $activeBookings = $this->baseBookingQuery()
            ->latest()
            ->limit(60)
            ->get();

        return $this->assembleCargoAndOpsPayload(
            $activeBookings,
            $focusBookingId,
            __('Active cargo shipments & World cross-border corridors')
        );
    }

    /**
     * @return Builder<OpsCargoBooking>
     */
    private function baseBookingQuery(): Builder
    {
        return OpsCargoBooking::with([
            'shipper:id,name',
            'originHub',
            'destinationHub',
            'route.originPort',
            'route.destinationPort',
            'shipmentLegs.fromHub',
            'shipmentLegs.toHub',
            'trackingEvents' => fn ($q) => $q->latestTimeline()->limit(1),
            'positionEvents' => fn ($q) => $q->limit(1),
        ])
            ->paidSettled()
            ->whereNotIn('cargo_status', BaseMapBuilder::TERMINAL_BOOKING_STATUSES);
    }

    /**
     * @param  Collection<int, OpsCargoBooking>  $bookings
     * @return array<string, mixed>
     */
    private function assembleCargoAndOpsPayload(Collection $bookings, ?string $focusBookingId, string $cargoDescription): array
    {
        [$cargoItems, $cargoUnmapped] = $this->builder->mapBookingsToMarkers(
            $bookings,
            fn (OpsCargoBooking $b): string => route('admin.shipments.show', ['booking' => $b->id], false),
            'Inspect Shipment'
        );
        $cargoItems = $this->builder->attachGeometryToItems($cargoItems, $bookings, 'origin_dest_straight');

        $focused = $focusBookingId ? $bookings->firstWhere('id', $focusBookingId) : null;
        if (! $focused && $focusBookingId) {
            $focused = OpsCargoBooking::with([
                'originHub',
                'destinationHub',
                'route.originPort',
                'route.destinationPort',
                'shipmentLegs.fromHub',
                'shipmentLegs.toHub',
            ])->find($focusBookingId);
        }
        $focusedPayload = $focused ? [
            'id' => $focused->id,
            'tracking_number' => $focused->tracking_number,
            'detail_level' => 'hub_straight',
            'geometry' => app(RouteGeometryService::class)->buildBookingGeometryPayload($focused, 'hub_straight'),
        ] : null;

        $operators = OpsOperatorProfile::with('user:id,name,email,status')
            ->orderBy('country_code')
            ->get();

        $allPorts = CockpitMapService::activeHubs()->groupBy(fn (Port $p): string => strtoupper((string) $p->country_code));
        $opsItems = [];
        $opsUnmapped = 0;
        foreach ($operators as $onOp) {
            $cc = strtoupper((string) $onOp->country_code);
            $center = BaseMapBuilder::COUNTRY_CENTERS[$cc] ?? null;
            $countryHubs = $allPorts->get($cc, collect());
            if ($center === null && $countryHubs->isNotEmpty()) {
                $center = [
                    'lat' => (float) $countryHubs->avg('latitude'),
                    'lng' => (float) $countryHubs->avg('longitude'),
                    'zoom' => 6,
                    'name' => $cc,
                ];
            }
            if ($center === null) {
                $opsUnmapped++;

                continue;
            }
            $opsItems[] = [
                'id' => $onOp->id,
                'kind' => 'ops',
                'marker_type' => $onOp->is_on_duty ? 'ops_active' : 'ops_off',
                'title' => $onOp->user?->name ?? $onOp->employee_id,
                'subtitle' => $onOp->employee_id.' · '.$cc,
                'status' => $onOp->is_on_duty ? 'ON_DUTY' : 'OFF_DUTY',
                'meta' => $cc.' · '.__(':count active hubs', ['count' => $countryHubs->count()]),
                'location_source' => __('Country Desk (:country)', ['country' => $cc]),
                'country_code' => $cc,
                'lat' => $center['lat'],
                'lng' => $center['lng'],
                'origin' => null,
                'destination' => null,
                'detail_url' => route('admin.users.show', ['user' => $onOp->user_id], false),
                'detail_label' => __('View Operator'),
            ];
        }

        return [
            'role' => 'admin',
            'mode' => 'routes_cargo',
            'detail_level' => 'origin_dest_straight',
            'default_layer' => 'cargo',
            'focused_booking' => $focusedPayload,
            'generated_at' => now()->format('H:i:s'),
            'hub_anchor' => null,
            'layers' => [
                'cargo' => [
                    'key' => 'cargo',
                    'label' => __('Cargo'),
                    'description' => $cargoDescription,
                    'unmapped_count' => $cargoUnmapped,
                    'items' => $cargoItems,
                ],
                'ops' => [
                    'key' => 'ops',
                    'label' => __('Country Operators'),
                    'description' => __('National Operators and country hub network coverage'),
                    'unmapped_count' => $opsUnmapped,
                    'items' => $opsItems,
                ],
            ],
        ];
    }

    /**
     * Sub-menu 2: Country Operators (ON) -> drill-down into Hubs + Hub Approvals.
     *
     * @return array<string, mixed>
     */
    public function buildNetworkOverviewPayload(?string $countryCode = null): array
    {
        $normalizedCountry = $countryCode ? strtoupper(trim($countryCode)) : null;

        $countryOperators = OpsOperatorProfile::with('user:id,name,email,status')
            ->orderBy('country_code')
            ->get();

        $otherHubs = Port::where('is_active', false)->orWhere('approval_status', '!=', Port::APPROVAL_APPROVED)->get();
        $allHubs = CockpitMapService::activeHubs()->merge($otherHubs)
            ->sortBy([['country_code', 'asc'], ['hub_tier', 'asc']])->values();

        $hubStatsByCountry = $allHubs->groupBy(fn (Port $p): string => strtoupper($p->country_code));

        $countryItems = [];
        foreach ($countryOperators as $onOp) {
            $cc = strtoupper((string) $onOp->country_code);
            $center = BaseMapBuilder::COUNTRY_CENTERS[$cc] ?? null;
            $countryHubs = $hubStatsByCountry->get($cc, collect());

            if ($center === null && $countryHubs->isNotEmpty()) {
                $center = [
                    'lat' => (float) $countryHubs->avg('latitude'),
                    'lng' => (float) $countryHubs->avg('longitude'),
                    'zoom' => 6,
                    'name' => $cc,
                ];
            }

            if ($center === null) {
                continue;
            }

            $activeHubCount = $countryHubs->where('is_active', true)->where('approval_status', Port::APPROVAL_APPROVED)->count();
            $pendingHubCount = $countryHubs->where('approval_status', Port::APPROVAL_PENDING)->count();

            $countryItems[] = [
                'id' => 'on_'.$cc,
                'kind' => 'country_operator',
                'marker_type' => 'country_operator',
                'country_code' => $cc,
                'country_name' => $center['name'],
                'drill_zoom' => $center['zoom'],
                'title' => '['.$cc.'] '.($onOp->user?->name ?? $onOp->employee_id),
                'subtitle' => $onOp->employee_id.' · '.($onOp->user?->email ?? ''),
                'status' => $onOp->is_on_duty ? 'ON_DUTY' : 'OFF_DUTY',
                'meta' => __(':count active hubs', ['count' => $activeHubCount]).($pendingHubCount > 0 ? ' · '.__(':count pending approval', ['count' => $pendingHubCount]) : ''),
                'lat' => $center['lat'],
                'lng' => $center['lng'],
                'origin' => null,
                'destination' => null,
                'detail_url' => route('admin.maps.network', ['country' => $cc], false),
                'detail_label' => __('Drill Down :country', ['country' => $cc]),
            ];
        }

        $filteredHubs = $normalizedCountry
            ? $allHubs->filter(fn (Port $p): bool => strtoupper($p->country_code) === $normalizedCountry)->values()
            : $allHubs;

        $hubItems = $this->builder->mapHubsToMarkers($filteredHubs);

        return [
            'role' => 'admin',
            'mode' => 'network_drilldown',
            'selected_country' => $normalizedCountry,
            'default_layer' => $normalizedCountry ? 'hubs' : 'country_ops',
            'generated_at' => now()->format('H:i:s'),
            'hub_anchor' => null,
            'layers' => [
                'country_ops' => [
                    'key' => 'country_ops',
                    'label' => __('Country Operators (ON)'),
                    'description' => __('Click a Country Operator pin to drill down into regional hubs'),
                    'unmapped_count' => 0,
                    'items' => $countryItems,
                ],
                'hubs' => [
                    'key' => 'hubs',
                    'label' => __('Hub Hierarchy & Proposals'),
                    'description' => $normalizedCountry
                        ? __('Hubs and proposed stations in :country', ['country' => $normalizedCountry])
                        : __('Gateways, Provincial Hubs, Local Hubs, and Pending Proposals'),
                    'unmapped_count' => 0,
                    'items' => $hubItems,
                ],
            ],
        ];
    }
}
