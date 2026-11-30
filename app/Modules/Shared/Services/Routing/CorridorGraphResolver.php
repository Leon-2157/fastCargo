<?php

namespace App\Modules\Shared\Services\Routing;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\Route;
use App\Modules\Shared\Services\ActiveServiceCountryService;
use App\Modules\Shared\Services\CountryDirectoryService;
use App\Modules\Shared\Services\Geo\IslandReachabilityService;
use App\Modules\Shared\Services\Maps\BaseMapBuilder;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
use App\Modules\Shared\Services\RoutingEngineService;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use SplPriorityQueue;

class CorridorGraphResolver
{
    /**
     * Mainland ASEAN land connectivity graph; island nations require SEA or AIR across water.
     *
     * @var array<string, list<string>>
     */
    public const LAND_NEIGHBORS = [
        'SG' => ['MY'],
        'MY' => ['SG', 'TH'],
        'TH' => ['MY', 'KH', 'LA', 'MM'],
        'KH' => ['TH', 'VN', 'LA'],
        'LA' => ['TH', 'VN', 'KH', 'MM'],
        'MM' => ['TH', 'LA'],
        'VN' => ['KH', 'LA'],
    ];

    public function __construct(
        private ActiveServiceCountryService $countries,
        private IslandReachabilityService $islands,
        private RouteGeometryService $geometry,
        private CountryDirectoryService $directory,
    ) {}

    public static function countriesLandConnected(string $countryA, string $countryB): bool
    {
        $a = strtoupper(trim($countryA));
        $b = strtoupper(trim($countryB));

        if ($a === $b) {
            return true;
        }

        if (! isset(self::LAND_NEIGHBORS[$a], self::LAND_NEIGHBORS[$b])) {
            return false;
        }

        $visited = [$a => true];
        $queue = [$a];

        while ($queue !== []) {
            $curr = array_shift($queue);
            foreach (self::LAND_NEIGHBORS[$curr] ?? [] as $next) {
                if ($next === $b) {
                    return true;
                }
                if (! isset($visited[$next])) {
                    $visited[$next] = true;
                    $queue[] = $next;
                }
            }
        }

        return false;
    }

    public function isLandConnected(string $countryA, string $countryB): bool
    {
        return self::countriesLandConnected($countryA, $countryB);
    }

    public function areHubsLandConnected(Port $from, Port $to): bool
    {
        if ($from->id === $to->id) {
            return true;
        }

        $cA = strtoupper(trim((string) $from->country_code));
        $cB = strtoupper(trim((string) $to->country_code));
        if ($cA === '' || $cB === '') {
            return false;
        }

        $gA = $this->islands->resolveLandmassGroup($cA, (float) $from->latitude, (float) $from->longitude);
        $gB = $this->islands->resolveLandmassGroup($cB, (float) $to->latitude, (float) $to->longitude);

        if ($cA === $cB) {
            return $gA === $gB;
        }

        if (! $this->isLandConnected($cA, $cB)) {
            return false;
        }

        return $gA !== 'MY_BORNEO' && $gB !== 'MY_BORNEO';
    }

    public function resolveNearestHub(float $lat, float $lng, ?string $preferredCountry = null, bool $delivery = false): array
    {
        $field = $delivery ? 'destinationPortId' : 'originPortId';
        $country = $this->islands->locateCountry($lat, $lng);
        if (! $country) {
            throw ValidationException::withMessages([$field => __('Choose a pickup or delivery point on land.')]);
        }
        if ($preferredCountry && $this->directory->code($preferredCountry) !== $country) {
            throw ValidationException::withMessages([$field => __('The selected address does not match the country at this point.')]);
        }
        $this->assertActiveCountry($country, $field);

        $landmass = $this->islands->resolveLandmassGroup($country, $lat, $lng);
        $hub = Port::serviceable()->where('country_code', $country)->orderBy('id')->get()
            ->filter(fn (Port $hub): bool => $landmass === $this->islands->resolveLandmassGroup($country, $hub->latitude, $hub->longitude))
            ->sortBy(fn (Port $hub): float => BaseMapBuilder::haversineKm($lat, $lng, $hub->latitude, $hub->longitude))
            ->first();
        if (! $hub) {
            throw ValidationException::withMessages([$field => __('No serviceable hub is available on this island.')]);
        }

        $distance = $delivery
            ? $this->geometry->resolveSegment('TRUCK', $hub->latitude, $hub->longitude, $lat, $lng)
            : $this->geometry->resolveSegment('TRUCK', $lat, $lng, $hub->latitude, $hub->longitude);
        $km = $distance['distance_km'];
        $radius = (float) ($hub->service_radius_km ?? 50);

        return [
            'hub' => $hub, 'distance_km' => $km, 'exceeds_radius' => $km > $radius,
            'surcharge_idr' => RouteTariffCalculator::outOfRadiusSurcharge($km, $radius),
        ];
    }

    private function assertActiveCountry(string $country, string $field): void
    {
        $state = $this->countries->state($country);
        if ($state !== 'ACTIVE') {
            $name = $this->directory->countryName($country);
            $message = $state === 'SUSPENDED'
                ? __('Shipping to :country is temporarily suspended.', ['country' => $name])
                : __('Shipping to :country is not yet available.', ['country' => $name]);
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    public function validateSafety(
        string $serviceTier,
        string $cargoType,
        float $totalWeightKg,
        Port $originHub,
        Port $destHub,
        ?string $requestedMode = null
    ): void {
        $this->assertActiveCountry($originHub->country_code, 'originPortId');
        $this->assertActiveCountry($destHub->country_code, 'destinationPortId');

        $tierUpper = strtoupper(trim($serviceTier));
        $cargoUpper = strtoupper(trim($cargoType));

        if ($tierUpper === OpsCargoBooking::SERVICE_TIER_EXPRESS) {
            if ($cargoUpper === 'DANGEROUS_GOODS') {
                throw ValidationException::withMessages([
                    'serviceTier' => __('EXPRESS air service is blocked for DANGEROUS_GOODS consignments. Switch to REGULAR freight.'),
                ]);
            }

            if ($totalWeightKg > RoutingEngineService::EXPRESS_MAX_WEIGHT_KG) {
                throw ValidationException::withMessages([
                    'totalWeightKg' => __('EXPRESS air service is limited to :max kg. Choose REGULAR freight for heavy cargo.', ['max' => number_format(RoutingEngineService::EXPRESS_MAX_WEIGHT_KG, 0)]),
                ]);
            }
        }

        if ($requestedMode !== null && strtoupper($requestedMode) === 'LAND') {
            if (! $this->areHubsLandConnected($originHub, $destHub)) {
                throw ValidationException::withMessages([
                    'serviceTier' => __('Cross-sea LAND haulage is physically impossible between :origin and :destination.', [
                        'origin' => $originHub->country_code,
                        'destination' => $destHub->country_code,
                    ]),
                ]);
            }
        }
    }

    public function resolveGatewayForHub(Port $hub, string $linehaulMode): Port
    {
        $desiredPortType = match (strtoupper($linehaulMode)) {
            OpsShipmentLeg::MODE_AIR => 'AIRPORT',
            OpsShipmentLeg::MODE_TRUCK => 'LAND_HUB',
            default => 'SEAPORT',
        };

        if ($hub->hub_tier === Port::TIER_GATEWAY && $hub->port_type === $desiredPortType) {
            return $hub;
        }

        $fkField = match (strtoupper($linehaulMode)) {
            OpsShipmentLeg::MODE_AIR => 'parent_air_gateway_id',
            OpsShipmentLeg::MODE_TRUCK => 'parent_land_gateway_id',
            default => 'parent_sea_gateway_id',
        };

        $hubCountry = strtoupper((string) $hub->country_code);
        $hubLandmass = $this->islands->resolveLandmassGroup($hubCountry, (float) $hub->latitude, (float) $hub->longitude);

        $countryGateways = Port::serviceable()
            ->where('country_code', $hubCountry)
            ->where('hub_tier', Port::TIER_GATEWAY)
            ->get();

        $sameIslandTyped = $countryGateways
            ->where('port_type', $desiredPortType)
            ->filter(fn (Port $gw): bool => $this->islands->resolveLandmassGroup($hubCountry, (float) $gw->latitude, (float) $gw->longitude) === $hubLandmass);

        $directGatewayId = $hub->{$fkField} ?: $hub->parentHub?->{$fkField};
        $directGateway = $directGatewayId ? Port::serviceable()->find($directGatewayId) : null;

        if ($sameIslandTyped->isNotEmpty()) {
            if ($directGateway !== null && $sameIslandTyped->contains('id', $directGateway->id)) {
                return $directGateway;
            }

            return $this->nearestPort($hub, $sameIslandTyped);
        }

        if ($directGateway !== null) {
            return $directGateway;
        }

        $typedGateways = $countryGateways->where('port_type', $desiredPortType);
        $pool = $typedGateways->isNotEmpty() ? $typedGateways : $countryGateways;

        if ($pool->isEmpty()) {
            return $hub;
        }

        return $this->nearestPort($hub, $pool);
    }

    /**
     * @param  Collection<int, Port>  $pool
     */
    private function nearestPort(Port $origin, Collection $pool): Port
    {
        return $pool->sortBy(fn (Port $gw): float => BaseMapBuilder::haversineKm(
            (float) $origin->latitude,
            (float) $origin->longitude,
            (float) $gw->latitude,
            (float) $gw->longitude
        ))->first();
    }

    public function alternatePaths(string $origin, string $destination, array $excludedHubs, array $excludedRoutes, array $modes): array
    {
        if ($origin === $destination || array_intersect([$origin, $destination], $excludedHubs)) {
            return [];
        }

        $allowedPorts = Port::activeApproved()->whereNotIn('id', $excludedHubs)->pluck('id');
        $edges = Route::where('is_active', true)
            ->whereIn('origin_port_id', $allowedPorts)->whereIn('destination_port_id', $allowedPorts)
            ->whereIn('transport_mode', $modes)->whereNotIn('id', $excludedRoutes)->orderBy('id')->get()
            ->groupBy('origin_port_id');

        $queue = new SplPriorityQueue;
        $queue->insert(['hub' => $origin, 'hours' => 0, 'hubs' => [$origin], 'edges' => []], [0, 0]);
        $paths = [];
        $popped = 0;
        $sequence = 0;
        while (! $queue->isEmpty() && count($paths) < 3 && ++$popped <= 3000) {
            $path = $queue->extract();
            if ($path['hub'] === $destination) {
                $paths[] = $path;

                continue;
            }
            if (count($path['edges']) >= 6) {
                continue;
            }

            foreach ($edges->get($path['hub'], []) as $edge) {
                if (in_array($edge->destination_port_id, $path['hubs'], true)) {
                    continue;
                }
                $hours = $path['hours'] + self::corridorHours($edge);
                $queue->insert([
                    'hub' => $edge->destination_port_id,
                    'hours' => $hours,
                    'hubs' => [...$path['hubs'], $edge->destination_port_id],
                    'edges' => [...$path['edges'], $edge],
                ], [-$hours, --$sequence]);
            }
        }

        return $paths;
    }

    public static function corridorHours(Route $route): int
    {
        $configured = (int) ($route->estimated_transit_hours ?? 0);
        if ($configured > 0) {
            return $configured;
        }

        return max(1, (int) (24 * max(1, (int) $route->transit_days)));
    }

    public function resolveServiceableParent(Port $hub): ?Port
    {
        if (! $hub->parent_hub_id) {
            return null;
        }

        return Port::serviceable()->find($hub->parent_hub_id);
    }
}
