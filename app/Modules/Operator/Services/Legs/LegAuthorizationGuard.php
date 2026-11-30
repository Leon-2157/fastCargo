<?php

namespace App\Modules\Operator\Services\Legs;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Services\ComplianceScreeningService;
use Illuminate\Validation\ValidationException;

class LegAuthorizationGuard
{
    public function canDispatchLeg(OpsShipmentLeg $leg, OpsOperatorProfile $actor): bool
    {
        if ($leg->assigned_operator_id === $actor->id) {
            return true;
        }

        $hubModel = $leg->fromHub ?? ($leg->leg_type === OpsShipmentLeg::TYPE_FIRST_MILE ? $leg->toHub : null);
        $hubCountry = strtoupper((string) ($hubModel?->country_code ?? ''));

        return $actor->isCountryOperator() && $hubCountry !== '' && strtoupper((string) $actor->country_code) === $hubCountry;
    }

    public function canHandoverLeg(OpsShipmentLeg $leg, OpsOperatorProfile $actor): bool
    {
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
            abort(403, __('You are not authorized to dispatch this shipment leg.'));
        }
    }

    public function authorizeDestinationActor(OpsShipmentLeg $leg, OpsOperatorProfile $actor): void
    {
        if (! $this->canHandoverLeg($leg, $actor)) {
            abort(403, __('You are not authorized to confirm handover at the destination hub for this leg.'));
        }
    }

    public function isExecutionBlocked(OpsCargoBooking $booking, bool $checkHalted = true): bool
    {
        return ($checkHalted && $booking->isExecutionHalted())
            || (bool) $booking->escrowLedger?->isFrozenOrRefunded()
            || $booking->shipmentLegs->contains('status', OpsShipmentLeg::STATUS_FAILED);
    }

    public function isCustomsHeld(OpsShipmentLeg $leg, OpsCargoBooking $booking): bool
    {
        return $leg->customs_status === 'CUSTOMS_HOLD'
            || $booking->cargo_status === 'CUSTOMS_HOLD'
            || $booking->shipmentLegs->contains(fn (OpsShipmentLeg $other): bool => $other->customs_status === 'CUSTOMS_HOLD'
                && ! in_array($other->status, [
                    OpsShipmentLeg::STATUS_COMPLETED,
                    OpsShipmentLeg::STATUS_CANCELLED,
                    OpsShipmentLeg::STATUS_FAILED,
                ], true));
    }

    public function assertInternationalCustomsDocumentsReady(OpsShipmentLeg $leg, OpsCargoBooking $booking): void
    {
        $leg->loadMissing(['fromHub', 'toHub']);
        if (! $this->isInternationalLeg($leg)) {
            return;
        }

        $booking->loadMissing(['customsDocuments', 'items', 'shipmentLegs', 'destinationHub', 'route.destinationPort']);
        $required = app(ComplianceScreeningService::class)->requiredDocuments($booking);
        $currentDocuments = $booking->customsDocuments
            ->sortByDesc(fn ($document) => [$document->created_at?->getTimestamp(), $document->id])
            ->unique('document_type');
        $verifiedTypes = $currentDocuments
            ->where('verification_status', 'VERIFIED')
            ->pluck('document_type')
            ->unique()
            ->all();

        $missing = array_values(array_diff($required, $verifiedTypes));
        if ($missing !== []) {
            throw ValidationException::withMessages([
                'customs_documents' => __('Dispatch blocked: :tracking requires verified customs documents (:docs).', [
                    'tracking' => $booking->tracking_number,
                    'docs' => implode(', ', array_map(fn (string $type): string => __(str_replace('_', ' ', $type)), $missing)),
                ]),
            ]);
        }

        $rejectedDocs = $booking->customsDocuments
            ->where('verification_status', 'REVISION_REQUIRED')
            ->pluck('document_type')
            ->unique()
            ->reject(fn (string $type): bool => in_array($type, $verifiedTypes, true))
            ->map(fn (string $type): string => __(str_replace('_', ' ', $type)));

        if ($rejectedDocs->isNotEmpty()) {
            throw ValidationException::withMessages([
                'customs_documents' => __('Dispatch blocked: customs documents (:docs) for :tracking require customer revision and re-verification.', [
                    'docs' => $rejectedDocs->implode(', '),
                    'tracking' => $booking->tracking_number,
                ]),
            ]);
        }
    }

    private function isInternationalLeg(OpsShipmentLeg $leg): bool
    {
        if ($leg->leg_type === OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL || filled($leg->customs_type)) {
            return true;
        }

        $fromCountry = strtoupper((string) ($leg->fromHub?->country_code ?? ''));
        $toCountry = strtoupper((string) ($leg->toHub?->country_code ?? ''));

        return $fromCountry !== '' && $toCountry !== '' && $fromCountry !== $toCountry;
    }

    public function assertDispatchPreconditions(OpsShipmentLeg $leg, OpsCargoBooking $booking, OpsOperatorProfile $actor, bool $departingManifest = false): void
    {
        $this->authorizeOriginActor($leg, $actor);

        if ($leg->manifest_id !== null && ! $departingManifest) {
            throw ValidationException::withMessages([
                'leg' => __('Dispatch this leg by departing its manifest.'),
            ]);
        }

        if ($this->isExecutionBlocked($booking)) {
            throw ValidationException::withMessages([
                'leg' => __('Dispatch blocked: shipment :tracking is halted or frozen.', ['tracking' => $booking->tracking_number]),
            ]);
        }

        if ($this->isCustomsHeld($leg, $booking)) {
            throw ValidationException::withMessages([
                'customs_status' => __('Dispatch blocked: shipment :tracking is currently under customs hold.', [
                    'tracking' => $booking->tracking_number,
                ]),
            ]);
        }

        if (! in_array($leg->status, [OpsShipmentLeg::STATUS_PENDING, OpsShipmentLeg::STATUS_ASSIGNED], true)) {
            throw ValidationException::withMessages([
                'leg' => __('Only pending or assigned legs can be dispatched.'),
            ]);
        }

        $isPaid = $booking->invoices()
            ->where('payment_status', AdmInvoice::STATUS_PAID_SETTLED)
            ->exists();

        if (! $isPaid) {
            throw ValidationException::withMessages([
                'payment_status' => __('The customer invoice must be settled before departure.'),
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
                    'leg' => __('Confirm handover of the previous leg before dispatching the next segment.'),
                ]);
            }
        }

        if (! $booking->hasPickupOrLegacyProgress()) {
            throw ValidationException::withMessages(['pickup' => __('pickup.handover_required')]);
        }

        $this->assertInternationalCustomsDocumentsReady($leg, $booking);
    }

    public function assertHandoverPreconditions(OpsShipmentLeg $leg, OpsCargoBooking $booking, OpsOperatorProfile $actor): void
    {
        $this->authorizeDestinationActor($leg, $actor);

        if ($this->isExecutionBlocked($booking)) {
            throw ValidationException::withMessages([
                'leg' => __('Handover blocked: shipment :tracking is halted or frozen.', ['tracking' => $booking->tracking_number]),
            ]);
        }

        if ($this->isCustomsHeld($leg, $booking)) {
            throw ValidationException::withMessages([
                'customs_status' => __('Handover blocked: shipment :tracking is currently under customs hold.', [
                    'tracking' => $booking->tracking_number,
                ]),
            ]);
        }

        if ($leg->leg_type === OpsShipmentLeg::TYPE_LAST_MILE) {
            throw ValidationException::withMessages([
                'leg' => __('Sign the electronic proof of delivery to complete the final leg.'),
            ]);
        }

        if ($leg->manifest && ($leg->manifest->status !== OpsManifest::STATUS_ARRIVED
            || $leg->manifest->seal_status === 'SEALED_INTACT')) {
            throw ValidationException::withMessages([
                'leg' => __('Record manifest arrival and verify the seal before confirming handover.'),
            ]);
        }

        if (! $booking->hasPickupOrLegacyProgress()) {
            throw ValidationException::withMessages(['pickup' => __('pickup.handover_required')]);
        }

        if (! in_array($leg->status, [OpsShipmentLeg::STATUS_ARRIVED_HUB, OpsShipmentLeg::STATUS_IN_TRANSIT], true)) {
            throw ValidationException::withMessages([
                'leg' => __('Leg must be in transit or arrived before handover confirmation.'),
            ]);
        }
    }
}
