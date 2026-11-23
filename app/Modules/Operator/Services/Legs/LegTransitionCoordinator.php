<?php

namespace App\Modules\Operator\Services\Legs;

use App\Jobs\DispatchLegTelemetryJob;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Services\EscrowSettlementService;
use Carbon\CarbonInterface;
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

        $leg->update([
            'status' => OpsShipmentLeg::STATUS_IN_TRANSIT,
            'departed_at' => $leg->departed_at ?? $now,
            'telemetry_started_at' => $now,
            'telemetry_duration_ms' => $durationMs,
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
