<?php

namespace App\Modules\Shared\Services\Routing;

use App\Modules\Shared\AI\AiManager;
use App\Modules\Shared\AI\AiQuotaGuard;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifestItem;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\Route;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
use App\Modules\Shared\Services\RoutingEngineService;
use App\Modules\Shared\Services\ShipmentEta;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use App\Notifications\ShipmentStatusNotification;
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
        $result = DB::transaction(function () use ($booking, $hub, $route, $choice, $request, $scope): array {
            $locked = OpsCargoBooking::with('escrowLedger')->lockForUpdate()->findOrFail($booking->id);
            $user = $request->user($scope);
            if ($scope === 'operator') {
                $profile = $user?->operatorProfile;
                abort_unless($profile?->isCountryOperator()
                    && OpsCargoBooking::forOperatorCountry($profile)->paidSettled()->whereKey($locked->id)->exists(), 403);
            }

            $legs = $locked->shipmentLegs()->lockForUpdate()->get();
            [$options, $replace] = $this->options($locked, $legs, $hub, $route);
            $option = collect($options)->firstWhere('choice', $choice);
            if ($option === null) {
                throw ValidationException::withMessages(['choice' => __('Route availability changed. Request fresh alternatives before applying.')]);
            }

            $start = $replace->first()->sequence_order;
            $end = $replace->last()->sequence_order;
            $replacement = collect($option['legs'])->values()->map(fn (array $spec, int $index) => $spec + ['sequence_order' => $start + $index]);
            $shift = $replacement->count() - $replace->count();
            if ($legs->max('sequence_order') + $shift > 255) {
                throw ValidationException::withMessages(['choice' => __('This route exceeds the supported leg count.')]);
            }

            $previousRouteId = $locked->route_id;
            $previousStatus = (string) $locked->cargo_status;
            $previousDistance = $locked->total_distance_km;

            OpsShipmentLeg::whereKey($replace->modelKeys())->delete();
            if ($shift !== 0) {
                $trailing = $legs->where('sequence_order', '>', $end);
                $trailing = $shift > 0
                    ? $trailing->sortByDesc('sequence_order')
                    : $trailing->sortBy('sequence_order');
                foreach ($trailing as $leg) {
                    $leg->update(['sequence_order' => $leg->sequence_order + $shift]);
                }
            }
            $new = $this->routing->persistLegsForBooking($locked, $replacement->all());
            $freshLegs = $locked->shipmentLegs()->orderBy('sequence_order')->get();
            $totalDistanceKm = round((float) $freshLegs->sum('distance_km'), 2);
            $newRouteId = $option['route_ids'][0] ?? $previousRouteId;

            $wasHeld = in_array($previousStatus, [OpsCargoBooking::STATUS_WEATHER_HOLD, OpsCargoBooking::STATUS_CLAIM_HOLD], true);
            $nextStatus = $previousStatus;
            if ($wasHeld && ! $locked->escrowLedger?->isFrozenOrRefunded()) {
                $nextStatus = $this->resolveResumedStatus($locked, $freshLegs, $start);
                $locked->shipmentLegs()
                    ->whereNotIn('status', [
                        OpsShipmentLeg::STATUS_COMPLETED,
                        OpsShipmentLeg::STATUS_FAILED,
                        OpsShipmentLeg::STATUS_CANCELLED,
                    ])
                    ->whereNotNull('sla_paused_at')
                    ->update(['sla_paused_at' => null]);
            }

            $locked->update([
                'route_id' => $newRouteId,
                'total_distance_km' => $totalDistanceKm,
                'cargo_status' => $nextStatus,
            ]);

            if ($locked->original_eta_at || $locked->current_eta_at) {
                app(ShipmentEta::class)->recalculate($locked->id, 'Alternate route applied', 'reroute');
            }

            OpsTrackingEvent::create([
                'cargo_booking_id' => $locked->id,
                'event_type' => 'shipment_rerouted',
                'source' => 'administrative',
                'actor_role' => $scope === 'operator' ? 'operator' : 'admin',
                'actor_user_id' => $user->id,
                'event_name' => ($wasHeld && $nextStatus !== $previousStatus)
                    ? __('Alternate route applied and shipment hold resumed')
                    : __('Alternate route applied'),
                'current_status' => $nextStatus,
                'operator_id' => $scope === 'operator' ? $user->operatorProfile->id : null,
                'event_timestamp' => now(),
            ]);

            AuditLogService::record(
                'SHIPMENT_REROUTED',
                'ops_cargo_bookings',
                $locked->id,
                [
                    'legs' => $replace->modelKeys(),
                    'route_id' => $previousRouteId,
                    'cargo_status' => $previousStatus,
                    'total_distance_km' => $previousDistance,
                ],
                [
                    'legs' => $new->pluck('id')->all(),
                    'route_id' => $newRouteId,
                    'route_ids' => $option['route_ids'],
                    'cargo_status' => $nextStatus,
                    'total_distance_km' => $totalDistanceKm,
                    'delta_hours' => $option['delta_hours'],
                    'delta_tariff' => $option['delta_tariff'],
                ],
                $request,
                $user,
                strtoupper($scope)
            );
            DB::afterCommit(fn () => app(LiveTelemetryCacheService::class)->forgetBooking($locked->id));

            return [
                'booking' => $locked->fresh(['shipper']),
                'option' => $option,
                'replaced' => $replace,
                'status' => $nextStatus,
            ];
        });

        $this->notifyStakeholders($result['booking'], $result['option'], $result['replaced'], $result['status']);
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
        $km = max(0, round($this->tariffs->segmentDistance($origin, $destination, $mode), 2));
        $configuredDistRate = match ($mode) {
            OpsShipmentLeg::MODE_AIR => 1200,
            OpsShipmentLeg::MODE_TRUCK => 1800,
            default => 450,
        };

        return [
            'leg_type' => $crossBorder ? OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL : OpsShipmentLeg::TYPE_DOMESTIC_LINEHAUL,
            'from_hub_id' => $origin->id,
            'to_hub_id' => $destination->id,
            'transport_mode' => $mode,
            'distance_km' => $km,
            'estimated_duration_seconds' => CorridorGraphResolver::corridorHours($route) * 3600,
            'customs_type' => $crossBorder ? 'EXPORT' : null,
            'leg_fee_idr' => $route->base_rate_per_kg !== null
                ? round(((float) $route->base_rate_per_kg * $weight + $km * $configuredDistRate) * $multiplier, 2)
                : $this->tariffs->linehaulFee($origin, $destination, $weight, $multiplier, $crossBorder, $mode, $km),
        ];
    }

    private function resolveResumedStatus(OpsCargoBooking $booking, Collection $legs, int $replacedStart): string
    {
        $activeLeg = $legs->firstWhere('status', OpsShipmentLeg::STATUS_IN_TRANSIT);
        if ($activeLeg instanceof OpsShipmentLeg) {
            return match ($activeLeg->leg_type) {
                OpsShipmentLeg::TYPE_FIRST_MILE => $booking->actual_pickup_at
                    ? OpsCargoBooking::STATUS_PICKED_UP : OpsCargoBooking::STATUS_BOOKED,
                OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL => OpsCargoBooking::STATUS_SAILING,
                OpsShipmentLeg::TYPE_LAST_MILE => 'OUT_FOR_DELIVERY',
                default => OpsCargoBooking::STATUS_IN_TRANSIT,
            };
        }

        $arrivedLeg = $legs->firstWhere('status', OpsShipmentLeg::STATUS_ARRIVED_HUB);
        if ($arrivedLeg instanceof OpsShipmentLeg) {
            return $arrivedLeg->leg_type === OpsShipmentLeg::TYPE_FIRST_MILE
                ? OpsCargoBooking::STATUS_GATE_IN
                : OpsCargoBooking::STATUS_IN_TRANSIT;
        }

        $completedPrior = $legs->where('sequence_order', '<', $replacedStart)
            ->whereIn('status', [OpsShipmentLeg::STATUS_COMPLETED, OpsShipmentLeg::STATUS_HANDED_OVER]);
        if ($completedPrior->isEmpty()) {
            return $booking->actual_pickup_at ? OpsCargoBooking::STATUS_PICKED_UP : OpsCargoBooking::STATUS_BOOKED;
        }

        if ($completedPrior->count() === 1 && $completedPrior->first()?->leg_type === OpsShipmentLeg::TYPE_FIRST_MILE) {
            return OpsCargoBooking::STATUS_GATE_IN;
        }

        return OpsCargoBooking::STATUS_IN_TRANSIT;
    }

    private function notifyStakeholders(OpsCargoBooking $booking, array $option, Collection $replaced, string $status): void
    {
        $hubsLabel = implode(' -> ', $option['hubs']);

        try {
            if ($booking->shipper) {
                $booking->shipper->notify(new ShipmentStatusNotification(
                    $booking->tracking_number,
                    $status,
                    __('Shipment Route Updated'),
                    __('Shipment :tracking has been rerouted via :hubs.', [
                        'tracking' => $booking->tracking_number,
                        'hubs' => $hubsLabel,
                    ]),
                    route('customer.bookings.show', $booking->id, false)
                ));
            }
            WaNotificationService::notifyBookingStatusUpdated($booking, __('Alternate route applied'), $hubsLabel);
        } catch (Throwable) {
        }

        $oldHubIds = $replaced->flatMap(fn (OpsShipmentLeg $leg): array => [$leg->from_hub_id, $leg->to_hub_id])
            ->filter()
            ->unique()
            ->values()
            ->all();
        $newHubIds = collect($option['hubs'])->filter()->unique()->values()->all();
        $targetHubIds = array_values(array_diff($newHubIds, $oldHubIds));
        if ($targetHubIds === []) {
            $targetHubIds = $newHubIds;
        }

        $countryCodes = Port::whereKey($targetHubIds)
            ->pluck('country_code')
            ->map(fn ($cc): string => strtoupper(trim((string) $cc)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($countryCodes === []) {
            return;
        }

        $operators = OpsOperatorProfile::query()
            ->with('user')
            ->whereIn('country_code', $countryCodes)
            ->whereHas('user', fn ($q) => $q->where('status', 'ACTIVE'))
            ->get();

        $notifiedUserIds = [];
        foreach ($operators as $profile) {
            $opUser = $profile->user;
            if (! $opUser || isset($notifiedUserIds[$opUser->id])) {
                continue;
            }
            $notifiedUserIds[$opUser->id] = true;

            try {
                $opUser->notify(new ShipmentStatusNotification(
                    $booking->tracking_number,
                    $status,
                    __('Rerouted Shipment Assigned to Corridor'),
                    __('Shipment :tracking was rerouted through :hubs.', [
                        'tracking' => $booking->tracking_number,
                        'hubs' => $hubsLabel,
                    ]),
                    route('operator.bookings.show', $booking->id, false)
                ));
            } catch (Throwable) {
            }
        }
    }
}
