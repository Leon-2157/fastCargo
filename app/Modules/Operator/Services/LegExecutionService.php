<?php

namespace App\Modules\Operator\Services;

use App\Events\FleetLocationUpdated;
use App\Jobs\DispatchLegTelemetryJob;
use App\Modules\Customer\Services\CustomerDashboardActivity;
use App\Modules\Operator\Services\Legs\LegAuthorizationGuard;
use App\Modules\Operator\Services\Legs\LegTransitionCoordinator;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsFleetTelemetry;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\CustomsDocumentPrerequisite;
use App\Modules\Shared\Services\DeliveryPreferenceService;
use App\Modules\Shared\Services\EscrowSettlementService;
use App\Modules\Shared\Services\TelemetrySimulation;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use App\Notifications\ShipmentStatusNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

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
        [$leg, $booking] = DB::transaction(function () use ($leg, $actor): array {
            [$leg, $booking] = $this->lockLegAndBooking($leg);
            $this->guard->assertDispatchPreconditions($leg, $booking, $actor);
            $this->coordinator->startLegInternal($leg, $booking, $actor, 'dispatched');

            return [$leg, $booking];
        }, 3);

        $freshLeg = $leg->fresh(['cargoBooking', 'fromHub', 'toHub', 'manifest']);
        $this->coordinator->broadcastInitialTelemetry($freshLeg ?? $leg, $booking);
        DispatchLegTelemetryJob::queueCompletion($freshLeg ?? $leg);
        WaNotificationService::notifyBookingStatusUpdated($booking, "Leg #{$leg->sequence_order} ({$leg->leg_type}) Dispatched");
        $departTarget = $leg->leg_type === OpsShipmentLeg::TYPE_FIRST_MILE ? 'Origin Pickup' : ($leg->from_hub_id ?? 'Origin');
        $this->notifyShipper($booking, (string) $booking->cargo_status, 'Shipment Leg Dispatched', "Leg #{$leg->sequence_order} ({$leg->leg_type}) departed {$departTarget}.");

        return $leg->fresh();
    }

    public function autoStartBooking(OpsCargoBooking $booking): ?OpsShipmentLeg
    {
        $booking->loadMissing(['shipmentLegs.fromHub', 'shipmentLegs.toHub', 'invoices', 'escrowLedger']);
        if ($booking->shipmentLegs->isEmpty()
            || $this->guard->isExecutionBlocked($booking)
            || $booking->cargo_status === 'CUSTOMS_HOLD'
            || $booking->shipmentLegs->contains('customs_status', 'CUSTOMS_HOLD')) {
            return null;
        }
        if (! $booking->invoices->contains('payment_status', AdmInvoice::STATUS_PAID_SETTLED) || $booking->shipmentLegs->contains('status', OpsShipmentLeg::STATUS_IN_TRANSIT)) {
            return null;
        }

        return $this->dispatchFirstUnfinishedLeg($booking, 'auto-dispatched');
    }

    public function notifyBookingReadyForDispatch(OpsCargoBooking $booking): ?OpsShipmentLeg
    {
        $booking->loadMissing(['shipmentLegs.fromHub', 'shipmentLegs.toHub', 'originHub', 'invoices', 'escrowLedger']);
        if ($booking->shipmentLegs->isEmpty()
            || $this->guard->isExecutionBlocked($booking)
            || $booking->cargo_status === 'CUSTOMS_HOLD'
            || $booking->shipmentLegs->contains('customs_status', 'CUSTOMS_HOLD')
            || ! $booking->invoices->contains('payment_status', AdmInvoice::STATUS_PAID_SETTLED)
            || ! app(CustomsDocumentPrerequisite::class)->status($booking)['ready']) {
            return null;
        }

        $firstLeg = $booking->shipmentLegs->sortBy('sequence_order')->first();
        if (! $firstLeg) {
            return null;
        }

        $hubId = $firstLeg->from_hub_id ?? $firstLeg->to_hub_id ?? $booking->origin_hub_id;
        if ($firstLeg->status === OpsShipmentLeg::STATUS_PENDING || ! $firstLeg->assigned_operator_id) {
            $assignee = $hubId ? $this->assignmentService->resolveAssigneeForHub($hubId) : null;
            $firstLeg->update([
                'status' => $firstLeg->status === OpsShipmentLeg::STATUS_PENDING ? OpsShipmentLeg::STATUS_ASSIGNED : $firstLeg->status,
                'assigned_operator_id' => $firstLeg->assigned_operator_id ?: $assignee?->id,
            ]);
        }

        $this->notifyOperatorsForHub(
            $booking,
            $hubId,
            'READY_FOR_DISPATCH',
            'New Paid Order Awaiting Pickup',
            "Order {$booking->tracking_number} settled. Confirm packing and cargo handover before dispatching Leg #{$firstLeg->sequence_order} ({$firstLeg->leg_type} / {$firstLeg->transport_mode})."
        );

        return $firstLeg->fresh();
    }

    public function resumeHaltedBooking(OpsCargoBooking $booking, User $admin): ?OpsShipmentLeg
    {
        $booking->loadMissing(['shipmentLegs.fromHub', 'shipmentLegs.toHub', 'invoices', 'escrowLedger']);
        if ($booking->shipmentLegs->isEmpty()
            || $this->guard->isExecutionBlocked($booking, false)
            || $booking->cargo_status === 'CUSTOMS_HOLD'
            || $booking->shipmentLegs->contains('customs_status', 'CUSTOMS_HOLD')) {
            return null;
        }
        if (! $booking->invoices->contains('payment_status', AdmInvoice::STATUS_PAID_SETTLED)) {
            return null;
        }

        $activeLeg = $booking->shipmentLegs->firstWhere('status', OpsShipmentLeg::STATUS_IN_TRANSIT);
        if ($activeLeg) {
            $nextBookingStatus = $this->coordinator->resolveBookingStatusForLeg($activeLeg);
            $booking->update(['cargo_status' => $nextBookingStatus]);

            $booking->trackingEvents()->create([
                'event_type' => 'transit_resumed',
                'event_name' => "Hold Released by Admin - Transit Resumed for Leg #{$activeLeg->sequence_order} ({$activeLeg->leg_type})",
                'current_status' => $nextBookingStatus,
                'source' => 'administrative',
                'actor_role' => 'admin',
                'actor_user_id' => $admin->id,
                'event_timestamp' => now(),
            ]);

            DB::afterCommit(function () use ($activeLeg, $booking): void {
                DispatchLegTelemetryJob::queueCompletion($activeLeg);
                WaNotificationService::notifyBookingStatusUpdated($booking, "Hold Released - Leg #{$activeLeg->sequence_order} Transit Resumed");
            });

            return $activeLeg->fresh();
        }

        return null;
    }

    public function completeLegAndAdvanceChain(OpsShipmentLeg $leg, ?OpsOperatorProfile $actor = null): ?OpsShipmentLeg
    {
        if ($actor === null && ! TelemetrySimulation::allowsArrival()) {
            return null;
        }

        $completed = DB::transaction(function () use ($leg, $actor): ?OpsShipmentLeg {
            $booking = OpsCargoBooking::with(['shipper', 'escrowLedger', 'shipmentLegs.fromHub', 'shipmentLegs.toHub'])
                ->lockForUpdate()->find($leg->cargo_booking_id);
            $lockedLeg = OpsShipmentLeg::with(['cargoBooking.shipper', 'cargoBooking.escrowLedger', 'cargoBooking.shipmentLegs.fromHub', 'cargoBooking.shipmentLegs.toHub', 'fromHub', 'toHub', 'manifest'])
                ->lockForUpdate()
                ->find($leg->id);

            if (! $booking || ! $lockedLeg || $lockedLeg->status !== OpsShipmentLeg::STATUS_IN_TRANSIT) {
                return null;
            }

            if ($actor !== null) {
                $this->guard->authorizeDestinationActor($lockedLeg, $actor);
            }
            if ($lockedLeg->manifest_id !== null
                && ($actor === null || $lockedLeg->manifest?->status !== OpsManifest::STATUS_ARRIVED)) {
                return null;
            }

            if (! $booking->hasPickupOrLegacyProgress()
                || $this->guard->isExecutionBlocked($booking)
                || $this->guard->isCustomsHeld($lockedLeg, $booking)
                || $booking->shipmentLegs->where('sequence_order', '<', $lockedLeg->sequence_order)
                    ->contains(fn (OpsShipmentLeg $prior): bool => ! in_array($prior->status, [
                        OpsShipmentLeg::STATUS_HANDED_OVER, OpsShipmentLeg::STATUS_COMPLETED,
                    ], true))) {
                return null;
            }

            $now = now();
            $targetOperator = $this->assignmentService->resolveAssigneeForHub($lockedLeg->to_hub_id ?? $lockedLeg->from_hub_id ?? '');
            $lockedLeg->update([
                'status' => OpsShipmentLeg::STATUS_ARRIVED_HUB,
                'arrived_at' => $lockedLeg->arrived_at ?? $now,
                'arrived_at_hub_at' => $lockedLeg->arrived_at_hub_at ?? $lockedLeg->arrived_at ?? $now,
                'assigned_operator_id' => $lockedLeg->assigned_operator_id ?: $targetOperator?->id,
            ]);

            $targetName = $lockedLeg->leg_type === OpsShipmentLeg::TYPE_LAST_MILE
                ? 'Destination Address'
                : ($lockedLeg->toHub?->name ?? ($lockedLeg->to_hub_id ?? 'Destination'));
            $eventSuffix = $lockedLeg->leg_type === OpsShipmentLeg::TYPE_LAST_MILE
                ? 'Awaiting ePOD signature to complete delivery'
                : 'Awaiting hub handover and next dispatch';

            $simulated = $actor === null;
            $booking->trackingEvents()->create([
                'event_type' => 'leg_arrived',
                'event_name' => "Leg #{$lockedLeg->sequence_order} ({$lockedLeg->leg_type}) arrived at {$targetName}: {$eventSuffix}",
                'current_status' => OpsShipmentLeg::STATUS_ARRIVED_HUB,
                'source' => $simulated ? 'simulation' : 'operator',
                'actor_role' => $simulated ? 'system' : 'operator',
                'actor_user_id' => $actor?->user_id,
                'operator_id' => $actor?->id,
                'event_timestamp' => $now,
                ...($simulated ? [
                    'location_source' => 'simulation',
                    'location_name' => $targetName,
                ] : OpsTrackingEvent::hubLocation(
                    $lockedLeg->leg_type === OpsShipmentLeg::TYPE_LAST_MILE ? null : $lockedLeg->toHub
                )),
            ]);
            $this->escrowService->syncFromLegProgress($booking, $lockedLeg->fresh());
            app(DeliveryPreferenceService::class)->reachedDestination($lockedLeg);
            DB::afterCommit(fn () => WaNotificationService::notifyLegCompletedReport($booking, $lockedLeg, $targetOperator));

            return $lockedLeg->fresh(['cargoBooking.shipper', 'cargoBooking.shipmentLegs', 'fromHub', 'toHub']);
        }, 3);

        if (! $completed) {
            return null;
        }

        DB::afterCommit(function () use ($completed, $actor): void {
            $booking = $completed->cargoBooking;
            $destHubId = $completed->to_hub_id ?? $completed->from_hub_id;
            $isLastMile = $completed->leg_type === OpsShipmentLeg::TYPE_LAST_MILE;
            $targetName = $isLastMile ? 'Destination Address' : ($completed->toHub?->name ?? ($destHubId ?? 'Hub'));

            $this->broadcastBookingSync($booking, $completed, OpsShipmentLeg::STATUS_ARRIVED_HUB, $actor ? 'hub' : 'simulation');

            $this->notifyOperatorsForHub(
                $booking,
                $destHubId,
                $isLastMile ? 'ARRIVED_DESTINATION' : OpsShipmentLeg::STATUS_ARRIVED_HUB,
                $isLastMile ? 'Final Mile Arrived: Sign ePOD Required' : "Cargo Arrived at {$targetName}",
                $isLastMile
                    ? "Leg #{$completed->sequence_order} (LAST_MILE) for {$booking->tracking_number} arrived. Open ePOD Terminal to complete delivery."
                    : "Leg #{$completed->sequence_order} ({$completed->leg_type}) for {$booking->tracking_number} arrived at {$targetName}. Ready to confirm & dispatch next leg.",
                $isLastMile ? route('operator.epod.form', $booking->id, false) : null
            );

            $this->notifyShipper(
                $booking,
                OpsShipmentLeg::STATUS_ARRIVED_HUB,
                $isLastMile ? 'Courier Arrived at Destination' : "Arrived at {$targetName}",
                $isLastMile
                    ? "Shipment {$booking->tracking_number} arrived at the delivery address and is awaiting ePOD confirmation."
                    : "Leg #{$completed->sequence_order} ({$completed->leg_type}) arrived at {$targetName}."
            );
        });

        return $completed;
    }

    public function confirmHandover(OpsShipmentLeg $leg, OpsOperatorProfile $actor, bool $suppressNextOperatorNotify = false): OpsShipmentLeg
    {
        [$leg, $booking, $nextLeg] = DB::transaction(function () use ($leg, $actor): array {
            [$leg, $booking] = $this->lockLegAndBooking($leg);
            $this->guard->assertHandoverPreconditions($leg, $booking, $actor);
            $confirmedArrival = $leg->status === OpsShipmentLeg::STATUS_IN_TRANSIT;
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

            $booking->trackingEvents()->create([
                'event_type' => 'leg_handed_over',
                'event_name' => $eventLabel,
                'current_status' => $nextBookingStatus,
                'source' => 'operator',
                'actor_role' => 'operator',
                'actor_user_id' => $actor->user_id,
                'operator_id' => $actor->id,
                'event_timestamp' => $now,
                ...OpsTrackingEvent::hubLocation($leg->toHub),
            ]);
            $this->escrowService->syncFromLegProgress($booking, $leg);

            if ($confirmedArrival) {
                app(DeliveryPreferenceService::class)->reachedDestination($leg);
                $targetOperator = $this->assignmentService->resolveAssigneeForHub($leg->to_hub_id ?? '');
                DB::afterCommit(fn () => WaNotificationService::notifyLegCompletedReport($booking, $leg, $targetOperator));
            }

            return [$leg, $booking, $nextLeg];
        }, 3);

        $freshLeg = $leg->fresh(['fromHub', 'toHub']);
        DB::afterCommit(function () use ($booking, $leg, $freshLeg, $nextLeg, $suppressNextOperatorNotify): void {
            $freshBooking = $booking->fresh(['shipmentLegs', 'shipper']);
            if ($freshBooking && $freshLeg) {
                $this->broadcastBookingSync($freshBooking, $freshLeg, OpsShipmentLeg::STATUS_COMPLETED, 'hub');
            }

            WaNotificationService::notifyBookingStatusUpdated($booking, 'Handover Confirmed at '.($leg->toHub?->id ?? 'Station'));
            $this->notifyShipper($booking, (string) $booking->cargo_status, 'Hub Handover Confirmed', "Leg #{$leg->sequence_order} handed over at ".($leg->toHub?->id ?? 'Station').'.');

            if (! $suppressNextOperatorNotify && $nextLeg && $freshBooking) {
                $nextHubId = $nextLeg->from_hub_id ?? $nextLeg->to_hub_id;
                $this->notifyOperatorsForHub(
                    $freshBooking,
                    $nextHubId,
                    'READY_FOR_DISPATCH',
                    "Leg #{$nextLeg->sequence_order} Ready for Dispatch",
                    "Handover complete for {$freshBooking->tracking_number}. Click Dispatch to start Leg #{$nextLeg->sequence_order} ({$nextLeg->leg_type} / {$nextLeg->transport_mode})."
                );
            }
        });

        return $freshLeg ?? $leg->fresh();
    }

    public function confirmHandoverAndDispatchNext(OpsShipmentLeg $leg, OpsOperatorProfile $actor): ?OpsShipmentLeg
    {
        $this->confirmHandover($leg, $actor, true);

        $booking = OpsCargoBooking::with(['shipmentLegs.fromHub', 'shipmentLegs.toHub'])
            ->find($leg->cargo_booking_id);
        if (! $booking) {
            return null;
        }

        $nextLeg = $booking->shipmentLegs->first(
            fn (OpsShipmentLeg $item): bool => $item->sequence_order === ($leg->sequence_order + 1)
        );

        if ($nextLeg && $this->canDispatchLeg($nextLeg, $actor)) {
            return $this->dispatchLeg($nextLeg, $actor);
        }

        if ($nextLeg) {
            $nextHubId = $nextLeg->from_hub_id ?? $nextLeg->to_hub_id;
            $this->notifyOperatorsForHub(
                $booking,
                $nextHubId,
                'READY_FOR_DISPATCH',
                "Leg #{$nextLeg->sequence_order} Ready for Dispatch",
                "Handover complete for {$booking->tracking_number}. Click Dispatch to start Leg #{$nextLeg->sequence_order} ({$nextLeg->leg_type})."
            );
        }

        return null;
    }

    public function canDispatchLeg(OpsShipmentLeg $leg, OpsOperatorProfile $actor): bool
    {
        return $leg->manifest_id === null && $this->guard->canDispatchLeg($leg, $actor);
    }

    public function canHandoverLeg(OpsShipmentLeg $leg, OpsOperatorProfile $actor): bool
    {
        if ($leg->leg_type === OpsShipmentLeg::TYPE_LAST_MILE
            || ($leg->manifest && ($leg->manifest->status !== OpsManifest::STATUS_ARRIVED
                || $leg->manifest->seal_status === 'SEALED_INTACT'))) {
            return false;
        }

        return $this->guard->canHandoverLeg($leg, $actor);
    }

    public function canSignEpodForLeg(OpsShipmentLeg $leg, OpsOperatorProfile $actor): bool
    {
        if ($leg->leg_type !== OpsShipmentLeg::TYPE_LAST_MILE) {
            return false;
        }

        return $this->guard->canHandoverLeg($leg, $actor);
    }

    public function notifyOperatorsForHub(
        OpsCargoBooking $booking,
        ?string $hubId,
        string $status,
        string $title,
        string $message,
        ?string $overrideUrl = null
    ): void {
        if (! $hubId) {
            return;
        }

        try {
            $hub = Port::find($hubId);
            $countryCode = strtoupper((string) ($hub?->country_code ?? ''));
            $countryOperators = $countryCode !== ''
                ? OpsOperatorProfile::query()
                    ->with('user')
                    ->where('country_code', $countryCode)
                    ->where('is_on_duty', true)
                    ->whereHas('user', fn ($q) => $q->where('status', 'ACTIVE'))
                    ->get()
                : collect();

            $notifiedUserIds = [];
            foreach ($countryOperators as $profile) {
                $user = $profile->user;
                if (! $user || isset($notifiedUserIds[$user->id])) {
                    continue;
                }
                $notifiedUserIds[$user->id] = true;

                $targetUrl = $overrideUrl ?? route('operator.bookings.show', $booking->id, false);

                $activity = app(CustomerDashboardActivity::class);
                $user->notify(new ShipmentStatusNotification(
                    $booking->tracking_number,
                    $status,
                    $activity->localizeNotificationText($title, $user->locale),
                    $activity->localizeNotificationText($message, $user->locale),
                    $targetUrl
                ));
            }
        } catch (\Throwable $e) {
            Log::debug('Operator in-app notification skipped', ['error' => $e->getMessage()]);
        }
    }

    private function broadcastBookingSync(OpsCargoBooking $booking, OpsShipmentLeg $leg, string $legStatus, string $positionSource): void
    {
        try {
            $coords = $positionSource === 'simulation'
                ? $this->coordinator->resolveDestinationCoordinates($leg, $booking)
                : ['lat' => $leg->toHub?->latitude, 'lng' => $leg->toHub?->longitude];
            $telemetry = new OpsFleetTelemetry([
                'manifest_id' => $leg->manifest_id,
                'device_id' => 'GPS-'.strtoupper(substr($leg->id, 0, 8)),
                'latitude' => $coords['lat'],
                'longitude' => $coords['lng'],
                'speed_knots' => 0.0,
                'heading_degrees' => 0.0,
                'recorded_at' => now(),
            ]);

            $booking->loadMissing('shipmentLegs');
            $legsSummary = $booking->shipmentLegs->sortBy('sequence_order')->map(fn (OpsShipmentLeg $item): array => [
                'id' => $item->id,
                'sequence_order' => $item->sequence_order,
                'status' => $item->status,
            ])->values()->all();

            broadcast(new FleetLocationUpdated($telemetry, [
                'cargo_booking_id' => $booking->id,
                'position_source' => $coords['lat'] !== null && $coords['lng'] !== null ? $positionSource : null,
                'tracking_number' => $booking->tracking_number,
                'cargo_status' => $booking->cargo_status,
                'leg_id' => $leg->id,
                'leg_type' => $leg->leg_type,
                'transport_mode' => $leg->transport_mode,
                'status' => $legStatus,
                'fraction' => 1.0,
                'legs' => $legsSummary,
            ]));
        } catch (\Throwable $e) {
            Log::debug('Booking sync broadcast skipped', ['error' => $e->getMessage()]);
        }
    }

    private function notifyShipper(OpsCargoBooking $booking, string $status, string $title, string $message): void
    {
        try {
            $booking->loadMissing('shipper');
            if ($booking->shipper) {
                $activity = app(CustomerDashboardActivity::class);
                $shipperLocale = $booking->shipper->locale;
                $booking->shipper->notify(new ShipmentStatusNotification(
                    $booking->tracking_number,
                    $status,
                    $activity->localizeNotificationText($title, $shipperLocale),
                    $activity->localizeNotificationText($message, $shipperLocale),
                    route('customer.bookings.show', $booking->id, false)
                ));
            }
        } catch (\Throwable) {
        }
    }

    private function lockLegAndBooking(OpsShipmentLeg $leg): array
    {
        $booking = OpsCargoBooking::with(['shipmentLegs', 'escrowLedger'])->lockForUpdate()->findOrFail($leg->cargo_booking_id);
        $leg = $booking->shipmentLegs()->with(['fromHub', 'toHub', 'manifest'])->lockForUpdate()->findOrFail($leg->id);
        $leg->setRelation('cargoBooking', $booking);

        return [$leg, $booking];
    }

    private function dispatchFirstUnfinishedLeg(OpsCargoBooking $booking, string $verb): ?OpsShipmentLeg
    {
        $firstUnfinished = $booking->shipmentLegs->sortBy('sequence_order')->first(fn (OpsShipmentLeg $leg): bool => $leg->status !== OpsShipmentLeg::STATUS_COMPLETED);
        if (! $firstUnfinished
            || ! in_array($firstUnfinished->status, [OpsShipmentLeg::STATUS_PENDING, OpsShipmentLeg::STATUS_ASSIGNED], true)
            || $this->guard->isCustomsHeld($firstUnfinished, $booking)) {
            return null;
        }

        try {
            $firstUnfinished = DB::transaction(function () use ($firstUnfinished, $verb): ?OpsShipmentLeg {
                [$leg, $booking] = $this->lockLegAndBooking($firstUnfinished);
                if (! in_array($leg->status, [OpsShipmentLeg::STATUS_PENDING, OpsShipmentLeg::STATUS_ASSIGNED], true)
                    || $leg->manifest_id !== null
                    || ! $booking->hasPickupOrLegacyProgress()
                    || $this->guard->isExecutionBlocked($booking)
                    || $this->guard->isCustomsHeld($leg, $booking)) {
                    return null;
                }
                app(CustomsDocumentPrerequisite::class)->assertReady($booking);
                $actor = $this->assignmentService->resolveAssigneeForHub($leg->from_hub_id ?? $leg->to_hub_id ?? '');

                return $this->coordinator->startLegInternal($leg, $booking, $actor, $verb);
            }, 3);
        } catch (ValidationException) {
            return null;
        }
        if (! $firstUnfinished) {
            return null;
        }

        $booking = $firstUnfinished->cargoBooking;
        $freshLeg = $firstUnfinished->fresh(['cargoBooking', 'fromHub', 'toHub', 'manifest']);
        $this->coordinator->broadcastInitialTelemetry($freshLeg ?? $firstUnfinished, $booking);
        DispatchLegTelemetryJob::queueCompletion($freshLeg ?? $firstUnfinished);

        return $firstUnfinished->fresh();
    }
}
