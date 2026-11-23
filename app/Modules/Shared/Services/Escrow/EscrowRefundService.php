<?php

namespace App\Modules\Shared\Services\Escrow;

use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\AdmLegPayout;
use App\Modules\Shared\Models\AdmRevenueSplit;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Services\CustomerCreditWalletService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EscrowRefundService
{
    /**
     * Refund 100% of held escrow back to the customer ledger for a failed or disputed consignment.
     *
     * @return array{incident: OpsIncidentEscalation, booking: OpsCargoBooking, escrow: AdmEscrowLedger, invoice: ?AdmInvoice, refund_ref: string, refund_amount: float}
     */
    public function refundCustomerFromEscrow(
        OpsIncidentEscalation $incident,
        string $adminName,
        ?string $notes = null,
        bool $toWallet = false
    ): array {
        return DB::transaction(function () use ($incident, $adminName, $notes, $toWallet): array {
            $ctx = $this->lockAndValidateRefundContext($incident, 'Cannot refund a delivered and fully settled consignment without an active exception status.');
            ['incident' => $lockedIncident, 'booking' => $booking, 'escrow' => $escrow, 'invoice' => $invoice] = $ctx;

            $now = now();
            $refundAmount = round((float) $escrow->total_paid_amount, 2);
            $refundRef = 'RFND-'.date('Ymd').'-'.strtoupper(Str::random(6));

            if ($toWallet) {
                app(CustomerCreditWalletService::class)
                    ->credit($booking->shipper_id, $booking->id, $refundAmount, "Claim refund {$refundRef}");
            }
            $escrow->update([
                'escrow_status' => AdmEscrowLedger::STATUS_REFUNDED,
                'refunded_amount' => $refundAmount,
                'demurrage_amount' => 0.00,
                'refunded_at' => $now,
                'refund_transaction_ref' => $refundRef,
            ]);

            AdmLegPayout::where('cargo_booking_id', $booking->id)->whereNull('disbursed_at')->delete();
            AdmRevenueSplit::where('cargo_booking_id', $booking->id)->delete();

            return $this->finalizeRefundArtifacts($lockedIncident, $booking, $escrow, $invoice, [
                'invoice_status' => AdmInvoice::STATUS_REFUNDED,
                'payment_channel' => $toWallet ? 'CREDIT_WALLET' : 'CUSTOMER_REFUND',
                'refund_ref' => $refundRef,
                'refund_amount' => $refundAmount,
                'gateway_payload' => ['incident_ticket_no' => $lockedIncident->incident_ticket_no, 'authorized_by' => $adminName, 'refund_type' => 'FULL_REFUND', 'refunded_at' => $now->toIso8601String()],
                'tracking_event' => "Full Refund Approved [{$refundRef}] — IDR ".number_format($refundAmount, 0, ',', '.').($toWallet ? ' credited to the Credit Wallet' : ' returned from Escrow to Customer'),
                'incident_status' => OpsIncidentEscalation::STATUS_APPROVED_REFUND,
                'note_header' => "[Full Refund Approved ({$refundRef}) — IDR ".number_format($refundAmount, 0, ',', '.')." by {$adminName} on ".$now->toDateTimeString().']',
            ], $notes, $now);
        });
    }

    /**
     * Release authorized hub demurrage handling payout and refund the remaining escrow balance to the customer.
     *
     * @return array{incident: OpsIncidentEscalation, booking: OpsCargoBooking, escrow: AdmEscrowLedger, invoice: ?AdmInvoice, refund_ref: string, refund_amount: float, demurrage_amount: float}
     */
    public function settleHubDemurrageAndPartialRefund(
        OpsIncidentEscalation $incident,
        float $demurrageAmount,
        string $adminName,
        ?string $notes = null
    ): array {
        return DB::transaction(function () use ($incident, $demurrageAmount, $adminName, $notes): array {
            $ctx = $this->lockAndValidateRefundContext($incident, 'Cannot issue partial demurrage settlement on a delivered and fully settled consignment.');
            ['incident' => $lockedIncident, 'booking' => $booking, 'escrow' => $escrow, 'invoice' => $invoice] = $ctx;

            $totalPaid = round((float) $escrow->total_paid_amount, 2);
            $demurrage = round($demurrageAmount, 2);
            if ($demurrage <= 0.0 || $demurrage >= $totalPaid) {
                throw ValidationException::withMessages(['demurrage_amount' => 'Hub demurrage amount must be greater than 0 and strictly less than total escrow paid (IDR '.number_format($totalPaid, 0, ',', '.').').']);
            }

            if (AdmLegPayout::where('cargo_booking_id', $booking->id)->whereNotNull('disbursed_at')->exists()) {
                throw ValidationException::withMessages(['demurrage_amount' => 'A payout has already been transferred for this shipment.']);
            }

            $refundAmount = round($totalPaid - $demurrage, 2);
            $now = now();
            $refundRef = 'PRFD-'.date('Ymd').'-'.strtoupper(Str::random(6));

            $escrow->update([
                'escrow_status' => AdmEscrowLedger::STATUS_PARTIAL_REFUNDED,
                'demurrage_amount' => $demurrage,
                'refunded_amount' => $refundAmount,
                'refunded_at' => $now,
                'refund_transaction_ref' => $refundRef,
            ]);

            AdmRevenueSplit::updateOrCreate(['cargo_booking_id' => $booking->id], ['platform_fee_amount' => 0.00, 'operator_share_amount' => $demurrage, 'tax_and_port_dues' => 0.00, 'net_platform_profit' => 0.00]);
            AdmLegPayout::where('cargo_booking_id', $booking->id)->whereNull('disbursed_at')->delete();

            $targetLeg = $booking->shipmentLegs->firstWhere('status', OpsShipmentLeg::STATUS_FAILED)
                ?? $booking->shipmentLegs->firstWhere('assigned_operator_id', $lockedIncident->reporter_operator_id)
                ?? $booking->shipmentLegs->sortBy('sequence_order')->first();

            if ($targetLeg) {
                AdmLegPayout::create([
                    'cargo_booking_id' => $booking->id,
                    'shipment_leg_id' => $targetLeg->id,
                    'operator_profile_id' => $lockedIncident->reporter_operator_id ?? $targetLeg->assigned_operator_id ?? $booking->assigned_operator_id,
                    'payout_amount_idr' => $demurrage,
                    'weight_ratio' => 1.000000,
                    'settled_at' => $now,
                ]);
            }

            $result = $this->finalizeRefundArtifacts($lockedIncident, $booking, $escrow, $invoice, [
                'invoice_status' => AdmInvoice::STATUS_PARTIALLY_REFUNDED,
                'payment_channel' => 'PARTIAL_REFUND_DEMURRAGE',
                'refund_ref' => $refundRef,
                'refund_amount' => $refundAmount,
                'gateway_payload' => ['incident_ticket_no' => $lockedIncident->incident_ticket_no, 'authorized_by' => $adminName, 'refund_type' => 'PARTIAL_DEMURRAGE_REFUND', 'demurrage_amount' => $demurrage, 'refund_amount' => $refundAmount, 'refunded_at' => $now->toIso8601String()],
                'tracking_event' => 'Hub Demurrage Authorized (IDR '.number_format($demurrage, 0, ',', '.').") & Partial Refund Issued [{$refundRef}] (IDR ".number_format($refundAmount, 0, ',', '.').')',
                'incident_status' => OpsIncidentEscalation::STATUS_APPROVED_PARTIAL_DEMURRAGE,
                'note_header' => "[Demurrage & Partial Refund ({$refundRef}) — Hub: IDR ".number_format($demurrage, 0, ',', '.').' | Refund: IDR '.number_format($refundAmount, 0, ',', '.')." by {$adminName} on ".$now->toDateTimeString().']',
            ], $notes, $now);

            return $result + ['demurrage_amount' => $demurrage];
        });
    }

    /**
     * @return array{incident: OpsIncidentEscalation, booking: OpsCargoBooking, escrow: AdmEscrowLedger, invoice: ?AdmInvoice}
     */
    private function lockAndValidateRefundContext(OpsIncidentEscalation $incident, string $settledErrorMessage): array
    {
        $lockedIncident = OpsIncidentEscalation::with(['cargoBooking.shipper', 'cargoBooking.shipmentLegs', 'cargoBooking.originHub', 'cargoBooking.route.originPort'])
            ->lockForUpdate()
            ->findOrFail($incident->id);

        $booking = $lockedIncident->cargoBooking;
        if (! $booking) {
            throw ValidationException::withMessages(['incident' => 'No consignment booking is linked to this incident escalation ticket.']);
        }
        if ($lockedIncident->isFinanciallyResolved()) {
            throw ValidationException::withMessages(['incident' => 'This incident ticket has already been financially adjudicated.']);
        }

        $escrow = AdmEscrowLedger::where('cargo_booking_id', $booking->id)->lockForUpdate()->first();
        if (! $escrow) {
            throw ValidationException::withMessages(['escrow' => 'No funded escrow ledger exists for this booking.']);
        }
        if (in_array($escrow->escrow_status, [AdmEscrowLedger::STATUS_REFUNDED, AdmEscrowLedger::STATUS_PARTIAL_REFUNDED, 'PARTIALLY_REFUNDED'], true)) {
            throw ValidationException::withMessages(['escrow' => 'Escrow funds have already been refunded or partially settled.']);
        }
        if ($escrow->escrow_status === AdmEscrowLedger::STATUS_FULLY_SETTLED
            && $lockedIncident->reported_by_role !== 'CUSTOMER'
            && ! in_array($booking->cargo_status, [OpsCargoBooking::STATUS_FAILED, OpsCargoBooking::STATUS_CLAIM_HOLD, OpsCargoBooking::STATUS_WEATHER_HOLD], true)
        ) {
            throw ValidationException::withMessages(['escrow' => $settledErrorMessage]);
        }

        $invoice = AdmInvoice::where('cargo_booking_id', $booking->id)->latest('created_at')->lockForUpdate()->first();

        return ['incident' => $lockedIncident, 'booking' => $booking, 'escrow' => $escrow, 'invoice' => $invoice];
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return array{incident: OpsIncidentEscalation, booking: OpsCargoBooking, escrow: AdmEscrowLedger, invoice: ?AdmInvoice, refund_ref: string, refund_amount: float}
     */
    private function finalizeRefundArtifacts(
        OpsIncidentEscalation $lockedIncident,
        OpsCargoBooking $booking,
        AdmEscrowLedger $escrow,
        ?AdmInvoice $invoice,
        array $spec,
        ?string $notes,
        CarbonInterface $now
    ): array {
        if ($invoice) {
            $invoice->update([
                'payment_status' => $spec['invoice_status'],
                'refunded_amount' => $spec['refund_amount'],
                'refunded_at' => $now,
                'refund_transaction_ref' => $spec['refund_ref'],
            ]);

            PaymentTransaction::create([
                'id' => Str::uuid()->toString(),
                'invoice_id' => $invoice->id,
                'payer_user_id' => $invoice->user_id ?? $booking->shipper_id,
                'payment_gateway' => 'ESCROW_LEDGER',
                'payment_channel' => $spec['payment_channel'],
                'transaction_ref' => $spec['refund_ref'],
                'amount' => $spec['refund_amount'],
                'payment_status' => PaymentTransaction::STATUS_REFUNDED,
                'paid_at' => $now,
                'raw_gateway_payload' => $spec['gateway_payload'],
            ]);
        }

        OpsShipmentLeg::where('cargo_booking_id', $booking->id)
            ->whereNotIn('status', [OpsShipmentLeg::STATUS_FAILED, OpsShipmentLeg::STATUS_COMPLETED, OpsShipmentLeg::STATUS_CANCELLED])
            ->update(['status' => OpsShipmentLeg::STATUS_CANCELLED]);

        if (! in_array($booking->cargo_status, [OpsCargoBooking::STATUS_FAILED, OpsCargoBooking::STATUS_CANCELLED, OpsCargoBooking::STATUS_DELIVERED], true)) {
            $booking->update(['cargo_status' => OpsCargoBooking::STATUS_CANCELLED]);
        }

        $originPort = $booking->originHub ?? $booking->route?->originPort;
        OpsTrackingEvent::create([
            'cargo_booking_id' => $booking->id,
            'event_name' => $spec['tracking_event'],
            'current_status' => $booking->cargo_status,
            'latitude' => (float) ($booking->origin_lat ?? $originPort?->latitude ?? -6.1050),
            'longitude' => (float) ($booking->origin_lng ?? $originPort?->longitude ?? 106.8847),
            'event_timestamp' => $now,
        ]);

        $customNote = trim((string) ($notes ?? ''));
        $noteEntry = $spec['note_header'].($customNote !== '' ? " {$customNote}" : '');
        $lockedIncident->update([
            'approval_status' => $spec['incident_status'],
            'admin_notes' => ($lockedIncident->admin_notes ? $lockedIncident->admin_notes."\n\n" : '').$noteEntry,
        ]);

        return [
            'incident' => $lockedIncident->fresh(),
            'booking' => $booking->fresh(),
            'escrow' => $escrow->fresh(),
            'invoice' => $invoice?->fresh(),
            'refund_ref' => $spec['refund_ref'],
            'refund_amount' => $spec['refund_amount'],
        ];
    }
}
