<?php

namespace App\Modules\Shared\Services;

use App\Modules\Operator\Services\OperatorAssignmentService;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\Maps\BaseMapBuilder;
use App\Modules\Shared\Services\Routing\CorridorGraphResolver;
use App\Modules\Shared\Services\Routing\RouteTariffCalculator;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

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
        float $declaredGoodsValue = 0.0,
        bool $baseRouteOnly = false
    ): array {
        $tierUpper = strtoupper(trim($serviceTier)) === OpsCargoBooking::SERVICE_TIER_EXPRESS
            ? OpsCargoBooking::SERVICE_TIER_EXPRESS
            : OpsCargoBooking::SERVICE_TIER_REGULAR;

        $this->validateSafety($tierUpper, $cargoType, $weightKg, $originHub, $destHub);

        $multiplier = $this->tariffCalculator->resolveMultiplier($tierUpper, $cargoType);
        $chargeableKg = $baseRouteOnly ? 0.0 : $this->tariffCalculator->chargeableWeightKg($weightKg, $volumeCbm);
        $sameHub = $originHub->id === $destHub->id;

        $effectiveOrigin = $originHub;
        $effectiveDest = $destHub;
        $effectiveOriginPinKm = $originPinDistKm;
        $effectiveDestPinKm = $destPinDistKm;

        if (! $sameHub) {
            if ($tierUpper === OpsCargoBooking::SERVICE_TIER_EXPRESS) {
                [$effectiveOrigin, $effectiveOriginPinKm] = $this->snapEndpointHub(
                    $originHub,
                    $this->resolveMetroAirport($originHub),
                    $effectiveOriginPinKm,
                    false
                );
                [$effectiveDest, $effectiveDestPinKm] = $this->snapEndpointHub(
                    $destHub,
                    $this->resolveMetroAirport($destHub),
                    $effectiveDestPinKm,
                    true
                );
            } else {
                [$effectiveOrigin, $effectiveOriginPinKm] = $this->snapEndpointHub(
                    $originHub,
                    $this->resolveMetroSeaport($originHub),
                    $effectiveOriginPinKm,
                    false
                );
                [$effectiveDest, $effectiveDestPinKm] = $this->snapEndpointHub(
                    $destHub,
                    $this->resolveMetroSeaport($destHub),
                    $effectiveDestPinKm,
                    true
                );
            }

            $sameHub = $effectiveOrigin->id === $effectiveDest->id;
        }

        $legs = [];
        $seq = 1;
        $linehaulMode = OpsShipmentLeg::MODE_TRUCK;

        $this->addLeg($legs, $seq, OpsShipmentLeg::TYPE_FIRST_MILE, $effectiveOrigin, $effectiveOrigin, OpsShipmentLeg::MODE_TRUCK, $chargeableKg, $multiplier, pinKm: $effectiveOriginPinKm, sameHub: $sameHub);

        if ($sameHub) {
            $scope = 'SAME_HUB';
        } elseif (strtoupper((string) $effectiveOrigin->country_code) === strtoupper((string) $effectiveDest->country_code)) {
            $origProvId = $effectiveOrigin->hub_tier === Port::TIER_PROVINCIAL_HUB ? $effectiveOrigin->id : $effectiveOrigin->parent_hub_id;
            $destProvId = $effectiveDest->hub_tier === Port::TIER_PROVINCIAL_HUB ? $effectiveDest->id : $effectiveDest->parent_hub_id;

            if ($origProvId && $origProvId === $destProvId) {
                $scope = 'SAME_PROVINCE';
                $provHub = Port::find($origProvId) ?? $effectiveOrigin;
                if ($effectiveOrigin->id !== $provHub->id) {
                    $this->addLeg($legs, $seq, OpsShipmentLeg::TYPE_FEEDER, $effectiveOrigin, $provHub, $this->resolveDomesticHopMode($effectiveOrigin, $provHub, $tierUpper), $chargeableKg);
                }
                if ($provHub->id !== $effectiveDest->id) {
                    $this->addLeg($legs, $seq, OpsShipmentLeg::TYPE_DOMESTIC_LINEHAUL, $provHub, $effectiveDest, $this->resolveDomesticHopMode($provHub, $effectiveDest, $tierUpper), $chargeableKg, $multiplier);
                }
            } else {
                $scope = 'INTER_PROVINCE_DOMESTIC';
                $sameIslandRegular = $tierUpper !== OpsCargoBooking::SERVICE_TIER_EXPRESS
                    && $this->graphResolver->areHubsLandConnected($effectiveOrigin, $effectiveDest);

                if ($sameIslandRegular) {
                    $linehaulMode = OpsShipmentLeg::MODE_TRUCK;
                    $this->addLeg($legs, $seq, OpsShipmentLeg::TYPE_DOMESTIC_LINEHAUL, $effectiveOrigin, $effectiveDest, OpsShipmentLeg::MODE_TRUCK, $chargeableKg, $multiplier);
                } else {
                    $linehaulMode = $tierUpper === OpsCargoBooking::SERVICE_TIER_EXPRESS ? OpsShipmentLeg::MODE_AIR : OpsShipmentLeg::MODE_SEA;
                    $gwOrig = $this->resolveGatewayForHub($effectiveOrigin, $linehaulMode);
                    $gwDest = $this->resolveGatewayForHub($effectiveDest, $linehaulMode);

                    $this->appendFeederChain($legs, $seq, $effectiveOrigin, $gwOrig, $effectiveOrigin, $chargeableKg, $tierUpper);

                    if ($gwOrig->id !== $gwDest->id) {
                        $this->addLeg($legs, $seq, OpsShipmentLeg::TYPE_DOMESTIC_LINEHAUL, $gwOrig, $gwDest, $linehaulMode, $chargeableKg, $multiplier);
                        $this->appendFeederChain($legs, $seq, $gwDest, $effectiveDest, $effectiveDest, $chargeableKg, $tierUpper);
                    } elseif ($gwDest->id !== $effectiveDest->id) {
                        // Shared domestic gateway: avoid cross-island truck hops when landmasses are separated by sea.
                        $destProvHub = $this->graphResolver->resolveServiceableParent($effectiveDest);
                        $firstHop = ($destProvHub && $destProvHub->id !== $gwDest->id && $destProvHub->id !== $effectiveDest->id) ? $destProvHub : $effectiveDest;
                        $this->addLeg($legs, $seq, OpsShipmentLeg::TYPE_DOMESTIC_LINEHAUL, $gwDest, $firstHop, $this->resolveDomesticHopMode($gwDest, $firstHop, $tierUpper), $chargeableKg, $multiplier);
                        if ($firstHop->id !== $effectiveDest->id) {
                            $this->addLeg($legs, $seq, OpsShipmentLeg::TYPE_FEEDER, $firstHop, $effectiveDest, $this->resolveDomesticHopMode($firstHop, $effectiveDest, $tierUpper), $chargeableKg);
                        }
                    }
                }
            }
        } else {
            $scope = 'CROSS_BORDER';
            $linehaulMode = $tierUpper === OpsCargoBooking::SERVICE_TIER_EXPRESS
                ? OpsShipmentLeg::MODE_AIR
                : ($this->graphResolver->areHubsLandConnected($effectiveOrigin, $effectiveDest) ? OpsShipmentLeg::MODE_TRUCK : OpsShipmentLeg::MODE_SEA);

            $gwOrig = $this->resolveGatewayForHub($effectiveOrigin, $linehaulMode);
            $gwDest = $this->resolveGatewayForHub($effectiveDest, $linehaulMode);

            $this->appendFeederChain($legs, $seq, $effectiveOrigin, $gwOrig, $effectiveOrigin, $chargeableKg, $tierUpper);
            $this->addLeg($legs, $seq, OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL, $gwOrig, $gwDest, $linehaulMode, $chargeableKg, $multiplier, 'EXPORT');
            $this->appendFeederChain($legs, $seq, $gwDest, $effectiveDest, $effectiveDest, $chargeableKg, $tierUpper);
        }

        $this->addLeg($legs, $seq, OpsShipmentLeg::TYPE_LAST_MILE, $effectiveDest, $effectiveDest, OpsShipmentLeg::MODE_TRUCK, $chargeableKg, $multiplier, pinKm: $effectiveDestPinKm, sameHub: $sameHub);

        $corridorTriples = $this->collectCorridorTriples($legs, $originHub, $destHub, $effectiveOrigin, $effectiveDest, $linehaulMode);
        $deactivatedCorridor = $this->tariffCalculator->findDeactivatedCorridor($corridorTriples);
        if ($deactivatedCorridor !== null) {
            throw ValidationException::withMessages([
                'serviceTier' => __('The selected shipping corridor (:origin -> :destination via :mode) is currently deactivated.', [
                    'origin' => $deactivatedCorridor->origin_port_id,
                    'destination' => $deactivatedCorridor->destination_port_id,
                    'mode' => $deactivatedCorridor->transport_mode,
                ]),
            ]);
        }

        $baseFreight = round(array_sum(array_column($legs, 'leg_fee_idr')), 2);
        $insurance = $baseRouteOnly ? 0.0 : $this->tariffCalculator->insuranceFee($declaredGoodsValue);
        $handlingFee = $baseRouteOnly ? 0.0 : ($sameHub ? 25000.0 : $this->tariffCalculator->handlingFeeForWeight($chargeableKg));
        $hours = $this->estimateTransitHours($legs, $tierUpper, $effectiveOrigin, $effectiveDest, $linehaulMode, $corridorTriples);

        return [
            'scope' => $scope,
            'service_tier' => $tierUpper,
            'linehaul_mode' => $linehaulMode,
            'effective_origin_hub' => $effectiveOrigin->id,
            'effective_destination_hub' => $effectiveDest->id,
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
                'estimated_duration_seconds' => $spec['estimated_duration_seconds'] ?? null,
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
    private function appendFeederChain(
        array &$legs,
        int &$seq,
        Port $from,
        Port $to,
        Port $spokeHub,
        float $chargeableKg,
        string $serviceTier = OpsCargoBooking::SERVICE_TIER_REGULAR
    ): void {
        if ($from->id === $to->id) {
            return;
        }

        $provHub = $this->graphResolver->resolveServiceableParent($spokeHub);
        if ($provHub && $provHub->id !== $from->id && $provHub->id !== $to->id) {
            $this->addLeg($legs, $seq, OpsShipmentLeg::TYPE_FEEDER, $from, $provHub, $this->resolveDomesticHopMode($from, $provHub, $serviceTier), $chargeableKg);
            $this->addLeg($legs, $seq, OpsShipmentLeg::TYPE_FEEDER, $provHub, $to, $this->resolveDomesticHopMode($provHub, $to, $serviceTier), $chargeableKg);

            return;
        }

        $this->addLeg($legs, $seq, OpsShipmentLeg::TYPE_FEEDER, $from, $to, $this->resolveDomesticHopMode($from, $to, $serviceTier), $chargeableKg);
    }

    /**
     * @return array{0: Port, 1: float}
     */
    private function snapEndpointHub(Port $hub, ?Port $target, float $pinDistKm, bool $isDestination): array
    {
        if ($target === null) {
            return [$hub, $pinDistKm];
        }

        if ($pinDistKm > 0.0) {
            $transferKm = $isDestination
                ? $this->tariffCalculator->segmentDistance($target, $hub, OpsShipmentLeg::MODE_TRUCK)
                : $this->tariffCalculator->segmentDistance($hub, $target, OpsShipmentLeg::MODE_TRUCK);
            $pinDistKm = round($pinDistKm + $transferKm * 0.5, 2);
        }

        return [$target, $pinDistKm];
    }

    private function resolveMetroAirport(Port $hub): ?Port
    {
        if ($hub->port_type === 'AIRPORT') {
            return null;
        }

        $airGw = $this->resolveGatewayForHub($hub, OpsShipmentLeg::MODE_AIR);
        if ($airGw->id === $hub->id || $airGw->port_type !== 'AIRPORT') {
            return null;
        }

        if (! $this->graphResolver->areHubsLandConnected($hub, $airGw)) {
            return null;
        }

        $km = BaseMapBuilder::haversineKm(
            (float) $hub->latitude,
            (float) $hub->longitude,
            (float) $airGw->latitude,
            (float) $airGw->longitude
        );

        return $km <= 80.0 ? $airGw : null;
    }

    private function resolveMetroSeaport(Port $hub): ?Port
    {
        if ($hub->port_type !== 'AIRPORT') {
            return null;
        }

        $seaGw = $this->resolveGatewayForHub($hub, OpsShipmentLeg::MODE_SEA);
        if ($seaGw->id === $hub->id || $seaGw->port_type !== 'SEAPORT') {
            return null;
        }

        if (! $this->graphResolver->areHubsLandConnected($hub, $seaGw)) {
            return null;
        }

        $km = BaseMapBuilder::haversineKm(
            (float) $hub->latitude,
            (float) $hub->longitude,
            (float) $seaGw->latitude,
            (float) $seaGw->longitude
        );

        return $km <= 80.0 ? $seaGw : null;
    }

    private function resolveDomesticHopMode(Port $from, Port $to, string $serviceTier): string
    {
        if ($this->graphResolver->areHubsLandConnected($from, $to)) {
            return OpsShipmentLeg::MODE_TRUCK;
        }

        if ($serviceTier === OpsCargoBooking::SERVICE_TIER_EXPRESS && ($from->port_type === 'AIRPORT' || $to->port_type === 'AIRPORT')) {
            return OpsShipmentLeg::MODE_AIR;
        }

        return OpsShipmentLeg::MODE_SEA;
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

    /**
     * @param  list<array<string, mixed>>  $legs
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function collectCorridorTriples(
        array $legs,
        Port $originHub,
        Port $destHub,
        Port $effectiveOrigin,
        Port $effectiveDest,
        string $linehaulMode
    ): array {
        $triples = [];
        foreach ($legs as $leg) {
            if ($leg['from_hub_id'] !== $leg['to_hub_id']) {
                $triples[] = [(string) $leg['from_hub_id'], (string) $leg['to_hub_id'], (string) $leg['transport_mode']];
            }
        }

        if ($effectiveOrigin->id !== $effectiveDest->id) {
            $triples[] = [$effectiveOrigin->id, $effectiveDest->id, $linehaulMode];
            if ($originHub->id !== $destHub->id && ($originHub->id !== $effectiveOrigin->id || $destHub->id !== $effectiveDest->id)) {
                $triples[] = [$originHub->id, $destHub->id, $linehaulMode];
            }
        }

        return $triples;
    }

    /**
     * @param  list<array<string, mixed>>  $legs
     * @param  list<array{0: string, 1: string, 2: string}>  $corridorTriples
     */
    private function estimateTransitHours(
        array &$legs,
        string $tier,
        ?Port $effectiveOrigin = null,
        ?Port $effectiveDest = null,
        ?string $linehaulMode = null,
        array $corridorTriples = []
    ): float {
        $configuredHours = $this->tariffCalculator->configuredTransitHoursMap($corridorTriples);
        $localHours = 0.0;
        $corridorLegHours = 0.0;
        $hasPerLegOverride = false;

        foreach ($legs as &$leg) {
            $isLocal = $leg['from_hub_id'] === $leg['to_hub_id'];
            $modeKey = strtoupper((string) $leg['transport_mode']) === 'TRUCK' ? 'LAND' : strtoupper((string) $leg['transport_mode']);
            $tripleKey = "{$leg['from_hub_id']}:{$leg['to_hub_id']}:{$modeKey}";

            if (! $isLocal && isset($configuredHours[$tripleKey])) {
                $legHours = (float) $configuredHours[$tripleKey];
                $hasPerLegOverride = true;
            } else {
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
                $legHours = $leg['distance_km'] / $speed + $dwell;
            }

            $leg['estimated_duration_seconds'] = (int) round($legHours * 3600);
            if (in_array($leg['leg_type'], [OpsShipmentLeg::TYPE_FIRST_MILE, OpsShipmentLeg::TYPE_LAST_MILE], true)) {
                $localHours += $legHours;
            } else {
                $corridorLegHours += $legHours;
            }
        }

        unset($leg);
        if (! $hasPerLegOverride && $effectiveOrigin && $effectiveDest && $effectiveOrigin->id !== $effectiveDest->id && $linehaulMode) {
            $directMode = strtoupper($linehaulMode) === 'TRUCK' ? 'LAND' : strtoupper($linehaulMode);
            $directKey = "{$effectiveOrigin->id}:{$effectiveDest->id}:{$directMode}";
            if (isset($configuredHours[$directKey])) {
                $directHours = (float) $configuredHours[$directKey];
                foreach ($legs as &$leg) {
                    if (! in_array($leg['leg_type'], [OpsShipmentLeg::TYPE_FIRST_MILE, OpsShipmentLeg::TYPE_LAST_MILE], true) && $corridorLegHours > 0) {
                        $leg['estimated_duration_seconds'] = (int) round($leg['estimated_duration_seconds'] * $directHours / $corridorLegHours);
                    }
                }
                unset($leg);
                $corridorLegHours = $directHours;
            }
        }

        return round($localHours + $corridorLegHours, 2);
    }
}
