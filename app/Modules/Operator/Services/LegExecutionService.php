<?php

namespace App\Modules\Operator\Services;

use App\Modules\Operator\Services\Legs\LegAuthorizationGuard;
use App\Modules\Operator\Services\Legs\LegTransitionCoordinator;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Services\DeliveryPreferenceService;
use App\Modules\Shared\Services\EscrowSettlementService;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use App\Notifications\ShipmentStatusNotification;
use Illuminate\Support\Facades\DB;

class LegExecutionService
{
    public function __construct(
        private readonly EscrowSettlementService $escrowService,
        private readonly OperatorAssignmentService $assignmentService,
        private readonly LegAuthorizationGuard $guard,
        private readonly LegTransitionCoordinator $coordinator
    ) {}

    public function dispatchLeg(OpsShipmentLeg $leg, OpsOperatorProfile $actor): OpsShipmentLeg
    {
        $leg->loadMissing(['cargoBooking.invoices', 'cargoBooking.escrowLedger', 'cargoBooking.shipmentLegs', 'fromHub', 'toHub', 'manifest']);
        $booking = $leg->cargoBooking;
        if (! $booking) {
            abort(404, 'Booking not found for leg.');
        }

        $this->guard->assertDispatchPreconditions($leg, $booking, $actor);

        DB::transaction(function () use ($leg, $booking, $actor): void {
            $this->coordinator->startLegInternal($leg, $booking, $actor, 'dispatched');
        });

        $mode = strtoupper((string) ($leg->transport_mode ?: OpsShipmentLeg::MODE_SEA));
        $steps = (int) config("telemetry.mode_steps.{$mode}", 10);
        $delayMs = (int) config("telemetry.mode_step_delay_ms.{$mode}", 1000);
        $freshLeg = $leg->fresh(['cargoBooking', 'fromHub', 'toHub', 'manifest']);
        $this->coordinator->broadcastInitialTelemetry($freshLeg ?? $leg, $booking, $steps);
        $this->coordinator->queueStep($leg->id, 1, $steps, true, $delayMs);
        WaNotificationService::notifyBookingStatusUpdated($booking, "Leg #{$leg->sequence_order} ({$leg->leg_type}) Dispatched");
        $this->notifyShipper($booking, (string) $booking->cargo_status, 'Shipment Leg Dispatched', "Leg #{$leg->sequence_order} ({$leg->leg_type}) departed {$leg->from_hub_id}.");

        return $leg->fresh();
    }

    public function autoStartBooking(OpsCargoBooking $booking): ?OpsShipmentLeg
    {
        $booking->loadMissing(['shipmentLegs.fromHub', 'shipmentLegs.toHub', 'invoices', 'escrowLedger']);
        if ($booking->shipmentLegs->isEmpty() || $this->guard->isExecutionBlocked($booking)) {
            return null;
        }
        if (! $booking->invoices->contains('payment_status', AdmInvoice::STATUS_PAID_SETTLED) || $booking->shipmentLegs->contains('status', OpsShipmentLeg::STATUS_IN_TRANSIT)) {
            return null;
        }

        return $this->dispatchFirstUnfinishedLeg($booking, 'auto-dispatched');
    }

    public function resumeHaltedBooking(OpsCargoBooking $booking): ?OpsShipmentLeg
    {
        $booking->loadMissing(['shipmentLegs.fromHub', 'shipmentLegs.toHub', 'invoices', 'escrowLedger']);
        if ($booking->shipmentLegs->isEmpty() || $this->guard->isExecutionBlocked($booking, false)) {
            return null;
        }
        if (! $booking->invoices->contains('payment_status', AdmInvoice::STATUS_PAID_SETTLED)) {
            return null;
        }

        $activeLeg = $booking->shipmentLegs->firstWhere('status', OpsShipmentLeg::STATUS_IN_TRANSIT);
        if ($activeLeg) {
            $nextBookingStatus = $this->coordinator->resolveBookingStatusForLeg($activeLeg);
            $booking->update(['cargo_status' => $nextBookingStatus]);

            $this->coordinator->recordTrackingEvent(
                $booking,
                "Hold Released by Admin — Transit Resumed for Leg #{$activeLeg->sequence_order} ({$activeLeg->leg_type})",
                $nextBookingStatus,
                (float) ($activeLeg->fromHub?->latitude ?? $booking->origin_lat ?? -6.1050),
                (float) ($activeLeg->fromHub?->longitude ?? $booking->origin_lng ?? 106.8847),
                $activeLeg->assigned_operator_id
            );

            $mode = strtoupper((string) ($activeLeg->transport_mode ?: OpsShipmentLeg::MODE_SEA));
            $steps = (int) config("telemetry.mode_steps.{$mode}", 10);
            $delayMs = (int) config("telemetry.mode_step_delay_ms.{$mode}", 1000);
            $this->coordinator->broadcastInitialTelemetry($activeLeg, $booking, $steps);
            $this->coordinator->queueStep($activeLeg->id, 1, $steps, true, $delayMs);
            WaNotificationService::notifyBookingStatusUpdated($booking, "Hold Released — Leg #{$activeLeg->sequence_order} Transit Resumed");

            return $activeLeg->fresh();
        }

        return $this->dispatchFirstUnfinishedLeg($booking, 'transit-resumed');
    }

    public function completeLegAndAdvanceChain(OpsShipmentLeg $leg): ?OpsShipmentLeg
    {
        return DB::transaction(function () use ($leg): ?OpsShipmentLeg {
            $lockedLeg = OpsShipmentLeg::with(['cargoBooking.shipper', 'cargoBooking.escrowLedger', 'cargoBooking.shipmentLegs.fromHub', 'cargoBooking.shipmentLegs.toHub', 'fromHub', 'toHub', 'manifest'])
                ->lockForUpdate()
                ->find($leg->id);

            if (! $lockedLeg || in_array($lockedLeg->status, [OpsShipmentLeg::STATUS_COMPLETED, OpsShipmentLeg::STATUS_FAILED, OpsShipmentLeg::STATUS_CANCELLED], true)) {
                return $lockedLeg;
            }

            $booking = $lockedLeg->cargoBooking;
            if ($booking && $this->guard->isExecutionBlocked($booking)) {
                return $lockedLeg;
            }

            $now = now();
            $targetOperator = $this->assignmentService->resolveAssigneeForHub($lockedLeg->to_hub_id ?? $lockedLeg->from_hub_id ?? '');
            $lockedLeg->update([
                'status' => OpsShipmentLeg::STATUS_ARRIVED_HUB,
                'arrived_at' => $lockedLeg->arrived_at ?? $now,
                'arrived_at_hub_at' => $lockedLeg->arrived_at_hub_at ?? $lockedLeg->arrived_at ?? $now,
                'assigned_operator_id' => $lockedLeg->assigned_operator_id ?: $targetOperator?->id,
            ]);

            if ($lockedLeg->manifest && $lockedLeg->manifest->status !== OpsManifest::STATUS_ARRIVED) {
                $lockedLeg->manifest->update(['status' => OpsManifest::STATUS_ARRIVED]);
            }
            if (! $booking) {
                return $lockedLeg->fresh();
            }

            $targetName = $lockedLeg->toHub?->name ?? ($lockedLeg->to_hub_id ?? 'Destination');
            $coords = $this->coordinator->resolveDestinationCoordinates($lockedLeg, $booking);

            $this->coordinator->recordTrackingEvent(
                $booking,
                "Leg #{$lockedLeg->sequence_order} ({$lockedLeg->leg_type}) arrived at {$targetName} — Awaiting manual hub handover",
                OpsShipmentLeg::STATUS_ARRIVED_HUB,
                $coords['lat'],
                $coords['lng'],
                $targetOperator?->id ?? $lockedLeg->assigned_operator_id,
                $now
            );
            $this->escrowService->syncFromLegProgress($booking, $lockedLeg->fresh());
            app(DeliveryPreferenceService::class)->reachedDestination($lockedLeg);
            WaNotificationService::notifyLegCompletedReport($booking, $lockedLeg, $targetOperator);

            return $lockedLeg->fresh();
        });
    }

    public function confirmHandover(OpsShipmentLeg $leg, OpsOperatorProfile $actor): OpsShipmentLeg
    {
        $leg->loadMissing(['cargoBooking.shipper', 'cargoBooking.escrowLedger', 'cargoBooking.shipmentLegs', 'fromHub', 'toHub']);
        $booking = $leg->cargoBooking;
        if (! $booking) {
            abort(404, 'Booking not found for leg.');
        }

        $this->guard->assertHandoverPreconditions($leg, $booking, $actor);

        DB::transaction(function () use ($leg, $booking, $actor): void {
            $now = now();
            $this->coordinator->markLegCompleted($leg, $now);

            $nextLeg = $booking->shipmentLegs->first(fn (OpsShipmentLeg $item): bool => $item->sequence_order === ($leg->sequence_order + 1));
            if ($nextLeg && $nextLeg->from_hub_id) {
                $nextAssignee = $this->assignmentService->resolveAssigneeForHub($nextLeg->from_hub_id);
                $nextLeg->update(['assigned_operator_id' => $nextAssignee?->id ?? $nextLeg->assigned_operator_id, 'status' => OpsShipmentLeg::STATUS_ASSIGNED]);
            }

            $nextBookingStatus = match ($leg->leg_type) {
                OpsShipmentLeg::TYPE_FIRST_MILE => OpsCargoBooking::STATUS_GATE_IN,
                OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL => 'CUSTOMS_CLEARED',
                OpsShipmentLeg::TYPE_LAST_MILE => OpsCargoBooking::STATUS_DELIVERED,
                default => OpsCargoBooking::STATUS_IN_TRANSIT,
            };
            $booking->update(['cargo_status' => $nextBookingStatus]);

            $hubName = $leg->toHub?->name ?? $leg->to_hub_id ?? 'Hub';
            $eventLabel = $leg->leg_type === OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL
                ? "Import Customs Cleared & Handed Over at {$hubName}"
                : "Leg #{$leg->sequence_order} ({$leg->leg_type}) Handed Over at {$hubName}";

            $this->coordinator->recordTrackingEvent($booking, $eventLabel, $nextBookingStatus, (float) ($leg->toHub?->latitude ?? $booking->destination_lat ?? -6.1050), (float) ($leg->toHub?->longitude ?? $booking->destination_lng ?? 106.8847), $actor->id, $now);
            $this->escrowService->syncFromLegProgress($booking, $leg);

            if (! $nextLeg && $nextBookingStatus === OpsCargoBooking::STATUS_DELIVERED) {
                $this->escrowService->checkAndReleaseMilestone($booking, OpsCargoBooking::STATUS_DELIVERED);
                WaNotificationService::notifyDelivered($booking, $booking->shipper?->name ?? 'Recipient', $booking->shipper?->phone);
            }
        });

        WaNotificationService::notifyBookingStatusUpdated($booking, 'Handover Confirmed at '.($leg->toHub?->id ?? 'Station'));
        $this->notifyShipper($booking, (string) $booking->cargo_status, 'Hub Handover Confirmed', "Leg #{$leg->sequence_order} handed over at ".($leg->toHub?->id ?? 'Station').'.');

        return $leg->fresh();
    }

    public function canDispatchLeg(OpsShipmentLeg $leg, OpsOperatorProfile $actor): bool
    {
        return $this->guard->canDispatchLeg($leg, $actor);
    }

    public function canHandoverLeg(OpsShipmentLeg $leg, OpsOperatorProfile $actor): bool
    {
        return $this->guard->canHandoverLeg($leg, $actor);
    }

    private function notifyShipper(OpsCargoBooking $booking, string $status, string $title, string $message): void
    {
        try {
            $booking->loadMissing('shipper');
            if ($booking->shipper) {
                $booking->shipper->notify(new ShipmentStatusNotification(
                    $booking->tracking_number,
                    $status,
                    $title,
                    $message,
                    route('customer.bookings.show', $booking->id, false)
                ));
            }
        } catch (\Throwable) {
        }
    }

    private function dispatchFirstUnfinishedLeg(OpsCargoBooking $booking, string $verb): ?OpsShipmentLeg
    {
        $firstUnfinished = $booking->shipmentLegs->sortBy('sequence_order')->first(fn (OpsShipmentLeg $leg): bool => $leg->status !== OpsShipmentLeg::STATUS_COMPLETED);
        if (! $firstUnfinished || ! in_array($firstUnfinished->status, [OpsShipmentLeg::STATUS_PENDING, OpsShipmentLeg::STATUS_ASSIGNED], true)) {
            return null;
        }

        $actor = $this->assignmentService->resolveAssigneeForHub($firstUnfinished->from_hub_id ?? $firstUnfinished->to_hub_id ?? '');
        DB::transaction(function () use ($firstUnfinished, $booking, $actor, $verb): void {
            $this->coordinator->startLegInternal($firstUnfinished, $booking, $actor, $verb);
        });

        $mode = strtoupper((string) ($firstUnfinished->transport_mode ?: OpsShipmentLeg::MODE_SEA));
        $steps = (int) config("telemetry.mode_steps.{$mode}", 10);
        $delayMs = (int) config("telemetry.mode_step_delay_ms.{$mode}", 1000);
        $freshLeg = $firstUnfinished->fresh(['cargoBooking', 'fromHub', 'toHub', 'manifest']);
        $this->coordinator->broadcastInitialTelemetry($freshLeg ?? $firstUnfinished, $booking, $steps);
        $this->coordinator->queueStep($firstUnfinished->id, 1, $steps, true, $delayMs);

        return $firstUnfinished->fresh();
    }
}
