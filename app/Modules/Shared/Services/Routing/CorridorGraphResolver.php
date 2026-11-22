<?php

namespace App\Modules\Shared\Services\Routing;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\Maps\BaseMapBuilder;
use App\Modules\Shared\Services\RoutingEngineService;
use Illuminate\Validation\ValidationException;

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

    public function isLandConnected(string $countryA, string $countryB): bool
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

    /**
     * Find closest serviceable hub to a coordinate pair using Haversine distance.
     *
     * @return array{hub: Port, distance_km: float, exceeds_radius: bool, surcharge_idr: float}
     */
    public function resolveNearestHub(float $lat, float $lng, ?string $preferredCountry = null): array
    {
        $query = Port::serviceable();
        if ($preferredCountry) {
            $countryHubs = (clone $query)->where('country_code', strtoupper(trim($preferredCountry)))->get();
            $candidates = $countryHubs->isNotEmpty() ? $countryHubs : $query->get();
        } else {
            $candidates = $query->get();
        }

        if ($candidates->isEmpty()) {
            throw ValidationException::withMessages([
                'originPortId' => 'No active serviceable hub is currently available in the network.',
            ]);
        }

        $bestHub = null;
        $bestDist = null;

        foreach ($candidates as $hub) {
            $dist = BaseMapBuilder::haversineKm($lat, $lng, (float) $hub->latitude, (float) $hub->longitude);
            if ($bestDist === null || $dist < $bestDist) {
                $bestDist = $dist;
                $bestHub = $hub;
            }
        }

        $radius = (float) ($bestHub->service_radius_km ?? 50.0);
        $exceeds = $bestDist > $radius;
        $extraKm = $exceeds ? max(0.0, $bestDist - $radius) : 0.0;
        $surcharge = round($extraKm * RoutingEngineService::RATE_PER_KM_PIN_IDR, 2);

        return [
            'hub' => $bestHub,
            'distance_km' => $bestDist,
            'exceeds_radius' => $exceeds,
            'surcharge_idr' => $surcharge,
        ];
    }

    public function validateSafety(
        string $serviceTier,
        string $cargoType,
        float $totalWeightKg,
        Port $originHub,
        Port $destHub,
        ?string $requestedMode = null
    ): void {
        $tierUpper = strtoupper(trim($serviceTier));
        $cargoUpper = strtoupper(trim($cargoType));

        if ($tierUpper === OpsCargoBooking::SERVICE_TIER_EXPRESS) {
            if ($cargoUpper === 'DANGEROUS_GOODS') {
                throw ValidationException::withMessages([
                    'serviceTier' => 'EXPRESS air service is blocked for DANGEROUS_GOODS consignments. Switch to REGULAR freight.',
                ]);
            }

            if ($totalWeightKg > RoutingEngineService::EXPRESS_MAX_WEIGHT_KG) {
                throw ValidationException::withMessages([
                    'totalWeightKg' => 'EXPRESS air service is limited to '.number_format(RoutingEngineService::EXPRESS_MAX_WEIGHT_KG, 0).' kg. Choose REGULAR freight for heavy cargo.',
                ]);
            }
        }

        if ($requestedMode !== null && strtoupper($requestedMode) === 'LAND') {
            if (! $this->isLandConnected((string) $originHub->country_code, (string) $destHub->country_code)) {
                throw ValidationException::withMessages([
                    'serviceTier' => "Cross-sea LAND haulage is physically impossible between {$originHub->country_code} and {$destHub->country_code}.",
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

        $directGatewayId = $hub->{$fkField} ?: $hub->parentHub?->{$fkField};
        if ($directGatewayId) {
            $directGateway = Port::serviceable()->find($directGatewayId);
            if ($directGateway !== null) {
                return $directGateway;
            }
        }

        $countryGateways = Port::serviceable()
            ->where('country_code', strtoupper((string) $hub->country_code))
            ->where('hub_tier', Port::TIER_GATEWAY)
            ->get();

        $typedGateways = $countryGateways->where('port_type', $desiredPortType);
        $pool = $typedGateways->isNotEmpty() ? $typedGateways : $countryGateways;

        if ($pool->isEmpty()) {
            return $hub;
        }

        return $pool->sortBy(fn (Port $gw): float => BaseMapBuilder::haversineKm(
            (float) $hub->latitude,
            (float) $hub->longitude,
            (float) $gw->latitude,
            (float) $gw->longitude
        ))->first();
    }

    public function resolveServiceableParent(Port $hub): ?Port
    {
        if (! $hub->parent_hub_id) {
            return null;
        }

        return Port::serviceable()->find($hub->parent_hub_id);
    }
}
