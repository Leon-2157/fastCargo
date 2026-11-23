<?php

namespace App\Modules\Operator\Services;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\Maps\BaseMapBuilder;
use App\Modules\Shared\Services\Maps\RouteGeometryService;

class OperatorMapService
{
    public function __construct(private readonly BaseMapBuilder $builder) {}

    /**
     * PJH single-hub operational map centered on their assigned hub with service radius.
     *
     * @return array<string, mixed>
     */
    public function buildHubOperatorPayload(User $user, ?string $focusBookingId = null): array
    {
        $profile = $user->operatorProfile()->with('hub')->first();
        $hubAnchor = null;

        if ($profile?->hub) {
            $hubAnchor = [
                'id' => $profile->hub->id,
                'name' => $profile->hub->name,
                'city' => $profile->hub->city,
                'lat' => (float) $profile->hub->latitude,
                'lng' => (float) $profile->hub->longitude,
                'radius_km' => (float) ($profile->hub->service_radius_km ?? 50.0),
            ];
        }

        $manifests = OpsManifest::with([
            'originPort',
            'destinationPort',
            'fleetTelemetries' => fn ($q) => $q->latest('recorded_at')->limit(1),
        ])
            ->forOperatorHub($profile)
            ->whereIn('status', [
                OpsManifest::STATUS_PREPARING,
                OpsManifest::STATUS_LOCKED_SEALED,
                OpsManifest::STATUS_SAILING,
                OpsManifest::STATUS_ARRIVED,
            ])
            ->latest()
            ->limit(60)
            ->get();

        [$manifestItems, $manifestUnmapped] = $this->builder->mapManifestsToMarkers($manifests);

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
            ->forOperatorHub($profile)
            ->paidSettled()
            ->whereNotIn('cargo_status', BaseMapBuilder::TERMINAL_BOOKING_STATUSES)
            ->latest()
            ->limit(60)
            ->get();

        [$cargoItems, $cargoUnmapped] = $this->builder->mapBookingsToMarkers(
            $activeBookings,
            fn (OpsCargoBooking $b): string => route('operator.bookings.show', ['booking' => $b->id], false),
            'Review Booking'
        );
        $cargoItems = $this->builder->attachGeometryToItems($cargoItems, $activeBookings, 'hub_straight');

        $focused = $focusBookingId ? $activeBookings->firstWhere('id', $focusBookingId) : null;
        if (! $focused && $focusBookingId) {
            $focused = OpsCargoBooking::with(['originHub', 'destinationHub', 'route.originPort', 'route.destinationPort', 'shipmentLegs.fromHub', 'shipmentLegs.toHub'])
                ->forOperatorHub($profile)
                ->find($focusBookingId);
        }
        $focusedPayload = $focused ? [
            'id' => $focused->id,
            'tracking_number' => $focused->tracking_number,
            'detail_level' => 'detailed',
            'geometry' => app(RouteGeometryService::class)->buildBookingGeometryPayload($focused, 'detailed'),
        ] : null;

        return [
            'role' => 'operator',
            'mode' => 'single_hub',
            'detail_level' => 'hub_straight',
            'default_layer' => 'manifest',
            'focused_booking' => $focusedPayload,
            'generated_at' => now()->format('H:i:s'),
            'hub_anchor' => $hubAnchor,
            'layers' => [
                'manifest' => [
                    'key' => 'manifest',
                    'label' => 'Manifest',
                    'description' => 'Active station manifests, fleet telemetry, and hub corridors',
                    'unmapped_count' => $manifestUnmapped,
                    'items' => $manifestItems,
                ],
                'cargo' => [
                    'key' => 'cargo',
                    'label' => 'Cargo',
                    'description' => 'Consignments awaiting approval, customs check, or transit',
                    'unmapped_count' => $cargoUnmapped,
                    'items' => $cargoItems,
                ],
            ],
        ];
    }

    /**
     * ON Sub-menu 1: Country Routes & Cargo Map + Fallback Queue.
     *
     * @return array<string, mixed>
     */
    public function buildCountryRoutesPayload(User $user, ?string $focusBookingId = null): array
    {
        $profile = $user->operatorProfile;
        $countryCode = strtoupper((string) ($profile?->country_code ?? 'ID'));
        $center = BaseMapBuilder::COUNTRY_CENTERS[$countryCode] ?? ['lat' => -1.5, 'lng' => 107.0, 'zoom' => 5, 'name' => $countryCode];

        $countryBookings = OpsCargoBooking::with([
            'shipper:id,name',
            'originHub',
            'destinationHub',
            'route.originPort',
            'route.destinationPort',
            'shipmentLegs.fromHub',
            'shipmentLegs.toHub',
            'trackingEvents' => fn ($q) => $q->latest('event_timestamp')->limit(1),
        ])
            ->forOperatorCountry($profile)
            ->paidSettled()
            ->whereNotIn('cargo_status', BaseMapBuilder::TERMINAL_BOOKING_STATUSES)
            ->latest()
            ->limit(80)
            ->get();

        $fallbackBookings = $countryBookings->filter(
            fn (OpsCargoBooking $b): bool => $profile !== null && $b->assigned_operator_id === $profile->id
        )->values();

        [$cargoItems, $cargoUnmapped] = $this->builder->mapBookingsToMarkers(
            $countryBookings,
            fn (OpsCargoBooking $b): string => route('operator.country.bookings.show', ['booking' => $b->id], false),
            'Manage Booking'
        );
        $cargoItems = $this->builder->attachGeometryToItems($cargoItems, $countryBookings, 'hub_straight');

        [$fallbackItems, $fallbackUnmapped] = $this->builder->mapBookingsToMarkers(
            $fallbackBookings,
            fn (): string => route('operator.country.fallback.index', [], false),
            'Handle Fallback'
        );
        $fallbackItems = $this->builder->attachGeometryToItems($fallbackItems, $fallbackBookings, 'hub_straight');

        $focused = $focusBookingId ? $countryBookings->firstWhere('id', $focusBookingId) : null;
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
                    'label' => 'Country Cargo',
                    'description' => "Domestic, export, and import corridors for {$countryCode}",
                    'unmapped_count' => $cargoUnmapped,
                    'items' => $cargoItems,
                ],
                'fallback' => [
                    'key' => 'fallback',
                    'label' => 'Empty-Hub Fallback',
                    'description' => "Shipments routed to hubs without an active PJH in {$countryCode}",
                    'unmapped_count' => $fallbackUnmapped,
                    'items' => $fallbackItems,
                ],
            ],
        ];
    }

    /**
     * ON Sub-menu 2: Country Hubs & PJH Monitor.
     *
     * @return array<string, mixed>
     */
    public function buildCountryHubsPayload(User $user): array
    {
        $profile = $user->operatorProfile;
        $countryCode = strtoupper((string) ($profile?->country_code ?? 'ID'));
        $center = BaseMapBuilder::COUNTRY_CENTERS[$countryCode] ?? ['lat' => -1.5, 'lng' => 107.0, 'zoom' => 5, 'name' => $countryCode];

        $hubs = Port::with(['operatorProfiles.user:id,name,status'])
            ->where('country_code', $countryCode)
            ->orderBy('hub_tier')
            ->orderBy('name')
            ->get();

        $hubItems = $this->builder->mapHubsToMarkers($hubs);

        $pjhOperators = OpsOperatorProfile::with(['user:id,name,email,status', 'hub'])
            ->where('scope_level', OpsOperatorProfile::SCOPE_HUB_OPERATOR)
            ->where('country_code', $countryCode)
            ->get();

        [$pjhItems, $pjhUnmapped] = $this->builder->mapHubOperatorsToMarkers($pjhOperators, false);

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
                    'label' => 'Hubs & Radius',
                    'description' => "Gateway, Provincial, Local, and Pending Hubs in {$countryCode}",
                    'unmapped_count' => 0,
                    'items' => $hubItems,
                ],
                'pjh' => [
                    'key' => 'pjh',
                    'label' => 'PJH Officers',
                    'description' => "Duty status and station placement of PJH officers in {$countryCode}",
                    'unmapped_count' => $pjhUnmapped,
                    'items' => $pjhItems,
                ],
            ],
        ];
    }
}
