<?php

namespace App\Modules\Shared\Services\Routing;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\Maps\BaseMapBuilder;
use App\Modules\Shared\Services\RoutingEngineService;

class RouteTariffCalculator
{
    public function resolveMultiplier(string $tierUpper): float
    {
        return $tierUpper === OpsCargoBooking::SERVICE_TIER_EXPRESS
            ? RoutingEngineService::EXPRESS_MULTIPLIER
            : RoutingEngineService::REGULAR_MULTIPLIER;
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

    public function linehaulFee(Port $from, Port $to, float $chargeableKg, float $multiplier, bool $crossBorder): float
    {
        $km = BaseMapBuilder::haversineKm(
            (float) $from->latitude,
            (float) $from->longitude,
            (float) $to->latitude,
            (float) $to->longitude
        );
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
