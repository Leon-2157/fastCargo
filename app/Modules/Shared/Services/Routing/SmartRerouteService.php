<?php

namespace App\Modules\Shared\Services\Routing;

use App\Modules\Shared\AI\AiManager;
use App\Modules\Shared\AI\AiQuotaGuard;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifestItem;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\Route;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
use App\Modules\Shared\Services\RoutingEngineService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class SmartRerouteService
{
    public function __construct(
        private readonly CorridorGraphResolver $graph,
        private readonly RouteTariffCalculator $tariffs,
        private readonly RoutingEngineService $routing,
        private readonly AiQuotaGuard $quota,
    ) {}

    public function recommend(OpsCargoBooking $booking, ?string $hub, ?string $route, string $scope, string $actor): array
    {
        [$options] = $this->options($booking, $booking->shipmentLegs()->get(), $hub, $route);
        $summary = null;
        if ($options !== [] && $this->quota->allow($scope, $actor)) {
            $start = hrtime(true);
            try {
                $summary = AiManager::summarize(array_map(
                    fn (array $option) => array_intersect_key($option, array_flip(['hubs', 'delta_hours', 'delta_tariff'])), $options
                ), 'Compare these FastCargo alternate routes in two sentences, using only the provided ETA and cost differences.');
            } catch (Throwable) {
                $summary = null;
            }
            $this->quota->record((int) round((hrtime(true) - $start) / 1e6), $summary !== null);
        }

        return ['options' => $options, 'summary' => $summary];
    }

    public function apply(OpsCargoBooking $booking, ?string $hub, ?string $route, string $choice, Request $request, string $scope): void
    {
        DB::transaction(function () use ($booking, $hub, $route, $choice, $request, $scope): void {
            $locked = OpsCargoBooking::lockForUpdate()->findOrFail($booking->id);
            $user = $request->user($scope);
            if ($scope === 'operator') {
                abort_unless($user?->operatorProfile?->isCountryOperator()
                    && $locked->assigned_operator_id === $user->operatorProfile->id
                    && OpsCargoBooking::paidSettled()->whereKey($locked->id)->exists(), 403);
            }

            $legs = $locked->shipmentLegs()->lockForUpdate()->get();
            [$options, $replace] = $this->options($locked, $legs, $hub, $route);
            $option = collect($options)->firstWhere('choice', $choice);
            if ($option === null) {
                throw ValidationException::withMessages(['choice' => 'Route availability changed. Request fresh alternatives before applying.']);
            }

            $start = $replace->first()->sequence_order;
            $end = $replace->last()->sequence_order;
            $replacement = collect($option['legs'])->values()->map(fn (array $spec, int $index) => $spec + ['sequence_order' => $start + $index]);
            $shift = $replacement->count() - $replace->count();
            if ($legs->max('sequence_order') + $shift > 255) {
                throw ValidationException::withMessages(['choice' => 'This route exceeds the supported leg count.']);
            }

            OpsShipmentLeg::whereKey($replace->modelKeys())->delete();
            foreach ($legs->where('sequence_order', '>', $end) as $leg) {
                $leg->update(['sequence_order' => $leg->sequence_order + $shift]);
            }
            $new = $this->routing->persistLegsForBooking($locked, $replacement->all());
            $point = Port::findOrFail($replacement->first()['from_hub_id']);
            OpsTrackingEvent::create([
                'cargo_booking_id' => $locked->id, 'event_name' => 'Alternate route applied',
                'current_status' => $locked->cargo_status, 'operator_id' => $scope === 'operator' ? $user->operatorProfile->id : null,
                'latitude' => $point->latitude, 'longitude' => $point->longitude, 'event_timestamp' => now(),
            ]);
            AuditLogService::record('SHIPMENT_REROUTED', 'ops_cargo_bookings', $locked->id,
                ['legs' => $replace->modelKeys()], ['legs' => $new->pluck('id')->all(), 'route_ids' => $option['route_ids'],
                    'delta_hours' => $option['delta_hours'], 'delta_tariff' => $option['delta_tariff']],
                $request, $user, strtoupper($scope));
            DB::afterCommit(fn () => app(LiveTelemetryCacheService::class)->forgetBooking($locked->id));
        });
    }

    private function options(OpsCargoBooking $booking, Collection $legs, ?string $excludedHub, ?string $excludedRoute): array
    {
        $empty = [[], collect()];
        if ($booking->isExecutionHalted() && ! in_array($booking->cargo_status, ['CLAIM_HOLD', 'WEATHER_HOLD'], true)) {
            return $empty;
        }
        $lastStarted = $legs->whereNotIn('status', [OpsShipmentLeg::STATUS_ASSIGNED, OpsShipmentLeg::STATUS_PENDING])->max('sequence_order') ?? 0;
        $replace = $legs->where('sequence_order', '>', $lastStarted)
            ->filter(fn (OpsShipmentLeg $leg) => ! $leg->isLocalDeliveryStep())
            ->sortBy('sequence_order')->values();
        if ($replace->isEmpty() || $replace->contains(fn (OpsShipmentLeg $leg) => $leg->manifest_id || $leg->departed_at)
            || OpsManifestItem::whereIn('shipment_leg_id', $replace->modelKeys())->exists()) {
            return $empty;
        }

        $origin = $replace->first()->from_hub_id;
        $destination = $replace->last()->to_hub_id;
        if (! $origin || ! $destination) {
            return $empty;
        }

        $modes = $booking->service_tier === 'EXPRESS' ? ['AIR', 'LAND'] : ['SEA', 'LAND'];
        $cargoType = strtoupper((string) $booking->cargo_type);
        if (in_array($cargoType, ['HAZMAT', 'DANGEROUS_GOODS'], true)) {
            $modes = array_diff($modes, ['AIR']);
        }

        $active = Route::where('is_active', true)->with(['originPort', 'destinationPort'])->get();
        $currentEdges = $replace->map(function (OpsShipmentLeg $leg) use ($active): ?Route {
            $mode = $leg->transport_mode === 'TRUCK' ? 'LAND' : $leg->transport_mode;

            return $active->first(fn (Route $edge) => $edge->origin_port_id === $leg->from_hub_id
                && $edge->destination_port_id === $leg->to_hub_id && $edge->transport_mode === $mode);
        });
        $currentRoutes = $currentEdges->filter()->pluck('id')->all();
        $oldHours = $replace->values()->map(fn (OpsShipmentLeg $leg, int $i) => isset($currentEdges[$i])
            ? CorridorGraphResolver::corridorHours($currentEdges[$i]) : match ($leg->transport_mode) {
                'AIR' => 12,
                'SEA' => 48,
                default => 24,
            })->sum();
        $paths = $this->graph->alternatePaths($origin, $destination, array_filter([$excludedHub]), array_filter([$excludedRoute]), $modes);
        $weight = $this->tariffs->chargeableWeightKg((float) $booking->total_weight_kg, (float) $booking->total_volume_cbm);
        $multiplier = $this->tariffs->resolveMultiplier((string) $booking->service_tier, $cargoType);
        $options = [];
        foreach ($paths as $path) {
            $ids = array_map(fn (Route $edge) => $edge->id, $path['edges']);
            if ($ids === $currentRoutes && count($ids) === $replace->count()) {
                continue;
            }
            $spec = array_map(fn (Route $edge) => $this->legSpec($edge, $weight, $multiplier), $path['edges']);
            $options[] = [
                'choice' => hash('sha256', json_encode([$replace->modelKeys(), $ids, $spec, $path['hours']], JSON_THROW_ON_ERROR)),
                'hubs' => $path['hubs'], 'route_ids' => $ids, 'legs' => $spec,
                'delta_hours' => $path['hours'] - $oldHours,
                'delta_tariff' => round(array_sum(array_column($spec, 'leg_fee_idr')) - (float) $replace->sum('leg_fee_idr'), 2),
            ];
        }

        return [$options, $replace];
    }

    private function legSpec(Route $route, float $weight, float $multiplier): array
    {
        $origin = $route->originPort;
        $destination = $route->destinationPort;
        $crossBorder = $origin->country_code !== $destination->country_code;
        $mode = $route->transport_mode === 'LAND' ? 'TRUCK' : $route->transport_mode;

        return [
            'leg_type' => $crossBorder ? OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL : OpsShipmentLeg::TYPE_DOMESTIC_LINEHAUL,
            'from_hub_id' => $origin->id, 'to_hub_id' => $destination->id, 'transport_mode' => $mode,
            'customs_type' => $crossBorder ? 'EXPORT' : null,
            'leg_fee_idr' => $route->base_rate_per_kg !== null
                ? round((float) $route->base_rate_per_kg * $weight * $multiplier, 2)
                : $this->tariffs->linehaulFee($origin, $destination, $weight, $multiplier, $crossBorder),
        ];
    }
}
