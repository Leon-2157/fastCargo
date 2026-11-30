<?php

namespace App\Modules\Shared\Services\Maps;

use App\Modules\Customer\Services\CustomerDashboardActivity;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
use Illuminate\Support\Collection;

class BaseMapBuilder
{
    public const TERMINAL_BOOKING_STATUSES = ['DELIVERED', 'CANCELLED'];

    public function __construct(
        private ?MapMarkerFormatter $formatter = null,
    ) {}

    /**
     * @var array<string, array{lat: float, lng: float, zoom: int, name: string}>
     */
    public const COUNTRY_CENTERS = [
        'ID' => ['lat' => -2.5489, 'lng' => 113.9213, 'zoom' => 5, 'name' => 'Indonesia'],
        'SG' => ['lat' => 1.3521, 'lng' => 103.8198, 'zoom' => 11, 'name' => 'Singapore'],
        'MY' => ['lat' => 3.5500, 'lng' => 102.2000, 'zoom' => 7, 'name' => 'Malaysia'],
        'TH' => ['lat' => 13.7563, 'lng' => 100.5018, 'zoom' => 6, 'name' => 'Thailand'],
        'VN' => ['lat' => 16.0544, 'lng' => 108.2022, 'zoom' => 6, 'name' => 'Vietnam'],
        'PH' => ['lat' => 14.5995, 'lng' => 120.9842, 'zoom' => 6, 'name' => 'Philippines'],
        'MM' => ['lat' => 18.5000, 'lng' => 96.2000, 'zoom' => 6, 'name' => 'Myanmar'],
        'KH' => ['lat' => 12.5657, 'lng' => 104.9910, 'zoom' => 7, 'name' => 'Cambodia'],
        'LA' => ['lat' => 18.5000, 'lng' => 103.8000, 'zoom' => 6, 'name' => 'Laos'],
        'BN' => ['lat' => 4.9031, 'lng' => 114.9398, 'zoom' => 10, 'name' => 'Brunei'],
    ];

    public static function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadiusKm = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * (sin($dLng / 2) ** 2);

        return round($earthRadiusKm * 2 * atan2(sqrt($a), sqrt(1 - $a)), 2);
    }

    /**
     * @param  Collection<int, OpsCargoBooking>  $bookings
     * @param  callable(OpsCargoBooking): string  $urlResolver
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    public function mapBookingsToMarkers(
        Collection $bookings,
        callable $urlResolver,
        string $detailLabel,
        bool $maskCustomerCoords = false,
        ?callable $position = null,
    ): array {
        $rawItems = [];
        $unmapped = 0;
        $liveByBooking = app(LiveTelemetryCacheService::class)->getManyForBookings(
            $bookings->pluck('id')->all(),
            $maskCustomerCoords
        );

        foreach ($bookings as $booking) {
            $originPort = $booking->originHub ?? $booking->route?->originPort;
            $destPort = $booking->destinationHub ?? $booking->route?->destinationPort;
            $latestEvent = $booking->trackingEvents->first();
            $positionEvent = $booking->positionEvents->first();
            $live = $liveByBooking[$booking->id] ?? null;
            if (is_array($live) && isset($live['latitude'], $live['longitude'])) {
                $lat = (float) $live['latitude'];
                $lng = (float) $live['longitude'];
                $source = $maskCustomerCoords ? __('Hub Masked Telemetry') : match ($live['position_source'] ?? null) {
                    'device_gps' => __('tracking.positions.device_gps'),
                    'simulation' => __('tracking.positions.simulation'),
                    default => __('Live Telemetry'),
                };
            } elseif ($positionEvent && ! $maskCustomerCoords) {
                $lat = (float) $positionEvent->latitude;
                $lng = (float) $positionEvent->longitude;
                $source = __('tracking.positions.'.$positionEvent->location_source);
            } elseif (! $maskCustomerCoords && $booking->origin_lat !== null && $booking->origin_lng !== null) {
                $lat = (float) $booking->origin_lat;
                $lng = (float) $booking->origin_lng;
                $source = __('tracking.planned_origin');
            } else {
                $lat = $originPort ? (float) $originPort->latitude : null;
                $lng = $originPort ? (float) $originPort->longitude : null;
                $source = __('tracking.planned_origin');
            }

            if ($lat === null || $lng === null) {
                $unmapped++;

                continue;
            }

            $activeLeg = $booking->shipmentLegs->firstWhere('status', OpsShipmentLeg::STATUS_IN_TRANSIT)
                ?? $booking->shipmentLegs->firstWhere('status', OpsShipmentLeg::STATUS_ARRIVED_HUB)
                ?? $booking->shipmentLegs->firstWhere('status', OpsShipmentLeg::STATUS_ASSIGNED);
            $transportMode = $live['transport_mode']
                ?? $activeLeg?->transport_mode
                ?? $booking->route?->transport_mode
                ?? ($booking->service_tier === OpsCargoBooking::SERVICE_TIER_EXPRESS ? OpsShipmentLeg::MODE_AIR : OpsShipmentLeg::MODE_SEA);
            $heading = (float) ($live['heading_degrees'] ?? 0.0);
            $liveInTransit = is_array($live) && ($live['status'] ?? null) === OpsShipmentLeg::STATUS_IN_TRANSIT;
            $isMoving = $liveInTransit || in_array($booking->cargo_status, [
                OpsCargoBooking::STATUS_SAILING,
                OpsCargoBooking::STATUS_IN_TRANSIT,
                'OUT_FOR_DELIVERY',
            ], true);

            $formatter = $this->formatter();
            $activity = app(CustomerDashboardActivity::class);
            $corridor = ($originPort?->id ?? __('Origin')).' -> '.($destPort?->id ?? __('Dest'));
            $shipperName = $booking->shipper?->name ?? __('Shipper');

            $rawItems[] = [
                'id' => $booking->id,
                'kind' => 'cargo',
                'marker_type' => $booking->cargo_status === OpsCargoBooking::STATUS_DELIVERED ? 'delivered' : 'cargo',
                'transport_mode' => $transportMode,
                ...($position ? $position($booking, $live) : []),
                'heading' => $heading,
                'is_moving' => $isMoving,
                'title' => $booking->tracking_number,
                'subtitle' => $shipperName.' · '.__(str_replace('_', ' ', (string) $booking->booking_type)),
                'status' => $booking->cargo_status,
                'meta' => $corridor.' · '.($latestEvent ? $activity->localizeNotificationText($latestEvent->description()) : __('Awaiting telemetry')),
                'location_source' => $source,
                'lat' => $lat,
                'lng' => $lng,
                'origin' => $formatter->formatPortPoint($originPort),
                'destination' => $formatter->formatPortPoint($destPort),
                'detail_url' => $urlResolver($booking),
                'detail_label' => __($detailLabel),
            ];
        }

        return [$this->applyOverlapOffsets($rawItems), $unmapped];
    }

    /**
     * @param  Collection<int, OpsManifest>  $manifests
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    public function mapManifestsToMarkers(Collection $manifests): array
    {
        $rawItems = [];
        $unmapped = 0;

        foreach ($manifests as $manifest) {
            $originPort = $manifest->originPort;
            $destPort = $manifest->destinationPort;
            $telemetry = $manifest->fleetTelemetries->first();

            $lat = null;
            $lng = null;
            $source = __('Origin Hub');

            if ($telemetry) {
                $lat = (float) $telemetry->latitude;
                $lng = (float) $telemetry->longitude;
                $source = __('Live Telemetry');
            } elseif ($manifest->status === OpsManifest::STATUS_SAILING && $originPort && $destPort) {
                $lat = ((float) $originPort->latitude + (float) $destPort->latitude) / 2;
                $lng = ((float) $originPort->longitude + (float) $destPort->longitude) / 2;
                $source = __('Corridor Midpoint');
            } elseif ($manifest->status === OpsManifest::STATUS_ARRIVED && $destPort) {
                $lat = (float) $destPort->latitude;
                $lng = (float) $destPort->longitude;
                $source = __('Destination Port');
            } elseif ($originPort) {
                $lat = (float) $originPort->latitude;
                $lng = (float) $originPort->longitude;
            }

            if ($lat === null || $lng === null) {
                $unmapped++;

                continue;
            }

            $formatter = $this->formatter();
            $corridor = ($originPort?->id ?? '-').' -> '.($destPort?->id ?? '-');
            $etaLabel = $manifest->arrival_eta ? $manifest->arrival_eta->format('d M H:i') : __('TBD');
            $manifestMode = strtoupper((string) ($manifest->transport_mode ?? ''));
            if (! in_array($manifestMode, [OpsShipmentLeg::MODE_SEA, OpsShipmentLeg::MODE_AIR, OpsShipmentLeg::MODE_TRUCK], true)) {
                $manifestMode = match ($originPort?->port_type) {
                    'AIRPORT' => OpsShipmentLeg::MODE_AIR,
                    'LAND_HUB' => OpsShipmentLeg::MODE_TRUCK,
                    default => OpsShipmentLeg::MODE_SEA,
                };
            }

            $rawItems[] = [
                'id' => $manifest->id,
                'kind' => 'manifest',
                'marker_type' => 'manifest',
                'transport_mode' => $manifestMode,
                'heading' => (float) ($telemetry?->heading_degrees ?? 0.0),
                'is_moving' => $manifest->status === OpsManifest::STATUS_SAILING,
                'title' => $manifest->manifest_number,
                'subtitle' => $manifest->vessel_or_vehicle_name.' ('.$manifest->voyage_number.')',
                'status' => $manifest->status,
                'meta' => $corridor.' · '.__('ETA :eta', ['eta' => $etaLabel]),
                'location_source' => $source,
                'lat' => $lat,
                'lng' => $lng,
                'origin' => $formatter->formatPortPoint($originPort),
                'destination' => $formatter->formatPortPoint($destPort),
                'detail_url' => route('operator.manifests.show', ['manifest' => $manifest->id], false),
                'detail_label' => __('Manage Manifest'),
            ];
        }

        return [$this->applyOverlapOffsets($rawItems), $unmapped];
    }

    /**
     * @param  Collection<int, OpsOperatorProfile>  $operators
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    public function mapHubOperatorsToMarkers(Collection $operators, bool $includeAdminUrl = true): array
    {
        return $this->formatter()->formatOperatorMarkers($operators, $includeAdminUrl);
    }

    /**
     * @param  Collection<int, Port>  $hubs
     * @return list<array<string, mixed>>
     */
    public function mapHubsToMarkers(Collection $hubs): array
    {
        return $this->formatter()->formatHubMarkers($hubs);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public function applyOverlapOffsets(array $items): array
    {
        return $this->formatter()->applyOverlapOffsets($items);
    }

    /**
     * Attach role-scoped route geometry payloads to booking marker items.
     *
     * @param  list<array<string, mixed>>  $items
     * @param  Collection<int, OpsCargoBooking>  $bookings
     * @return list<array<string, mixed>>
     */
    public function attachGeometryToItems(array $items, Collection $bookings, string $detailLevel): array
    {
        $byId = $bookings->keyBy('id');
        $geom = app(RouteGeometryService::class);

        return array_map(function (array $item) use ($byId, $geom, $detailLevel): array {
            $booking = $byId->get($item['id'] ?? '');
            if ($booking instanceof OpsCargoBooking) {
                $item['route_geometry'] = $geom->buildBookingGeometryPayload($booking, $detailLevel);
            }

            return $item;
        }, $items);
    }

    private function formatter(): MapMarkerFormatter
    {
        return $this->formatter ??= new MapMarkerFormatter;
    }
}
