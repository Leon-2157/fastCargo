<?php

namespace App\Modules\Admin\Services;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\CockpitMapService;
use App\Modules\Shared\Services\Maps\BaseMapBuilder;
use App\Modules\Shared\Services\Maps\RouteGeometryService;

class AdminMapService
{
    public function __construct(private readonly BaseMapBuilder $builder) {}

    /**
     * Build summary map layers for Admin Governance Cockpit without cluttered User pins.
     *
     * @return array<string, mixed>
     */
    public function buildCockpitSummaryPayload(?string $focusBookingId = null): array
    {
        return $this->buildRoutesCargoPayload($focusBookingId);
    }

    /**
     * Sub-menu 1: Routes & Cargo Map across ASEAN corridors.
     *
     * @return array<string, mixed>
     */
    public function buildRoutesCargoPayload(?string $focusBookingId = null): array
    {
        $activeBookings = OpsCargoBooking::with([
            'shipper:id,name',
            'originHub',
            'destinationHub',
            'route.originPort',
            'route.destinationPort',
            'shipmentLegs.fromHub',
            'shipmentLegs.toHub',
            'trackingEvents' => fn ($q) => $q->latest('event_timestamp')->limit(1),
        ])
            ->paidSettled()
            ->whereNotIn('cargo_status', BaseMapBuilder::TERMINAL_BOOKING_STATUSES)
            ->latest()
            ->limit(60)
            ->get();

        [$cargoItems, $cargoUnmapped] = $this->builder->mapBookingsToMarkers(
            $activeBookings,
            fn (OpsCargoBooking $b): string => route('tracking.public', ['trackingNumber' => $b->tracking_number], false),
            'Open Public Tracking'
        );
        $cargoItems = $this->builder->attachGeometryToItems($cargoItems, $activeBookings, 'origin_dest_straight');

        $focused = $focusBookingId ? $activeBookings->firstWhere('id', $focusBookingId) : null;
        if (! $focused && $focusBookingId) {
            $focused = OpsCargoBooking::with(['originHub', 'destinationHub', 'route.originPort', 'route.destinationPort', 'shipmentLegs.fromHub', 'shipmentLegs.toHub'])
                ->find($focusBookingId);
        }
        $focusedPayload = $focused ? [
            'id' => $focused->id,
            'tracking_number' => $focused->tracking_number,
            'detail_level' => 'hub_straight',
            'geometry' => app(RouteGeometryService::class)->buildBookingGeometryPayload($focused, 'hub_straight'),
        ] : null;

        $operators = OpsOperatorProfile::with(['user:id,name,email,status', 'hub'])
            ->where('scope_level', OpsOperatorProfile::SCOPE_HUB_OPERATOR)
            ->latest()
            ->get();

        [$opsItems, $opsUnmapped] = $this->builder->mapHubOperatorsToMarkers($operators, true);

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
                    'label' => 'Cargo',
                    'description' => 'Active cargo shipments & ASEAN cross-border corridors',
                    'unmapped_count' => $cargoUnmapped,
                    'items' => $cargoItems,
                ],
                'ops' => [
                    'key' => 'ops',
                    'label' => 'Hub Officers',
                    'description' => 'On-duty Hub Officers (PJH) and terminal station coverage',
                    'unmapped_count' => $opsUnmapped,
                    'items' => $opsItems,
                ],
            ],
        ];
    }

    /**
     * Sub-menu 2: Country Operators (ON) -> drill-down into Hubs & PJH + Hub Approvals.
     *
     * @return array<string, mixed>
     */
    public function buildNetworkOverviewPayload(?string $countryCode = null): array
    {
        $normalizedCountry = $countryCode ? strtoupper(trim($countryCode)) : null;

        $countryOperators = OpsOperatorProfile::with('user:id,name,email,status')
            ->where('scope_level', OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR)
            ->orderBy('country_code')
            ->get();

        $otherHubs = Port::where('is_active', false)->orWhere('approval_status', '!=', Port::APPROVAL_APPROVED)->get();
        $allHubs = CockpitMapService::activeHubs()->merge($otherHubs)
            ->load('operatorProfiles.user:id,name,status')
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
                'meta' => $activeHubCount.' active hubs'.($pendingHubCount > 0 ? ' · '.$pendingHubCount.' pending approval' : ''),
                'lat' => $center['lat'],
                'lng' => $center['lng'],
                'origin' => null,
                'destination' => null,
                'detail_url' => route('admin.maps.network', ['country' => $cc], false),
                'detail_label' => 'Drill Down '.$cc,
            ];
        }

        $filteredHubs = $normalizedCountry
            ? $allHubs->filter(fn (Port $p): bool => strtoupper($p->country_code) === $normalizedCountry)->values()
            : $allHubs;

        $hubItems = $this->builder->mapHubsToMarkers($filteredHubs);

        $pjhOperators = OpsOperatorProfile::with(['user:id,name,email,status', 'hub'])
            ->where('scope_level', OpsOperatorProfile::SCOPE_HUB_OPERATOR)
            ->when($normalizedCountry, fn ($q) => $q->where('country_code', $normalizedCountry))
            ->get();

        [$pjhItems, $pjhUnmapped] = $this->builder->mapHubOperatorsToMarkers($pjhOperators, true);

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
                    'label' => 'Country Operators (ON)',
                    'description' => 'Click a Country Operator pin to drill down into regional hubs and PJH officers',
                    'unmapped_count' => 0,
                    'items' => $countryItems,
                ],
                'hubs' => [
                    'key' => 'hubs',
                    'label' => 'Hub Hierarchy & Proposals',
                    'description' => $normalizedCountry
                        ? "Hubs and proposed stations in {$normalizedCountry}"
                        : 'Gateways, Provincial Hubs, Local Hubs, and Pending Proposals',
                    'unmapped_count' => 0,
                    'items' => $hubItems,
                ],
                'pjh' => [
                    'key' => 'pjh',
                    'label' => 'Hub Officers (PJH)',
                    'description' => $normalizedCountry
                        ? "Hub Officers on station in {$normalizedCountry}"
                        : 'Assigned Hub Officers across operational terminals',
                    'unmapped_count' => $pjhUnmapped,
                    'items' => $pjhItems,
                ],
            ],
        ];
    }
}
