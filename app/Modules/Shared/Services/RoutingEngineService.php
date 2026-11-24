<?php

namespace App\Modules\Shared\Services;

use App\Modules\Operator\Services\OperatorAssignmentService;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\Routing\CorridorGraphResolver;
use App\Modules\Shared\Services\Routing\RouteTariffCalculator;
use Illuminate\Support\Collection;

class RoutingEngineService
{
    public const VOLUMETRIC_KG_PER_CBM = 200.0;

    public const EXPRESS_MAX_WEIGHT_KG = 2000.0;

    public const EXPRESS_MULTIPLIER = 1.65;

    public const REGULAR_MULTIPLIER = 1.00;

    public function __construct(
        private readonly OperatorAssignmentService $assignmentService,
        private readonly CorridorGraphResolver $graphResolver,
        private readonly RouteTariffCalculator $tariffCalculator
    ) {}

    public function isLandConnected(string $countryA, string $countryB): bool
    {
        return $this->graphResolver->isLandConnected($countryA, $countryB);
    }

    /**
     * @return array{hub: Port, distance_km: float, exceeds_radius: bool, surcharge_idr: float}
     */
    public function resolveNearestHub(float $lat, float $lng, ?string $preferredCountry = null, bool $delivery = false): array
    {
        return $this->graphResolver->resolveNearestHub($lat, $lng, $preferredCountry, $delivery);
    }

    public function validateSafety(
        string $serviceTier,
        string $cargoType,
        float $totalWeightKg,
        Port $originHub,
        Port $destHub,
        ?string $requestedMode = null
    ): void {
        $this->graphResolver->validateSafety($serviceTier, $cargoType, $totalWeightKg, $originHub, $destHub, $requestedMode);
    }

    public function resolveGatewayForHub(Port $hub, string $linehaulMode): Port
    {
        return $this->graphResolver->resolveGatewayForHub($hub, $linehaulMode);
    }

    /**
     * Build ordered Hub-and-Spoke leg sequence and itemized pricing for a shipment.
     *
     * @return array<string, mixed>
     */
    public function planRoute(
        Port $originHub,
        Port $destHub,
        string $serviceTier,
        string $cargoType,
        float $weightKg,
        float $volumeCbm,
        float $originPinDistKm = 0.0,
        float $destPinDistKm = 0.0,
        float $declaredGoodsValue = 0.0
    ): array {
        $tierUpper = strtoupper(trim($serviceTier)) === OpsCargoBooking::SERVICE_TIER_EXPRESS
            ? OpsCargoBooking::SERVICE_TIER_EXPRESS
            : OpsCargoBooking::SERVICE_TIER_REGULAR;

        $this->validateSafety($tierUpper, $cargoType, $weightKg, $originHub, $destHub);

        $multiplier = $this->tariffCalculator->resolveMultiplier($tierUpper, $cargoType);
        $chargeableKg = $this->tariffCalculator->chargeableWeightKg($weightKg, $volumeCbm);
        $sameHub = $originHub->id === $destHub->id;

        $legs = [];
        $seq = 1;
        $linehaulMode = OpsShipmentLeg::MODE_TRUCK;

        $this->addLeg($legs, $seq, OpsShipmentLeg::TYPE_FIRST_MILE, $originHub, $originHub, OpsShipmentLeg::MODE_TRUCK, $chargeableKg, $multiplier, pinKm: $originPinDistKm, sameHub: $sameHub);

        if ($sameHub) {
            $scope = 'SAME_HUB';
        } elseif (strtoupper((string) $originHub->country_code) === strtoupper((string) $destHub->country_code)) {
            $origProvId = $originHub->hub_tier === Port::TIER_PROVINCIAL_HUB ? $originHub->id : $originHub->parent_hub_id;
            $destProvId = $destHub->hub_tier === Port::TIER_PROVINCIAL_HUB ? $destHub->id : $destHub->parent_hub_id;

            if ($origProvId && $origProvId === $destProvId) {
                $scope = 'SAME_PROVINCE';
                $provHub = Port::find($origProvId) ?? $originHub;
                if ($originHub->id !== $provHub->id) {
                    $this->addLeg($legs, $seq, OpsShipmentLeg::TYPE_FEEDER, $originHub, $provHub, OpsShipmentLeg::MODE_TRUCK, $chargeableKg);
                }
                if ($provHub->id !== $destHub->id) {
                    $this->addLeg($legs, $seq, OpsShipmentLeg::TYPE_DOMESTIC_LINEHAUL, $provHub, $destHub, OpsShipmentLeg::MODE_TRUCK, $chargeableKg, $multiplier);
                }
            } else {
                $scope = 'INTER_PROVINCE_DOMESTIC';
                $linehaulMode = $tierUpper === OpsCargoBooking::SERVICE_TIER_EXPRESS ? OpsShipmentLeg::MODE_AIR : OpsShipmentLeg::MODE_SEA;
                $gwOrig = $this->resolveGatewayForHub($originHub, $linehaulMode);
                $gwDest = $this->resolveGatewayForHub($destHub, $linehaulMode);

                $this->appendFeederChain($legs, $seq, $originHub, $gwOrig, $originHub, $chargeableKg);

                if ($gwOrig->id !== $gwDest->id) {
                    $this->addLeg($legs, $seq, OpsShipmentLeg::TYPE_DOMESTIC_LINEHAUL, $gwOrig, $gwDest, $linehaulMode, $chargeableKg, $multiplier);
                    $this->appendFeederChain($legs, $seq, $gwDest, $destHub, $destHub, $chargeableKg);
                } elseif ($gwDest->id !== $destHub->id) {
                    // Shared domestic gateway: route onward leg by truck so hub connectivity stays unbroken.
                    $destProvHub = $this->graphResolver->resolveServiceableParent($destHub);
                    $firstHop = ($destProvHub && $destProvHub->id !== $gwDest->id && $destProvHub->id !== $destHub->id) ? $destProvHub : $destHub;
                    $this->addLeg($legs, $seq, OpsShipmentLeg::TYPE_DOMESTIC_LINEHAUL, $gwDest, $firstHop, OpsShipmentLeg::MODE_TRUCK, $chargeableKg, $multiplier);
                    if ($firstHop->id !== $destHub->id) {
                        $this->addLeg($legs, $seq, OpsShipmentLeg::TYPE_FEEDER, $firstHop, $destHub, OpsShipmentLeg::MODE_TRUCK, $chargeableKg);
                    }
                }
            }
        } else {
            $scope = 'CROSS_BORDER';
            $linehaulMode = $tierUpper === OpsCargoBooking::SERVICE_TIER_EXPRESS
                ? OpsShipmentLeg::MODE_AIR
                : ($this->isLandConnected((string) $originHub->country_code, (string) $destHub->country_code) ? OpsShipmentLeg::MODE_TRUCK : OpsShipmentLeg::MODE_SEA);

            $gwOrig = $this->resolveGatewayForHub($originHub, $linehaulMode);
            $gwDest = $this->resolveGatewayForHub($destHub, $linehaulMode);

            $this->appendFeederChain($legs, $seq, $originHub, $gwOrig, $originHub, $chargeableKg);
            $this->addLeg($legs, $seq, OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL, $gwOrig, $gwDest, $linehaulMode, $chargeableKg, $multiplier, 'EXPORT');
            $this->appendFeederChain($legs, $seq, $gwDest, $destHub, $destHub, $chargeableKg);
        }

        $this->addLeg($legs, $seq, OpsShipmentLeg::TYPE_LAST_MILE, $destHub, $destHub, OpsShipmentLeg::MODE_TRUCK, $chargeableKg, $multiplier, pinKm: $destPinDistKm, sameHub: $sameHub);

        $baseFreight = round(array_sum(array_column($legs, 'leg_fee_idr')), 2);
        $insurance = $this->tariffCalculator->insuranceFee($declaredGoodsValue);
        $handlingFee = $sameHub ? 25000.0 : $this->tariffCalculator->handlingFeeForWeight($chargeableKg);
        $hours = $this->estimateTransitHours($legs, $tierUpper);

        return [
            'scope' => $scope,
            'service_tier' => $tierUpper,
            'linehaul_mode' => $linehaulMode,
            'multiplier' => $multiplier,
            'legs' => $legs,
            'total_distance_km' => round(array_sum(array_column($legs, 'distance_km')), 2),
            'out_of_radius_surcharge_idr' => array_sum(array_column($legs, 'out_of_radius_surcharge_idr')),
            'estimated_transit_hours' => $hours,
            'transit_days' => max(1, (int) ceil($hours / 24)),
            'base_freight_idr' => $baseFreight,
            'insurance_idr' => $insurance,
            'handling_fee_idr' => $handlingFee,
            'total_fee_idr' => round($baseFreight + $insurance + $handlingFee, 2),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $legs
     * @return Collection<int, OpsShipmentLeg>
     */
    public function persistLegsForBooking(OpsCargoBooking $booking, array $legs): Collection
    {
        $created = collect();

        foreach ($legs as $spec) {
            $fromHubId = (string) $spec['from_hub_id'];
            $assignee = $this->assignmentService->resolveAssigneeForHub($fromHubId);

            $created->push(OpsShipmentLeg::create([
                'cargo_booking_id' => $booking->id,
                'sequence_order' => (int) $spec['sequence_order'],
                'leg_type' => $spec['leg_type'],
                'from_hub_id' => $fromHubId,
                'to_hub_id' => (string) $spec['to_hub_id'],
                'transport_mode' => $spec['transport_mode'],
                'distance_km' => $spec['distance_km'] ?? null,
                'assigned_operator_id' => $assignee?->id,
                'leg_fee_idr' => (float) $spec['leg_fee_idr'],
                'customs_type' => $spec['customs_type'] ?? null,
                'status' => $assignee ? OpsShipmentLeg::STATUS_ASSIGNED : OpsShipmentLeg::STATUS_PENDING,
            ]));
        }

        return $created;
    }

    /**
     * @param  list<array<string, mixed>>  $legs
     */
    private function appendFeederChain(array &$legs, int &$seq, Port $from, Port $to, Port $spokeHub, float $chargeableKg): void
    {
        if ($from->id === $to->id) {
            return;
        }

        $provHub = $this->graphResolver->resolveServiceableParent($spokeHub);
        if ($provHub && $provHub->id !== $from->id && $provHub->id !== $to->id) {
            $this->addLeg($legs, $seq, OpsShipmentLeg::TYPE_FEEDER, $from, $provHub, OpsShipmentLeg::MODE_TRUCK, $chargeableKg);
            $this->addLeg($legs, $seq, OpsShipmentLeg::TYPE_FEEDER, $provHub, $to, OpsShipmentLeg::MODE_TRUCK, $chargeableKg);

            return;
        }

        $this->addLeg($legs, $seq, OpsShipmentLeg::TYPE_FEEDER, $from, $to, OpsShipmentLeg::MODE_TRUCK, $chargeableKg);
    }

    private function addLeg(
        array &$legs, int &$seq, string $legType, Port $fromHub, Port $toHub, string $mode,
        float $chargeableKg, float $multiplier = 1, ?string $customsType = null, ?float $pinKm = null, bool $sameHub = false,
    ): void {
        $km = max(0, round($pinKm ?? $this->tariffCalculator->segmentDistance($fromHub, $toHub, $mode), 2));
        $radius = (float) ($fromHub->service_radius_km ?? 50);
        $fee = match (true) {
            $sameHub => $this->tariffCalculator->localCourierFee($km, $chargeableKg, $multiplier),
            $pinKm !== null => $this->tariffCalculator->firstLastMileFee($km, $chargeableKg, $radius),
            $legType === OpsShipmentLeg::TYPE_FEEDER => $this->tariffCalculator->feederFee($km, $chargeableKg),
            default => $this->tariffCalculator->linehaulFee($fromHub, $toHub, $chargeableKg, $multiplier, $customsType !== null, $mode, $km),
        };
        $legs[] = [
            'sequence_order' => $seq++,
            'leg_type' => $legType,
            'from_hub_id' => $fromHub->id,
            'from_hub_name' => $fromHub->name,
            'to_hub_id' => $toHub->id,
            'to_hub_name' => $toHub->name,
            'transport_mode' => $mode,
            'distance_km' => $km,
            'leg_fee_idr' => $fee,
            'out_of_radius_surcharge_idr' => $pinKm !== null && ! $sameHub ? RouteTariffCalculator::outOfRadiusSurcharge($km, $radius) : 0.0,
            'customs_type' => $customsType,
        ];
    }

    private function estimateTransitHours(array $legs, string $tier): float
    {
        $hours = 0.0;
        foreach ($legs as $leg) {
            $speed = match ($leg['transport_mode']) {
                OpsShipmentLeg::MODE_SEA => 32,
                OpsShipmentLeg::MODE_AIR => 700,
                default => 45,
            };
            $dwell = match ($leg['leg_type']) {
                OpsShipmentLeg::TYPE_FIRST_MILE, OpsShipmentLeg::TYPE_LAST_MILE => 3,
                OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL => $tier === OpsCargoBooking::SERVICE_TIER_EXPRESS ? 6 : 12,
                default => 6,
            };
            $hours += $leg['distance_km'] / $speed + $dwell;
        }

        return round($hours, 2);
    }
}
