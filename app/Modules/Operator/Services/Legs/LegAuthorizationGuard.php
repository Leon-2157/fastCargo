<?php

namespace App\Modules\Operator\Services\Legs;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use Illuminate\Validation\ValidationException;

class LegAuthorizationGuard
{
    public function canDispatchLeg(OpsShipmentLeg $leg, OpsOperatorProfile $actor): bool
    {
        if ($leg->assigned_operator_id === $actor->id) {
            return true;
        }

        $originHubId = $leg->from_hub_id ?? ($leg->leg_type === OpsShipmentLeg::TYPE_FIRST_MILE ? $leg->to_hub_id : null);
        if ($actor->isHubOperator() && $originHubId !== null && $actor->assigned_hub_id === $originHubId) {
            return true;
        }

        $hubModel = $leg->fromHub ?? ($leg->leg_type === OpsShipmentLeg::TYPE_FIRST_MILE ? $leg->toHub : null);
        $hubCountry = strtoupper((string) ($hubModel?->country_code ?? ''));

        return $actor->isCountryOperator() && $hubCountry !== '' && strtoupper((string) $actor->country_code) === $hubCountry;
    }

    public function canHandoverLeg(OpsShipmentLeg $leg, OpsOperatorProfile $actor): bool
    {
        $destHubId = $leg->to_hub_id ?? ($leg->leg_type === OpsShipmentLeg::TYPE_LAST_MILE ? $leg->from_hub_id : null);
        if ($actor->isHubOperator() && $destHubId !== null && $actor->assigned_hub_id === $destHubId) {
            return true;
        }

        $destModel = $leg->toHub ?? ($leg->leg_type === OpsShipmentLeg::TYPE_LAST_MILE ? $leg->fromHub : null);
        $destCountry = strtoupper((string) ($destModel?->country_code ?? ''));
        if ($actor->isCountryOperator() && $destCountry !== '' && strtoupper((string) $actor->country_code) === $destCountry) {
            return true;
        }

        return $leg->from_hub_id === $leg->to_hub_id && $leg->assigned_operator_id === $actor->id;
    }

    public function authorizeOriginActor(OpsShipmentLeg $leg, OpsOperatorProfile $actor): void
    {
        if (! $this->canDispatchLeg($leg, $actor)) {
            abort(403, 'You are not authorized to dispatch this shipment leg.');
        }
    }

    public function authorizeDestinationActor(OpsShipmentLeg $leg, OpsOperatorProfile $actor): void
    {
        if (! $this->canHandoverLeg($leg, $actor)) {
            abort(403, 'You are not authorized to confirm handover at the destination hub for this leg.');
        }
    }

    public function isExecutionBlocked(OpsCargoBooking $booking, bool $checkHalted = true): bool
    {
        return ($checkHalted && $booking->isExecutionHalted())
            || (bool) $booking->escrowLedger?->isFrozenOrRefunded()
            || $booking->shipmentLegs->contains('status', OpsShipmentLeg::STATUS_FAILED);
    }

    public function assertDispatchPreconditions(OpsShipmentLeg $leg, OpsCargoBooking $booking, OpsOperatorProfile $actor): void
    {
        $this->authorizeOriginActor($leg, $actor);

        if ($this->isExecutionBlocked($booking)) {
            throw ValidationException::withMessages([
                'leg' => "Dispatch blocked: booking {$booking->tracking_number} is currently halted or frozen under exception/dispute.",
            ]);
        }

        if (! in_array($leg->status, [OpsShipmentLeg::STATUS_PENDING, OpsShipmentLeg::STATUS_ASSIGNED], true)) {
            throw ValidationException::withMessages([
                'leg' => 'Only pending or assigned legs can be dispatched.',
            ]);
        }

        $isPaid = $booking->invoices()
            ->where('payment_status', AdmInvoice::STATUS_PAID_SETTLED)
            ->exists();

        if (! $isPaid) {
            throw ValidationException::withMessages([
                'payment_status' => 'Dispatch blocked: customer invoice must reach PAID_SETTLED before departing hub.',
            ]);
        }

        if ($leg->sequence_order > 1) {
            $priorUnfinished = $booking->shipmentLegs
                ->where('sequence_order', '<', $leg->sequence_order)
                ->contains(fn (OpsShipmentLeg $prev): bool => ! in_array($prev->status, [
                    OpsShipmentLeg::STATUS_HANDED_OVER,
                    OpsShipmentLeg::STATUS_COMPLETED,
                ], true));

            if ($priorUnfinished) {
                throw ValidationException::withMessages([
                    'leg' => 'Previous leg must be handed over before dispatching the next segment.',
                ]);
            }
        }
    }

    public function assertHandoverPreconditions(OpsShipmentLeg $leg, OpsCargoBooking $booking, OpsOperatorProfile $actor): void
    {
        $this->authorizeDestinationActor($leg, $actor);

        if ($this->isExecutionBlocked($booking)) {
            throw ValidationException::withMessages([
                'leg' => "Handover blocked: booking {$booking->tracking_number} is currently halted or frozen under exception/dispute.",
            ]);
        }

        if (! in_array($leg->status, [OpsShipmentLeg::STATUS_ARRIVED_HUB, OpsShipmentLeg::STATUS_IN_TRANSIT], true)) {
            throw ValidationException::withMessages([
                'leg' => 'Leg must be in transit or arrived before handover confirmation.',
            ]);
        }
    }
}
