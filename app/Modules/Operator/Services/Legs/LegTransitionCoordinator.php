<?php

namespace App\Modules\Operator\Services\Legs;

use App\Events\FleetLocationUpdated;
use App\Jobs\DispatchLegTelemetryJob;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsFleetTelemetry;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Services\EscrowSettlementService;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Testing\Fakes\QueueFake;

class LegTransitionCoordinator
{
    public function __construct(private readonly EscrowSettlementService $escrowService) {}

    public function startLegInternal(
        OpsShipmentLeg $leg,
        OpsCargoBooking $booking,
        ?OpsOperatorProfile $actor,
        string $verb
    ): OpsShipmentLeg {
        $now = now();
        $mode = strtoupper((string) ($leg->transport_mode ?: OpsShipmentLeg::MODE_SEA));
        $durationMs = (int) config("telemetry.mode_duration_ms.{$mode}", 10000);
        $slaHours = match ($mode) {
            OpsShipmentLeg::MODE_AIR => 24,
            OpsShipmentLeg::MODE_TRUCK => 48,
            default => 96,
        };

        $leg->update([
            'status' => OpsShipmentLeg::STATUS_IN_TRANSIT,
            'departed_at' => $leg->departed_at ?? $now,
            'telemetry_started_at' => $now,
            'telemetry_duration_ms' => $durationMs,
            'sla_due_at' => $leg->sla_due_at ?? $now->copy()->addHours($slaHours),
            'assigned_operator_id' => $leg->assigned_operator_id ?: $actor?->id,
            'customs_cleared_at' => $leg->customs_type === 'EXPORT' ? ($leg->customs_cleared_at ?? $now) : $leg->customs_cleared_at,
        ]);

        $nextBookingStatus = $this->resolveBookingStatusForLeg($leg);
        $booking->update(['cargo_status' => $nextBookingStatus]);

        $this->recordTrackingEvent(
            $booking,
            "Leg #{$leg->sequence_order} ({$leg->leg_type} / {$leg->transport_mode}) {$verb} from ".($leg->fromHub?->name ?? $leg->from_hub_id),
            $nextBookingStatus,
            (float) ($leg->fromHub?->latitude ?? $booking->origin_lat ?? -6.1050),
            (float) ($leg->fromHub?->longitude ?? $booking->origin_lng ?? 106.8847),
            $actor?->id,
            $now
        );

        $this->escrowService->syncFromLegProgress($booking, $leg->fresh());

        return $leg;
    }

    public function markLegCompleted(OpsShipmentLeg $leg, CarbonInterface $now, ?string $fallbackOperatorId = null): void
    {
        $leg->update([
            'status' => OpsShipmentLeg::STATUS_COMPLETED,
            'arrived_at' => $leg->arrived_at ?? $now,
            'arrived_at_hub_at' => $leg->arrived_at_hub_at ?? $leg->arrived_at ?? $now,
            'handed_over_at' => $now,
            'assigned_operator_id' => $fallbackOperatorId !== null
                ? ($leg->assigned_operator_id ?: $fallbackOperatorId)
                : $leg->assigned_operator_id,
            'customs_cleared_at' => $leg->leg_type === OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL
                ? ($leg->customs_cleared_at ?? $now)
                : $leg->customs_cleared_at,
        ]);
    }

    public function resolveBookingStatusForLeg(OpsShipmentLeg $leg): string
    {
        return match ($leg->leg_type) {
            OpsShipmentLeg::TYPE_FIRST_MILE => OpsCargoBooking::STATUS_BOOKED,
            OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL => OpsCargoBooking::STATUS_SAILING,
            OpsShipmentLeg::TYPE_LAST_MILE => 'OUT_FOR_DELIVERY',
            default => OpsCargoBooking::STATUS_IN_TRANSIT,
        };
    }

    public function queueStep(string $legId, int $step, int $totalSteps, bool $delayed, int $delayMs = 1000): void
    {
        // Avoid synchronous 30+ step cascades in non-faked unit/feature tests while preserving QueueFake & Redis behavior.
        $isFakeQueue = Queue::getFacadeRoot() instanceof QueueFake;
        if (config('queue.default') === 'sync' && ! $isFakeQueue) {
            return;
        }

        $pending = DispatchLegTelemetryJob::dispatch($legId, $step, $totalSteps);
        if ($delayed) {
            $pending->delay(now()->addMilliseconds(max(250, $delayMs)));
        }
    }

    public function broadcastInitialTelemetry(OpsShipmentLeg $leg, OpsCargoBooking $booking, int $totalSteps): void
    {
        $mode = strtoupper((string) ($leg->transport_mode ?: OpsShipmentLeg::MODE_SEA));
        $durationMs = (int) ($leg->telemetry_duration_ms ?: config("telemetry.mode_duration_ms.{$mode}", 10000));
        [$sLat, $sLng, $eLat, $eLng] = DispatchLegTelemetryJob::resolveLegEndpoints($leg);
        $segment = app(RouteGeometryService::class)->resolveSegment($mode, $sLat, $sLng, $eLat, $eLng);
        $geometry = $segment['coordinates'] ?? [[$sLng, $sLat], [$eLng, $eLat]];
        $speed = match ($mode) {
            OpsShipmentLeg::MODE_AIR => 420.0,
            OpsShipmentLeg::MODE_SEA => 18.5,
            default => 42.0,
        };
        $startedAtIso = ($leg->telemetry_started_at ?? now())->toIso8601String();
        $carrierName = $leg->manifest?->vessel_or_vehicle_name ?? "FastCargo {$mode}";
        $corridor = ($leg->from_hub_id ?? 'PIN').' -> '.($leg->to_hub_id ?? 'PIN');
        $isLocal = $leg->isLocalDeliveryStep();
        $maskedLat = (float) ($leg->fromHub?->latitude ?? $leg->toHub?->latitude ?? $sLat);
        $maskedLng = (float) ($leg->fromHub?->longitude ?? $leg->toHub?->longitude ?? $sLng);

        app(LiveTelemetryCacheService::class)->recordLegStep($leg, [
            'cargo_booking_id' => $leg->cargo_booking_id,
            'tracking_number' => $booking->tracking_number,
            'leg_id' => $leg->id,
            'sequence_order' => $leg->sequence_order,
            'leg_type' => $leg->leg_type,
            'transport_mode' => $mode,
            'carrier_name' => $carrierName,
            'corridor' => $corridor,
            'latitude' => $sLat,
            'longitude' => $sLng,
            'masked_latitude' => $isLocal ? $maskedLat : $sLat,
            'masked_longitude' => $isLocal ? $maskedLng : $sLng,
            'is_local_delivery' => $isLocal,
            'speed_knots' => $speed,
            'heading_degrees' => 0.0,
            'geometry' => $geometry,
            'started_at' => $startedAtIso,
            'duration_ms' => $durationMs,
            'fraction' => 0.0,
            'step' => 0,
            'total_steps' => $totalSteps,
            'status' => OpsShipmentLeg::STATUS_IN_TRANSIT,
            'recorded_at' => now()->toIso8601String(),
        ]);

        try {
            $telemetry = new OpsFleetTelemetry([
                'manifest_id' => $leg->manifest_id,
                'device_id' => 'GPS-'.strtoupper(substr($leg->id, 0, 8)),
                'latitude' => $sLat,
                'longitude' => $sLng,
                'speed_knots' => $speed,
                'heading_degrees' => 0.0,
                'recorded_at' => now(),
            ]);
            broadcast(new FleetLocationUpdated($telemetry, [
                'cargo_booking_id' => $leg->cargo_booking_id,
                'leg_id' => $leg->id,
                'leg_type' => $leg->leg_type,
                'transport_mode' => $mode,
                'carrier_name' => $carrierName,
                'corridor' => $corridor,
                'status' => OpsShipmentLeg::STATUS_IN_TRANSIT,
                'geometry' => $geometry,
                'started_at' => $startedAtIso,
                'duration_ms' => $durationMs,
                'fraction' => 0.0,
                'heading_degrees' => 0.0,
                'speed_knots' => $speed,
                'step' => 0,
                'total_steps' => $totalSteps,
            ]));
        } catch (\Throwable $e) {
            Log::debug('Initial telemetry socket broadcast skipped', ['error' => $e->getMessage()]);
        }
    }

    public function recordTrackingEvent(
        OpsCargoBooking $booking,
        string $eventName,
        string $status,
        float $lat,
        float $lng,
        ?string $operatorId,
        ?CarbonInterface $timestamp = null
    ): void {
        OpsTrackingEvent::create([
            'cargo_booking_id' => $booking->id,
            'event_name' => $eventName,
            'current_status' => $status,
            'latitude' => $lat,
            'longitude' => $lng,
            'operator_id' => $operatorId,
            'event_timestamp' => $timestamp ?? now(),
        ]);
    }

    /**
     * @return array{lat: float, lng: float}
     */
    public function resolveDestinationCoordinates(OpsShipmentLeg $leg, OpsCargoBooking $booking): array
    {
        $isLastMileWithPin = $leg->leg_type === OpsShipmentLeg::TYPE_LAST_MILE && $booking->destination_lat && $booking->destination_lng;

        return [
            'lat' => $isLastMileWithPin
                ? (float) $booking->destination_lat
                : (float) ($leg->toHub?->latitude ?? $booking->destination_lat ?? -6.1050),
            'lng' => $isLastMileWithPin
                ? (float) $booking->destination_lng
                : (float) ($leg->toHub?->longitude ?? $booking->destination_lng ?? 106.8847),
        ];
    }
}
