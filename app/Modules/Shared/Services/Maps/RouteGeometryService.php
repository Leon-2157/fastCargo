<?php

namespace App\Modules\Shared\Services\Maps;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\RouteGeometryCache;
use App\Modules\Shared\Services\CountryDirectoryService;
use App\Modules\Shared\Services\Geo\IslandReachabilityService;
use App\Modules\Shared\Services\Routing\CorridorGraphResolver;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Predis\Connection\ConnectionException;
use Throwable;

#[Scoped]
class RouteGeometryService
{
    private array $segments = [];

    private ?IslandReachabilityService $islandsService = null;

    public function __construct(
        private ?RouteGeometryMath $math = null,
    ) {}

    /**
     * @return array{coordinates: list<array{0: float, 1: float}>, distance_km: float, provider: string}
     */
    public function resolveSegment(string $mode, float $fromLat, float $fromLng, float $toLat, float $toLng): array
    {
        $normalizedMode = $this->normalizeMode($mode);
        $fLat = round($fromLat, 4);
        $fLng = round($fromLng, 4);
        $tLat = round($toLat, 4);
        $tLng = round($toLng, 4);

        if (abs($fLat - $tLat) < 0.0002 && abs($fLng - $tLng) < 0.0002) {
            return [
                'coordinates' => [[$fLng, $fLat], [$tLng, $tLat]],
                'distance_km' => 0.0,
                'provider' => 'FALLBACK',
            ];
        }

        $cacheKey = sprintf('%s:%.4f,%.4f:%.4f,%.4f', $normalizedMode, $fLat, $fLng, $tLat, $tLng);
        if (isset($this->segments[$cacheKey])) {
            return $this->segments[$cacheKey];
        }

        $resolve = fn (): array => $this->loadSegment($cacheKey, $normalizedMode, $fLat, $fLng, $tLat, $tLng);

        try {
            $cached = Cache::get('route_geom:'.$cacheKey);
            if (is_array($cached) && isset($cached['coordinates'], $cached['provider']) && ! $this->isUncacheableFallback($cached)) {
                return $this->segments[$cacheKey] = $cached;
            }

            $resolved = $resolve();
            if (! $this->isUncacheableFallback($resolved)) {
                $this->segments[$cacheKey] = $resolved;
                Cache::put('route_geom:'.$cacheKey, $resolved, now()->addMinutes(15));
            }

            return $resolved;
        } catch (\RedisException|ConnectionException) {
            if (isset($this->segments[$cacheKey])) {
                return $this->segments[$cacheKey];
            }

            $resolved = $resolve();
            if (! $this->isUncacheableFallback($resolved)) {
                $this->segments[$cacheKey] = $resolved;
            }

            return $resolved;
        }
    }

    private function loadSegment(string $cacheKey, string $normalizedMode, float $fLat, float $fLng, float $tLat, float $tLng): array
    {
        if ($normalizedMode === OpsShipmentLeg::MODE_TRUCK && ! $this->isPointsLandConnected($fLat, $fLng, $tLat, $tLng)) {
            return $this->math()->buildMaritimeSeaLane($fLat, $fLng, $tLat, $tLng);
        }

        $dbRow = RouteGeometryCache::where('cache_key', $cacheKey)->first();
        if ($dbRow && is_array($dbRow->coordinates_json) && count($dbRow->coordinates_json) >= 2) {
            $rowDist = (float) ($dbRow->distance_km ?? $this->math()->polylineDistanceKm($dbRow->coordinates_json));
            if (! ($dbRow->provider === 'FALLBACK' && $rowDist > 50.0)) {
                return [
                    'coordinates' => $dbRow->coordinates_json,
                    'distance_km' => $rowDist,
                    'provider' => (string) $dbRow->provider,
                ];
            }
        }

        $resolved = match ($normalizedMode) {
            OpsShipmentLeg::MODE_AIR => $this->math()->buildGeodesicAirArc($fLat, $fLng, $tLat, $tLng),
            OpsShipmentLeg::MODE_SEA => $this->math()->buildMaritimeSeaLane($fLat, $fLng, $tLat, $tLng),
            default => $this->resolveTruckRoad($fLat, $fLng, $tLat, $tLng),
        };

        if (! $this->isUncacheableFallback($resolved)) {
            RouteGeometryCache::updateOrCreate(
                ['cache_key' => $cacheKey],
                [
                    'transport_mode' => $normalizedMode,
                    'provider' => $resolved['provider'],
                    'coordinates_json' => $resolved['coordinates'],
                    'distance_km' => $resolved['distance_km'],
                ]
            );
        }

        return $resolved;
    }

    /**
     * @return array<string, mixed>
     */
    public function buildBookingGeometryPayload(OpsCargoBooking $booking, string $detailLevel = 'detailed', bool $maskLocalCoords = false): array
    {
        $booking->loadMissing(['originHub', 'destinationHub', 'route.originPort', 'route.destinationPort', 'shipmentLegs.fromHub', 'shipmentLegs.toHub']);
        $level = in_array($detailLevel, ['detailed', 'hub_straight', 'origin_dest_straight'], true) ? $detailLevel : 'detailed';
        $origHub = $booking->originHub ?? $booking->route?->originPort;
        $destHub = $booking->destinationHub ?? $booking->route?->destinationPort;
        $origLat = ! $maskLocalCoords && $booking->origin_lat !== null ? (float) $booking->origin_lat : (float) ($origHub?->latitude ?? 0.0);
        $origLng = ! $maskLocalCoords && $booking->origin_lng !== null ? (float) $booking->origin_lng : (float) ($origHub?->longitude ?? 0.0);
        $destLat = ! $maskLocalCoords && $booking->destination_lat !== null ? (float) $booking->destination_lat : (float) ($destHub?->latitude ?? 0.0);
        $destLng = ! $maskLocalCoords && $booking->destination_lng !== null ? (float) $booking->destination_lng : (float) ($destHub?->longitude ?? 0.0);
        $hubs = $this->extractBookingHubs($booking);

        if ($level === 'origin_dest_straight') {
            $coords = [[$origLng, $origLat], [$destLng, $destLat]];
            $dist = BaseMapBuilder::haversineKm($origLat, $origLng, $destLat, $destLng);
            $seg = $this->formatSegment(null, 1, 'CORRIDOR', $booking->route?->transport_mode ?? 'SEA', $booking->cargo_status, 'FALLBACK', $dist, $origHub?->id, $destHub?->id, $coords);

            return ['booking_id' => $booking->id, 'tracking_number' => $booking->tracking_number, 'detail_level' => $level, 'segments' => [$seg], 'hubs' => $hubs, 'full_coordinates' => $coords];
        }

        $legs = $booking->shipmentLegs;
        if ($legs->isEmpty() && $origHub && $destHub) {
            $mode = $booking->service_tier === OpsCargoBooking::SERVICE_TIER_EXPRESS ? OpsShipmentLeg::MODE_AIR : ($booking->route?->transport_mode ?? OpsShipmentLeg::MODE_SEA);
            $seg = $level === 'hub_straight'
                ? ['coordinates' => [[$origLng, $origLat], [$destLng, $destLat]], 'distance_km' => BaseMapBuilder::haversineKm($origLat, $origLng, $destLat, $destLng), 'provider' => 'FALLBACK']
                : $this->resolveSegment($mode, $origLat, $origLng, $destLat, $destLng);
            $formatted = $this->formatSegment(null, 1, 'LINEHAUL', $this->normalizeMode($mode), $booking->cargo_status, $seg['provider'], $seg['distance_km'], $origHub->id, $destHub->id, $seg['coordinates']);

            return ['booking_id' => $booking->id, 'tracking_number' => $booking->tracking_number, 'detail_level' => $level, 'segments' => [$formatted], 'hubs' => $hubs, 'full_coordinates' => $seg['coordinates']];
        }

        $segments = [];
        $fullCoords = [];
        foreach ($legs as $leg) {
            if (! $leg->fromHub || ! $leg->toHub) {
                continue;
            }
            [$sLat, $sLng, $eLat, $eLng] = $this->resolveLegEndpoints($leg, $origLat, $origLng, $destLat, $destLng, $maskLocalCoords);
            $seg = $level === 'hub_straight'
                ? ['coordinates' => [[$sLng, $sLat], [$eLng, $eLat]], 'distance_km' => BaseMapBuilder::haversineKm($sLat, $sLng, $eLat, $eLng), 'provider' => 'FALLBACK']
                : $this->resolveSegment((string) $leg->transport_mode, $sLat, $sLng, $eLat, $eLng);
            $segments[] = $this->formatSegment($leg->id, (int) $leg->sequence_order, $leg->leg_type, $this->normalizeMode((string) $leg->transport_mode), $leg->status, $seg['provider'], $seg['distance_km'], $leg->from_hub_id, $leg->to_hub_id, $seg['coordinates'], $leg->telemetry_started_at?->toIso8601String(), $leg->telemetry_duration_ms);
            array_push($fullCoords, ...$seg['coordinates']);
        }

        return ['booking_id' => $booking->id, 'tracking_number' => $booking->tracking_number, 'detail_level' => $level, 'segments' => $segments, 'hubs' => $hubs, 'full_coordinates' => $fullCoords];
    }

    /**
     * @return array{coordinates: list<array{0: float, 1: float}>, distance_km: float, provider: string}
     */
    private function resolveTruckRoad(float $fromLat, float $fromLng, float $toLat, float $toLng): array
    {
        $baseUrl = rtrim((string) config('services.routing.osrm_url', 'https://router.project-osrm.org'), '/');
        if ($baseUrl !== '') {
            try {
                $url = "{$baseUrl}/route/v1/driving/{$fromLng},{$fromLat};{$toLng},{$toLat}";
                $res = Http::timeout(5)->get($url, ['overview' => 'simplified', 'geometries' => 'geojson']);
                if ($res->successful()) {
                    $route = $res->json('routes.0');
                    $coords = $route['geometry']['coordinates'] ?? null;
                    if (is_array($coords) && count($coords) >= 2) {
                        return [
                            'coordinates' => array_map(fn (array $p): array => [round((float) $p[0], 5), round((float) $p[1], 5)], $coords),
                            'distance_km' => round(((float) ($route['distance'] ?? 0)) / 1000, 2),
                            'provider' => 'OSRM',
                        ];
                    }
                }
            } catch (Throwable) {
                // Offline or timeout falls back to curved corridor geometry below.
            }
        }

        return $this->math()->buildCurvedTruckFallback($fromLat, $fromLng, $toLat, $toLng);
    }

    /**
     * @return array{0: float, 1: float, 2: float, 3: float}
     */
    private function resolveLegEndpoints(OpsShipmentLeg $leg, float $origLat, float $origLng, float $destLat, float $destLng, bool $maskLocalCoords = false): array
    {
        $fLat = (float) $leg->fromHub->latitude;
        $fLng = (float) $leg->fromHub->longitude;
        $tLat = (float) $leg->toHub->latitude;
        $tLng = (float) $leg->toHub->longitude;

        if ($maskLocalCoords) {
            return [$fLat, $fLng, $tLat, $tLng];
        }

        if ($leg->leg_type === OpsShipmentLeg::TYPE_FIRST_MILE && ($origLat !== 0.0 || $origLng !== 0.0)) {
            return [$origLat, $origLng, $tLat, $tLng];
        }
        if ($leg->leg_type === OpsShipmentLeg::TYPE_LAST_MILE && ($destLat !== 0.0 || $destLng !== 0.0)) {
            return [$fLat, $fLng, $destLat, $destLng];
        }

        return [$fLat, $fLng, $tLat, $tLng];
    }

    /**
     * @return list<array{id: string, name: string, city: string, lat: float, lng: float}>
     */
    private function extractBookingHubs(OpsCargoBooking $booking): array
    {
        $seen = [];
        $hubs = [];
        $directory = app(CountryDirectoryService::class);
        foreach ($booking->shipmentLegs as $leg) {
            foreach ([$leg->fromHub, $leg->toHub] as $hub) {
                if ($hub && ! isset($seen[$hub->id])) {
                    $seen[$hub->id] = true;
                    $hubs[] = ['id' => $hub->id, 'name' => $hub->name, 'city' => $hub->city, 'label' => $directory->formatHubLabel($hub), 'type' => $hub->port_type, 'status' => $leg->status, 'lat' => (float) $hub->latitude, 'lng' => (float) $hub->longitude];
                }
            }
        }

        return $hubs;
    }

    /**
     * @param  list<array{0: float, 1: float}>  $coordinates
     * @return array<string, mixed>
     */
    private function formatSegment(?string $legId, int $seq, string $legType, string $mode, string $status, string $provider, float $distKm, ?string $fromId, ?string $toId, array $coordinates, ?string $startedAt = null, ?int $durationMs = null): array
    {
        return [
            'leg_id' => $legId,
            'sequence_order' => $seq,
            'leg_type' => $legType,
            'transport_mode' => $mode,
            'status' => $status,
            'provider' => $provider,
            'distance_km' => $distKm,
            'from_hub_id' => $fromId,
            'to_hub_id' => $toId,
            'coordinates' => $coordinates,
            'started_at' => $startedAt,
            'duration_ms' => $durationMs,
        ];
    }

    private function normalizeMode(string $mode): string
    {
        return match (strtoupper(trim($mode))) {
            'AIR' => OpsShipmentLeg::MODE_AIR,
            'SEA' => OpsShipmentLeg::MODE_SEA,
            default => OpsShipmentLeg::MODE_TRUCK,
        };
    }

    public function isPointsLandConnected(float $fromLat, float $fromLng, float $toLat, float $toLng): bool
    {
        $islands = $this->islands();
        $cA = $this->resolvePointCountry($islands, $fromLat, $fromLng);
        $cB = $this->resolvePointCountry($islands, $toLat, $toLng);

        if ($cA === null || $cB === null) {
            return true;
        }

        $gA = $islands->resolveLandmassGroup($cA, $fromLat, $fromLng);
        $gB = $islands->resolveLandmassGroup($cB, $toLat, $toLng);

        if ($cA === $cB) {
            return $gA === $gB;
        }

        if (! CorridorGraphResolver::countriesLandConnected($cA, $cB)) {
            return false;
        }

        return $gA !== 'MY_BORNEO' && $gB !== 'MY_BORNEO';
    }

    private function resolvePointCountry(IslandReachabilityService $islands, float $lat, float $lng): ?string
    {
        $country = $islands->locateCountry($lat, $lng);
        if ($country !== null) {
            return $country;
        }

        try {
            $nearest = Port::query()
                ->get(['country_code', 'latitude', 'longitude'])
                ->map(fn (Port $port): array => [
                    'country_code' => strtoupper((string) $port->country_code),
                    'km' => BaseMapBuilder::haversineKm($lat, $lng, (float) $port->latitude, (float) $port->longitude),
                ])
                ->sortBy('km')
                ->first();

            if ($nearest !== null && $nearest['km'] <= 50.0 && $nearest['country_code'] !== '') {
                return $nearest['country_code'];
            }
        } catch (Throwable) {
            // Skip DB fallback when ports table is unavailable.
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $resolved
     */
    private function isUncacheableFallback(array $resolved): bool
    {
        return ($resolved['provider'] ?? '') === 'FALLBACK' && (float) ($resolved['distance_km'] ?? 0.0) > 50.0;
    }

    private function islands(): IslandReachabilityService
    {
        return $this->islandsService ??= app(IslandReachabilityService::class);
    }

    private function math(): RouteGeometryMath
    {
        return $this->math ??= new RouteGeometryMath;
    }
}
