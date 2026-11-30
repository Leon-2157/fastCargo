<?php

namespace App\Modules\Operator\Services;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\Maps\BaseMapBuilder;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
use App\Modules\Shared\Services\UserTimezoneService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class OperatorMapService
{
    public function __construct(private readonly BaseMapBuilder $builder) {}

    /**
     * Operator Overview Map: strictly bookings needing Operator action + active manifests.
     *
     * @return array<string, mixed>
     */
    public function buildCountryOverviewPayload(User $user, ?string $focusBookingId = null): array
    {
        $profile = $user->operatorProfile;

        $actionableBookings = $this->baseCountryBookingQuery($profile)
            ->where(function (Builder $query): void {
                $query->where('cargo_status', OpsCargoBooking::STATUS_DRAFT)
                    ->orWhereHas('shipmentLegs', function (Builder $legQuery): void {
                        $legQuery->whereNotIn('status', [
                            OpsShipmentLeg::STATUS_COMPLETED,
                            OpsShipmentLeg::STATUS_CANCELLED,
                        ])
                            ->where(function (Builder $actionQuery): void {
                                $actionQuery->whereIn('status', [
                                    OpsShipmentLeg::STATUS_PENDING,
                                    OpsShipmentLeg::STATUS_ASSIGNED,
                                ])
                                    ->orWhere(function (Builder $handoverQuery): void {
                                        $handoverQuery->where('status', OpsShipmentLeg::STATUS_ARRIVED_HUB)
                                            ->where('leg_type', '!=', OpsShipmentLeg::TYPE_LAST_MILE);
                                    })
                                    ->orWhere(function (Builder $epodQuery): void {
                                        $epodQuery->where('leg_type', OpsShipmentLeg::TYPE_LAST_MILE)
                                            ->whereIn('status', [
                                                OpsShipmentLeg::STATUS_IN_TRANSIT,
                                                OpsShipmentLeg::STATUS_ARRIVED_HUB,
                                            ]);
                                    })
                                    ->orWhereIn('sla_status', ['WARNING', 'BREACHED']);
                            });
                    });
            })
            ->latest()
            ->limit(80)
            ->get();

        $countryCode = strtoupper((string) ($profile?->country_code ?? 'ID'));

        return $this->assembleCountryPayload(
            $profile,
            $actionableBookings,
            $focusBookingId,
            __('Actionable cargo shipments requiring operator dispatch, handover, or ePOD in :country', ['country' => $countryCode])
        );
    }

    /**
     * Unified Country Routes, Cargo & Manifest Map.
     *
     * @return array<string, mixed>
     */
    public function buildCountryRoutesPayload(User $user, ?string $focusBookingId = null): array
    {
        $profile = $user->operatorProfile;

        $countryBookings = $this->baseCountryBookingQuery($profile)
            ->latest()
            ->limit(80)
            ->get();

        $countryCode = strtoupper((string) ($profile?->country_code ?? 'ID'));

        return $this->assembleCountryPayload(
            $profile,
            $countryBookings,
            $focusBookingId,
            __('Domestic, export, and import corridors for :country', ['country' => $countryCode])
        );
    }

    /**
     * @return Builder<OpsCargoBooking>
     */
    private function baseCountryBookingQuery(?OpsOperatorProfile $profile): Builder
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
            ->forOperatorCountry($profile)
            ->paidSettled()
            ->whereNotIn('cargo_status', BaseMapBuilder::TERMINAL_BOOKING_STATUSES);
    }

    /**
     * @param  Collection<int, OpsCargoBooking>  $bookings
     * @return array<string, mixed>
     */
    private function assembleCountryPayload(
        ?OpsOperatorProfile $profile,
        Collection $bookings,
        ?string $focusBookingId,
        string $cargoDescription
    ): array {
        $countryCode = strtoupper((string) ($profile?->country_code ?? 'ID'));
        $center = BaseMapBuilder::COUNTRY_CENTERS[$countryCode] ?? ['lat' => -1.5, 'lng' => 107.0, 'zoom' => 5, 'name' => $countryCode];

        [$cargoItems, $cargoUnmapped] = $this->builder->mapBookingsToMarkers(
            $bookings,
            fn (OpsCargoBooking $b): string => route('operator.bookings.show', ['booking' => $b->id], false),
            'Manage Booking'
        );
        $cargoItems = $this->builder->attachGeometryToItems($cargoItems, $bookings, 'hub_straight');

        $manifests = OpsManifest::with([
            'originPort',
            'destinationPort',
            'fleetTelemetries' => fn ($q) => $q->latest('recorded_at')->limit(1),
        ])
            ->forOperatorCountry($profile)
            ->whereIn('status', [
                ...OpsManifest::LOADING_STATUSES,
                OpsManifest::STATUS_LOCKED_SEALED,
                OpsManifest::STATUS_SAILING,
                OpsManifest::STATUS_ARRIVED,
            ])
            ->latest()
            ->limit(60)
            ->get();

        [$manifestItems, $manifestUnmapped] = $this->builder->mapManifestsToMarkers($manifests);

        $focused = $focusBookingId ? $bookings->firstWhere('id', $focusBookingId) : null;
        if (! $focused && $focusBookingId) {
            $focused = OpsCargoBooking::with(['originHub', 'destinationHub', 'route.originPort', 'route.destinationPort', 'shipmentLegs.fromHub', 'shipmentLegs.toHub'])
                ->forOperatorCountry($profile)
                ->find($focusBookingId);
        }
        $focusedPayload = $focused ? [
            'id' => $focused->id,
            'tracking_number' => $focused->tracking_number,
            'detail_level' => 'detailed',
            'geometry' => app(RouteGeometryService::class)->buildBookingGeometryPayload($focused, 'detailed'),
        ] : null;

        return [
            'role' => 'operator_country',
            'mode' => 'country_routes',
            'departure_weather' => $this->departureWeather($manifests, $profile?->user),
            'detail_level' => 'hub_straight',
            'focus_country' => $countryCode,
            'country_center' => $center,
            'default_layer' => 'cargo',
            'focused_booking' => $focusedPayload,
            'generated_at' => now()->format('H:i:s'),
            'hub_anchor' => null,
            'layers' => [
                'cargo' => [
                    'key' => 'cargo',
                    'label' => __('Country Cargo'),
                    'description' => $cargoDescription,
                    'unmapped_count' => $cargoUnmapped,
                    'items' => $cargoItems,
                ],
                'manifest' => [
                    'key' => 'manifest',
                    'label' => __('Manifest'),
                    'description' => __('Active manifests, vessel voyages, and hub corridors for :country', ['country' => $countryCode]),
                    'unmapped_count' => $manifestUnmapped,
                    'items' => $manifestItems,
                ],
            ],
        ];
    }

    private function departureWeather(Collection $manifests, ?User $viewer): array
    {
        $weather = app(DepartureForecast::class);
        $timezone = app(UserTimezoneService::class);
        $hubs = [];
        foreach ($manifests->sortBy(fn (OpsManifest $manifest) => $manifest->plannedDeparture()?->timestamp ?? PHP_INT_MAX) as $manifest) {
            $forecast = $weather->forManifest($manifest);
            if (! ($forecast['available'] ?? false)) {
                continue;
            }
            $hub = $manifest->originPort;
            $hubs[$hub->id] ??= [
                'hub_id' => $hub->id,
                'name' => $hub->name,
                'lat' => (float) $hub->latitude,
                'lng' => (float) $hub->longitude,
                'departures' => [],
            ];
            $hubs[$hub->id]['departures'][] = [
                'manifest' => $manifest->manifest_number,
                'url' => route('operator.manifests.show', $manifest->id, false),
                'source' => $forecast['source'],
                'condition' => $forecast['condition'],
                'category' => $forecast['category'],
                'valid_at' => $forecast['time']->toIso8601String(),
                'valid_display' => $timezone->format($forecast['time'], $viewer, 'd M, H:i T'),
                'fetched_at' => $forecast['fetched_at'],
                'fetched_display' => $timezone->format($forecast['fetched_at'], $viewer, 'd M, H:i T'),
            ];
        }

        return array_values($hubs);
    }

    /**
     * Country Hubs & Coverage Radius Map.
     *
     * @return array<string, mixed>
     */
    public function buildCountryHubsPayload(User $user): array
    {
        $profile = $user->operatorProfile;
        $countryCode = strtoupper((string) ($profile?->country_code ?? 'ID'));
        $center = BaseMapBuilder::COUNTRY_CENTERS[$countryCode] ?? ['lat' => -1.5, 'lng' => 107.0, 'zoom' => 5, 'name' => $countryCode];

        $hubs = Port::query()
            ->where('country_code', $countryCode)
            ->orderBy('hub_tier')
            ->orderBy('name')
            ->get();

        $hubItems = $this->builder->mapHubsToMarkers($hubs);

        return [
            'role' => 'operator_country',
            'mode' => 'country_hubs',
            'focus_country' => $countryCode,
            'country_center' => $center,
            'default_layer' => 'hubs',
            'generated_at' => now()->format('H:i:s'),
            'hub_anchor' => null,
            'layers' => [
                'hubs' => [
                    'key' => 'hubs',
                    'label' => __('Hubs & Radius'),
                    'description' => __('Gateway, Provincial, Local, and Pending Hubs in :country', ['country' => $countryCode]),
                    'unmapped_count' => 0,
                    'items' => $hubItems,
                ],
            ],
        ];
    }
}
