<?php

namespace App\Modules\Operator\Services;

use App\Jobs\DispatchLegTelemetryJob;
use App\Modules\Operator\Services\Legs\LegAuthorizationGuard;
use App\Modules\Operator\Services\Legs\LegTransitionCoordinator;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Services\EscrowSettlementService;
use App\Modules\Shared\WhatsApp\WaNotificationService;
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

        DispatchLegTelemetryJob::dispatch($leg->id, 1, $leg->isLocalDeliveryStep() ? 5 : 10);
        WaNotificationService::notifyBookingStatusUpdated($booking, "Leg #{$leg->sequence_order} ({$leg->leg_type}) Dispatched");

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

            $this->coordinator->queueStep($activeLeg->id, 1, $activeLeg->isLocalDeliveryStep() ? 5 : 10, false);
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
            $this->coordinator->markLegCompleted($lockedLeg, $now, $targetOperator?->id);

            if ($lockedLeg->manifest && $lockedLeg->manifest->status !== OpsManifest::STATUS_ARRIVED) {
                $lockedLeg->manifest->update(['status' => OpsManifest::STATUS_ARRIVED]);
            }
            if (! $booking) {
                return $lockedLeg->fresh();
            }

            $targetName = $lockedLeg->toHub?->name ?? ($lockedLeg->to_hub_id ?? 'Destination');
            $coords = $this->coordinator->resolveDestinationCoordinates($lockedLeg, $booking);

            $this->coordinator->recordTrackingEvent($booking, "Leg #{$lockedLeg->sequence_order} ({$lockedLeg->leg_type}) completed at {$targetName} — Auto-reported to Operator", OpsShipmentLeg::STATUS_ARRIVED_HUB, $coords['lat'], $coords['lng'], $targetOperator?->id ?? $lockedLeg->assigned_operator_id, $now);
            $this->escrowService->syncFromLegProgress($booking, $lockedLeg->fresh());
            WaNotificationService::notifyLegCompletedReport($booking, $lockedLeg, $targetOperator);

            $booking->load('shipmentLegs.fromHub', 'shipmentLegs.toHub');
            $nextSequentialLeg = $booking->shipmentLegs->sortBy('sequence_order')->first(fn (OpsShipmentLeg $item): bool => $item->sequence_order > $lockedLeg->sequence_order);

            if ($nextSequentialLeg) {
                if (in_array($nextSequentialLeg->status, [OpsShipmentLeg::STATUS_PENDING, OpsShipmentLeg::STATUS_ASSIGNED], true)) {
                    $nextActor = $this->assignmentService->resolveAssigneeForHub($nextSequentialLeg->from_hub_id ?? $nextSequentialLeg->to_hub_id ?? '');
                    $this->coordinator->startLegInternal($nextSequentialLeg, $booking, $nextActor, 'auto-dispatched');
                    $nextSteps = $nextSequentialLeg->isLocalDeliveryStep() ? 5 : 10;
                    DB::afterCommit(function () use ($nextSequentialLeg, $nextSteps): void {
                        $this->coordinator->queueStep($nextSequentialLeg->id, 1, $nextSteps, true);
                    });
                }

                return $lockedLeg->fresh();
            }

            if ($booking->shipmentLegs->contains(fn (OpsShipmentLeg $item): bool => $item->status !== OpsShipmentLeg::STATUS_COMPLETED)) {
                return $lockedLeg->fresh();
            }

            $booking->update(['cargo_status' => OpsCargoBooking::STATUS_DELIVERED]);
            $this->coordinator->recordTrackingEvent($booking, "Consignment delivered cleanly at {$targetName} (Auto-Completed)", OpsCargoBooking::STATUS_DELIVERED, $coords['lat'], $coords['lng'], $targetOperator?->id ?? $lockedLeg->assigned_operator_id, $now);
            $this->escrowService->checkAndReleaseMilestone($booking, OpsCargoBooking::STATUS_DELIVERED);
            WaNotificationService::notifyDelivered($booking, $booking->shipper?->name ?? 'Recipient', $booking->shipper?->phone);

            return $lockedLeg->fresh();
        });
    }

    public function confirmHandover(OpsShipmentLeg $leg, OpsOperatorProfile $actor): OpsShipmentLeg
    {
        $leg->loadMissing(['cargoBooking.escrowLedger', 'cargoBooking.shipmentLegs', 'fromHub', 'toHub']);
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
        });

        WaNotificationService::notifyBookingStatusUpdated($booking, 'Handover Confirmed at '.($leg->toHub?->id ?? 'Station'));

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

        $this->coordinator->queueStep($firstUnfinished->id, 1, $firstUnfinished->isLocalDeliveryStep() ? 5 : 10, false);

        return $firstUnfinished->fresh();
    }
}
