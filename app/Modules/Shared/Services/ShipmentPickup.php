<?php

namespace App\Modules\Shared\Services;

use App\Modules\Operator\Services\Legs\LegAuthorizationGuard;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShipmentPickup
{
    public function __construct(private readonly LegAuthorizationGuard $legs) {}

    private const MAX_CYCLE = 4294967295;

    public const CYCLE = ['required', 'integer', 'min:0', 'max:'.self::MAX_CYCLE];

    public const OUTCOME = ['required', 'in:accepted,rejected'];

    public const REASON = ['required_if:outcome,rejected', 'prohibited_if:outcome,accepted', 'nullable', 'string', 'max:500'];

    public function ready(User $customer, string $id, int $previousCycle): OpsCargoBooking
    {
        abort_unless($customer->isRetail(), 403);

        return DB::transaction(function () use ($customer, $id, $previousCycle): OpsCargoBooking {
            $booking = OpsCargoBooking::where('shipper_id', $customer->id)->lockForUpdate()->findOrFail($id);
            if ($booking->pickup_cycle === $previousCycle + 1 && $booking->ready_for_pickup_at
                && ($booking->actual_pickup_at || $booking->pickupState() === 'READY_FOR_PICKUP')) {
                return $booking;
            }

            if ($booking->pickup_cycle !== $previousCycle || $previousCycle >= self::MAX_CYCLE
                || $booking->pickupState() !== 'IN_PREPARATION') {
                throw ValidationException::withMessages(['pickup_cycle' => __('pickup.stale_cycle')]);
            }

            $booking->update([
                'pickup_cycle' => $previousCycle + 1,
                'ready_for_pickup_at' => now(),
                'packing_rejection_reason' => null,
            ]);
            $this->record($booking, $customer, 'pickup_ready', __('pickup.ready', [], 'en'));

            return $booking;
        }, 3);
    }

    public function inspect(User $operator, string $id, int $cycle, string $outcome, ?string $reason): OpsCargoBooking
    {
        abort_unless($operator->isOperator() && $operator->operatorProfile?->country_code, 403);

        return DB::transaction(function () use ($operator, $id, $cycle, $outcome, $reason): OpsCargoBooking {
            $booking = OpsCargoBooking::forOperatorCountry($operator->operatorProfile)
                ->lockForUpdate()->findOrFail($id);
            abort_unless($this->canInspect($booking, $operator), 403);

            $reason = trim((string) $reason);
            if ($outcome === 'rejected' && ($reason === '' || mb_strlen($reason) > 500)) {
                throw ValidationException::withMessages(['reason' => __('pickup.reason_required')]);
            }
            if ($cycle < 1 || $booking->pickup_cycle !== $cycle) {
                throw ValidationException::withMessages(['pickup_cycle' => __('pickup.stale_cycle')]);
            }
            if (($outcome === 'accepted' && $booking->actual_pickup_at)
                || ($outcome === 'rejected' && $booking->packing_rejection_reason === $reason)) {
                return $booking;
            }
            if (! in_array($outcome, ['accepted', 'rejected'], true)
                || $booking->pickupState() !== 'READY_FOR_PICKUP') {
                throw ValidationException::withMessages(['pickup_cycle' => __('pickup.stale_cycle')]);
            }

            $booking->loadMissing(['escrowLedger', 'invoices']);
            if (! $booking->invoices->contains('payment_status', AdmInvoice::STATUS_PAID_SETTLED)
                || $booking->invoices->contains(fn (AdmInvoice $invoice) => $invoice->isRefundedOrPartial())
                || $this->legs->isExecutionBlocked($booking)
                || $booking->shipmentLegs->contains('customs_status', 'CUSTOMS_HOLD')) {
                throw ValidationException::withMessages(['pickup' => __('pickup.processing_blocked')]);
            }

            app(CustomsDocumentPrerequisite::class)->assertReady($booking);

            if ($outcome === 'accepted') {
                $booking->update([
                    'cargo_status' => OpsCargoBooking::STATUS_PICKED_UP,
                    'actual_pickup_at' => now(),
                ]);
                $this->record($booking, $operator, 'pickup_accepted', __('pickup.picked_up', [], 'en'));
            } else {
                $booking->update(['ready_for_pickup_at' => null, 'packing_rejection_reason' => $reason]);
                $this->record($booking, $operator, 'packing_rejected', __('pickup.rejected', [], 'en'));
            }

            return $booking;
        }, 3);
    }

    public function canInspect(OpsCargoBooking $booking, User $operator): bool
    {
        $profile = $operator->operatorProfile;
        if (! $operator->isOperator() || ! $profile?->country_code) {
            return false;
        }

        $firstMile = $booking->shipmentLegs->firstWhere('leg_type', OpsShipmentLeg::TYPE_FIRST_MILE);
        if ($firstMile) {
            return $this->legs->canDispatchLeg($firstMile, $profile);
        }

        $origin = $booking->originHub ?? $booking->route?->originPort;

        return $booking->assigned_operator_id === $profile->id
            || ($profile->isCountryOperator() && strtoupper($profile->country_code) === strtoupper((string) $origin?->country_code));
    }

    private function record(OpsCargoBooking $booking, User $actor, string $type, string $name): void
    {
        $role = $actor->isRetail() ? 'customer' : 'operator';
        $booking->trackingEvents()->create([
            'event_type' => $type,
            'event_name' => $name,
            'current_status' => $booking->cargo_status,
            'source' => $role === 'customer' ? 'customer' : 'operator',
            'actor_role' => $role,
            'actor_user_id' => $actor->id,
            'operator_id' => $actor->operatorProfile?->id,
            'event_timestamp' => now(),
        ]);
        AuditLogService::record(strtoupper($type), 'OpsCargoBooking', $booking->id, null, [
            'pickup_cycle' => $booking->pickup_cycle,
            'cargo_status' => $booking->cargo_status,
            'packing_rejection_reason' => $booking->packing_rejection_reason,
        ], actor: $actor, actorType: strtoupper($role));
    }
}
