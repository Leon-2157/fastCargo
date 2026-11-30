<?php

namespace App\Modules\Shared\Services\Routing;

use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\Route;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
use App\Modules\Shared\Services\RoutingEngineService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class RouteTariffCalculator
{
    public const CORRIDOR_CACHE_KEY = 'tariff:corridors:v2';

    public const SETTINGS = [
        'regular_multiplier' => ['tariff.tier.regular_multiplier', RoutingEngineService::REGULAR_MULTIPLIER],
        'express_multiplier' => ['tariff.tier.express_multiplier', RoutingEngineService::EXPRESS_MULTIPLIER],
        'reefer_perishable_premium' => ['tariff.category.reefer_perishable_premium', 0.35],
        'hazmat_premium' => ['tariff.category.hazmat_premium', 0.50],
    ];

    public static function settings(): array
    {
        return Cache::remember('tariff:settings', 60, function (): array {
            $stored = AdmSystemSetting::whereIn('key', array_column(self::SETTINGS, 0))->pluck('value', 'key');

            return array_map(fn (array $setting): float => (float) ($stored[$setting[0]] ?? $setting[1]), self::SETTINGS);
        });
    }

    public function resolveMultiplier(string $tierUpper, string $cargoType = ''): float
    {
        $settings = self::settings();
        $tier = $tierUpper === OpsCargoBooking::SERVICE_TIER_EXPRESS ? 'express_multiplier' : 'regular_multiplier';
        $premium = match (strtoupper($cargoType)) {
            'REEFER_PERISHABLE', 'PERISHABLE' => $settings['reefer_perishable_premium'],
            'HAZMAT', 'DANGEROUS_GOODS' => $settings['hazmat_premium'],
            default => 0.0,
        };

        return $settings[$tier] * (1 + $premium);
    }

    public function corridor(string $origin, string $destination, string $mode): ?Route
    {
        $mode = strtoupper($mode);
        $mode = $mode === 'TRUCK' ? 'LAND' : $mode;

        $corridors = Cache::remember(self::CORRIDOR_CACHE_KEY, 60, fn (): array => Route::query()
            ->where('is_active', true)
            ->orderByDesc('updated_at')->orderBy('id')
            ->get()->unique(fn (Route $route) => "$route->origin_port_id:$route->destination_port_id:$route->transport_mode")
            ->keyBy(fn (Route $route) => "$route->origin_port_id:$route->destination_port_id:$route->transport_mode")
            ->map(fn (Route $route): array => $route->getRawOriginal())->all());

        $attributes = $corridors["$origin:$destination:$mode"] ?? null;

        return $attributes === null ? null : (new Route)->newFromBuilder($attributes);
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string}>  $triples
     */
    public function findDeactivatedCorridor(array $triples): ?Route
    {
        $normalized = $this->normalizeTriples($triples);
        if ($normalized === []) {
            return null;
        }

        return $this->queryMatchingCorridors($normalized)
            ->first(fn (Route $route): bool => ! $route->is_active);
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string}>  $triples
     * @return array<string, int>
     */
    public function configuredTransitHoursMap(array $triples): array
    {
        $normalized = $this->normalizeTriples($triples);
        if ($normalized === []) {
            return [];
        }

        return $this->queryMatchingCorridors($normalized)
            ->filter(fn (Route $route): bool => $route->is_active && (int) ($route->estimated_transit_hours ?? 0) > 0)
            ->mapWithKeys(fn (Route $route): array => [
                "{$route->origin_port_id}:{$route->destination_port_id}:{$route->transport_mode}" => (int) $route->estimated_transit_hours,
            ])
            ->all();
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string}>  $triples
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function normalizeTriples(array $triples): array
    {
        $unique = [];
        foreach ($triples as [$origin, $destination, $mode]) {
            if ($origin === '' || $destination === '' || $origin === $destination) {
                continue;
            }
            $mappedMode = strtoupper($mode) === 'TRUCK' ? 'LAND' : strtoupper($mode);
            $unique["{$origin}:{$destination}:{$mappedMode}"] = [$origin, $destination, $mappedMode];
        }

        return array_values($unique);
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string}>  $triples
     * @return Collection<int, Route>
     */
    private function queryMatchingCorridors(array $triples): Collection
    {
        return Route::query()
            ->where(function ($query) use ($triples): void {
                foreach ($triples as [$origin, $destination, $mode]) {
                    $query->orWhere(function ($sub) use ($origin, $destination, $mode): void {
                        $sub->where('origin_port_id', $origin)
                            ->where('destination_port_id', $destination)
                            ->where('transport_mode', $mode);
                    });
                }
            })
            ->orderByDesc('updated_at')
            ->orderBy('id')
            ->get()
            ->unique(fn (Route $route): string => "{$route->origin_port_id}:{$route->destination_port_id}:{$route->transport_mode}");
    }

    public function chargeableWeightKg(float $weightKg, float $volumeCbm): float
    {
        return max(1.0, $weightKg, $volumeCbm * RoutingEngineService::VOLUMETRIC_KG_PER_CBM);
    }

    public static function outOfRadiusSurcharge(float $distanceKm, float $radiusKm = 50): float
    {
        return round(max(0, $distanceKm - $radiusKm) * 85, 2);
    }

    public function firstLastMileFee(float $pinDistKm, float $chargeableKg, float $radiusKm = 50): float
    {
        $km = max(0, $pinDistKm);

        return round(15000 + ($km * 90) + self::outOfRadiusSurcharge($km, $radiusKm) + ($km * $chargeableKg * 12), 2);
    }

    public function localCourierFee(float $km, float $chargeableKg, float $multiplier): float
    {
        return round((12500 + $km * 650 + $chargeableKg * 750) * $multiplier, 2);
    }

    public function segmentDistance(Port $from, Port $to, string $mode): float
    {
        return app(RouteGeometryService::class)->resolveSegment($mode, $from->latitude, $from->longitude, $to->latitude, $to->longitude)['distance_km'];
    }

    public function feederFee(float $km, float $chargeableKg): float
    {
        return round(20000 + ($km * 85) + ($km * $chargeableKg * 10), 2);
    }

    public function linehaulFee(Port $from, Port $to, float $chargeableKg, float $multiplier, bool $crossBorder, ?string $mode = null, ?float $distanceKm = null): float
    {
        $mode = match (strtoupper((string) ($mode ?? 'SEA'))) {
            'AIR' => OpsShipmentLeg::MODE_AIR,
            'LAND', 'TRUCK' => OpsShipmentLeg::MODE_TRUCK,
            default => OpsShipmentLeg::MODE_SEA,
        };
        $km = $distanceKm ?? $this->segmentDistance($from, $to, $mode);
        [$base, $distanceRate, $weightRate, $weightDistanceRate] = match ($mode) {
            OpsShipmentLeg::MODE_AIR => [$crossBorder ? 120000 : 75000, 140, 4500, 12],
            OpsShipmentLeg::MODE_TRUCK => [$crossBorder ? 55000 : 35000, 95, 1200, 8],
            default => [$crossBorder ? 75000 : 40000, 70, 1500, 5],
        };

        $configured = $this->corridor($from->id, $to->id, $mode)?->base_rate_per_kg;
        if ($configured !== null && $chargeableKg > 0.0) {
            $configuredDistRate = match ($mode) {
                OpsShipmentLeg::MODE_AIR => 1200,
                OpsShipmentLeg::MODE_TRUCK => 1800,
                default => 450,
            };

            return round(((float) $configured * $chargeableKg + $km * $configuredDistRate) * $multiplier, 2);
        }

        $freight = $base + $chargeableKg * ($weightRate + $km * $weightDistanceRate);

        return round(($freight + $km * $distanceRate) * $multiplier, 2);
    }

    public function insuranceFee(float $declaredGoodsValue): float
    {
        return round(max(15000.0, $declaredGoodsValue * 0.005), 2);
    }

    public function handlingFeeForWeight(float $chargeableKg): float
    {
        return match (true) {
            $chargeableKg <= 10.0 => 75000.0,
            $chargeableKg <= 50.0 => 150000.0,
            default => 350000.0,
        };
    }
}
