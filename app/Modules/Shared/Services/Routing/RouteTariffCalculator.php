<?php

namespace App\Modules\Shared\Services\Routing;

use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\Route;
use App\Modules\Shared\Services\Maps\BaseMapBuilder;
use App\Modules\Shared\Services\RoutingEngineService;
use Illuminate\Support\Facades\Cache;

class RouteTariffCalculator
{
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

        return Cache::remember('tariff:corridors', 60, fn () => Route::query()
            ->where('is_active', true)
            ->orderByDesc('updated_at')->orderBy('id')
            ->get()->unique(fn (Route $route) => "$route->origin_port_id:$route->destination_port_id:$route->transport_mode")
            ->keyBy(fn (Route $route) => "$route->origin_port_id:$route->destination_port_id:$route->transport_mode"))
            ->get("$origin:$destination:$mode");
    }

    public function chargeableWeightKg(float $weightKg, float $volumeCbm): float
    {
        return max(1.0, $weightKg, $volumeCbm * RoutingEngineService::VOLUMETRIC_KG_PER_CBM);
    }

    public function firstLastMileFee(float $pinDistKm, float $chargeableKg): float
    {
        $cappedKm = min(max(0.0, $pinDistKm), 150.0);

        return round(
            RoutingEngineService::FIRST_LAST_MILE_BASE_IDR
            + ($chargeableKg * 3500.0)
            + ($cappedKm * RoutingEngineService::RATE_PER_KM_PIN_IDR),
            2
        );
    }

    public function feederFee(Port $from, Port $to, float $chargeableKg): float
    {
        $km = BaseMapBuilder::haversineKm(
            (float) $from->latitude,
            (float) $from->longitude,
            (float) $to->latitude,
            (float) $to->longitude
        );
        $cappedKm = min($km, 300.0);

        return round(
            RoutingEngineService::FEEDER_BASE_IDR
            + ($chargeableKg * 2000.0)
            + ($cappedKm * RoutingEngineService::FEEDER_RATE_PER_KM_IDR),
            2
        );
    }

    public function linehaulFee(Port $from, Port $to, float $chargeableKg, float $multiplier, bool $crossBorder, ?string $mode = null): float
    {
        $km = BaseMapBuilder::haversineKm(
            (float) $from->latitude,
            (float) $from->longitude,
            (float) $to->latitude,
            (float) $to->longitude
        );
        $corridor = $mode !== null ? $this->corridor($from->id, $to->id, $mode) : null;
        if ($corridor?->base_rate_per_kg !== null) {
            return round((float) $corridor->base_rate_per_kg * $chargeableKg * $multiplier, 2);
        }

        $base = $crossBorder ? 150000.0 : 75000.0;
        $distanceComponent = min($km, 2500.0) * ($crossBorder ? 120.0 : 80.0);
        $cargoComponent = $chargeableKg * ($crossBorder ? 18000.0 : 10000.0);

        return round(($base + $distanceComponent + $cargoComponent) * $multiplier, 2);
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
