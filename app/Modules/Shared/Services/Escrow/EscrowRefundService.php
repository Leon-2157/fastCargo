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
        bool $toWallet = false,
        ?string $adminUserId = null,
    ): array {
        return DB::transaction(function () use ($incident, $adminName, $notes, $toWallet, $adminUserId): array {
            $ctx = $this->lockAndValidateRefundContext($incident, __('Cannot refund a delivered and fully settled consignment without an active exception status.'));
            ['incident' => $lockedIncident, 'booking' => $booking, 'escrow' => $escrow, 'invoice' => $invoice] = $ctx;

            $now = now();
            $refundAmount = round((float) $escrow->total_paid_amount, 2);
            $refundRef = 'RFND-'.date('Ymd').'-'.strtoupper(Str::random(6));

            if ($toWallet) {
                app(CustomerCreditWalletService::class)
                    ->credit($booking->shipper_id, $booking->id, $refundAmount, __('Claim refund :ref', ['ref' => $refundRef]));
            }
            $escrow->update([
                'escrow_status' => AdmEscrowLedger::STATUS_REFUNDED,
                'approved_refund_amount' => $refundAmount,
                'refund_method' => $toWallet ? AdmEscrowLedger::REFUND_WALLET : AdmEscrowLedger::REFUND_EXTERNAL,
                'refund_approved_at' => $now,
                'refunded_amount' => $toWallet ? $refundAmount : null,
                'demurrage_amount' => 0.00,
                'refunded_at' => $toWallet ? $now : null,
                'refund_transaction_ref' => $refundRef,
            ]);

            AdmLegPayout::where('cargo_booking_id', $booking->id)->whereNull('incident_id')->whereNull('disbursed_at')->delete();
            AdmRevenueSplit::where('cargo_booking_id', $booking->id)->delete();

            $formattedAmount = number_format($refundAmount, 0, ',', '.');
            $trackingEvent = $toWallet
                ? __('Full Refund Approved [:ref] - IDR :amount credited to the Credit Wallet', ['ref' => $refundRef, 'amount' => $formattedAmount])
                : __('External refund approved [:ref]. IDR :amount is awaiting disbursement.', ['ref' => $refundRef, 'amount' => $formattedAmount]);

            return $this->finalizeRefundArtifacts($lockedIncident, $booking, $escrow, $invoice, [
                'invoice_status' => AdmInvoice::STATUS_REFUNDED,
                'payment_channel' => $toWallet ? 'CREDIT_WALLET' : 'CUSTOMER_REFUND',
                'refund_ref' => $refundRef,
                'refund_amount' => $refundAmount,
                'gateway_payload' => ['incident_ticket_no' => $lockedIncident->incident_ticket_no, 'authorized_by' => $adminName, 'refund_type' => 'FULL_REFUND', 'approved_at' => $now->toIso8601String()],
                'tracking_event' => $trackingEvent,
                'incident_status' => OpsIncidentEscalation::STATUS_APPROVED_REFUND,
                'note_header' => __('[Full Refund Approved (:ref) - IDR :amount by :admin on :timestamp]', [
                    'ref' => $refundRef,
                    'amount' => $formattedAmount,
                    'admin' => $adminName,
                    'timestamp' => $now->toDateTimeString(),
                ]),
            ], $notes, $now, $adminUserId);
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
        ?string $notes = null,
        bool $toWallet = false,
        ?string $adminUserId = null,
    ): array {
        return DB::transaction(function () use ($incident, $demurrageAmount, $adminName, $notes, $toWallet, $adminUserId): array {
            $ctx = $this->lockAndValidateRefundContext($incident, __('Cannot issue partial demurrage settlement on a delivered and fully settled consignment.'));
            ['incident' => $lockedIncident, 'booking' => $booking, 'escrow' => $escrow, 'invoice' => $invoice] = $ctx;

            $totalPaid = round((float) $escrow->total_paid_amount, 2);
            $demurrage = round($demurrageAmount, 2);
            if ($demurrage <= 0.0 || $demurrage >= $totalPaid) {
                throw ValidationException::withMessages([
                    'demurrage_amount' => __('Hub demurrage amount must be greater than 0 and strictly less than total escrow paid (IDR :total).', [
                        'total' => number_format($totalPaid, 0, ',', '.'),
                    ]),
                ]);
            }

            $refundAmount = round($totalPaid - $demurrage, 2);
            $now = now();
            $refundRef = 'PRFD-'.date('Ymd').'-'.strtoupper(Str::random(6));

            if ($toWallet) {
                app(CustomerCreditWalletService::class)->credit(
                    $booking->shipper_id, $booking->id, $refundAmount, __('Claim refund :ref', ['ref' => $refundRef])
                );
            }
            $escrow->update([
                'escrow_status' => AdmEscrowLedger::STATUS_PARTIAL_REFUNDED,
                'demurrage_amount' => $demurrage,
                'approved_refund_amount' => $refundAmount,
                'refund_method' => $toWallet ? AdmEscrowLedger::REFUND_WALLET : AdmEscrowLedger::REFUND_EXTERNAL,
                'refund_approved_at' => $now,
                'refunded_amount' => $toWallet ? $refundAmount : null,
                'refunded_at' => $toWallet ? $now : null,
                'refund_transaction_ref' => $refundRef,
            ]);

            AdmRevenueSplit::updateOrCreate(['cargo_booking_id' => $booking->id], ['platform_fee_amount' => 0.00, 'operator_share_amount' => $demurrage, 'tax_and_port_dues' => 0.00, 'net_platform_profit' => 0.00]);
            AdmLegPayout::where('cargo_booking_id', $booking->id)->whereNull('incident_id')->whereNull('disbursed_at')->delete();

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

            $formattedDemurrage = number_format($demurrage, 0, ',', '.');
            $formattedRefund = number_format($refundAmount, 0, ',', '.');

            $result = $this->finalizeRefundArtifacts($lockedIncident, $booking, $escrow, $invoice, [
                'invoice_status' => AdmInvoice::STATUS_PARTIALLY_REFUNDED,
                'payment_channel' => $toWallet ? 'CREDIT_WALLET' : 'PARTIAL_REFUND_DEMURRAGE',
                'refund_ref' => $refundRef,
                'refund_amount' => $refundAmount,
                'gateway_payload' => ['incident_ticket_no' => $lockedIncident->incident_ticket_no, 'authorized_by' => $adminName, 'refund_type' => 'PARTIAL_DEMURRAGE_REFUND', 'demurrage_amount' => $demurrage, 'refund_amount' => $refundAmount, 'approved_at' => $now->toIso8601String()],
                'tracking_event' => __($toWallet
                    ? 'Hub Demurrage Authorized (IDR :demurrage) & Partial Refund Issued [:ref] (IDR :refund)'
                    : 'Hub demurrage IDR :demurrage approved. External refund [:ref] for IDR :refund is awaiting disbursement.', [
                    'demurrage' => $formattedDemurrage,
                    'ref' => $refundRef,
                    'refund' => $formattedRefund,
                ]),
                'incident_status' => OpsIncidentEscalation::STATUS_APPROVED_PARTIAL_DEMURRAGE,
                'note_header' => __('[Demurrage & Partial Refund (:ref) - Hub: IDR :demurrage | Refund: IDR :refund by :admin on :timestamp]', [
                    'ref' => $refundRef,
                    'demurrage' => $formattedDemurrage,
                    'refund' => $formattedRefund,
                    'admin' => $adminName,
                    'timestamp' => $now->toDateTimeString(),
                ]),
            ], $notes, $now, $adminUserId);

            return $result + ['demurrage_amount' => $demurrage];
        });
    }

    /**
     * @return array{incident: OpsIncidentEscalation, booking: OpsCargoBooking, escrow: AdmEscrowLedger, invoice: ?AdmInvoice}
     */
    private function lockAndValidateRefundContext(OpsIncidentEscalation $incident, string $settledErrorMessage): array
    {
        $booking = OpsCargoBooking::with(['shipper', 'shipmentLegs', 'originHub', 'route.originPort'])
            ->lockForUpdate()->find($incident->cargo_booking_id);
        if (! $booking) {
            throw ValidationException::withMessages(['incident' => __('No consignment booking is linked to this incident escalation ticket.')]);
        }
        $lockedIncident = OpsIncidentEscalation::where('cargo_booking_id', $booking->id)->lockForUpdate()->findOrFail($incident->id);
        if (! $lockedIncident->isPending()) {
            throw ValidationException::withMessages(['incident' => __('This incident has already been decided.')]);
        }

        $escrow = AdmEscrowLedger::where('cargo_booking_id', $booking->id)->lockForUpdate()->first();
        if (! $escrow) {
            throw ValidationException::withMessages(['escrow' => __('No funded escrow ledger exists for this booking.')]);
        }
        if ($escrow->isRefunded()) {
            throw ValidationException::withMessages(['escrow' => __('Escrow funds have already been refunded or partially settled.')]);
        }
        if (! $escrow->allowsIncidentRefund($lockedIncident, $booking)) {
            throw ValidationException::withMessages(['escrow' => $settledErrorMessage]);
        }
        if ($escrow->legPayouts()->whereNotNull('disbursed_at')->exists()) {
            throw ValidationException::withMessages(['escrow' => __('A payout has already been transferred for this shipment.')]);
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
        CarbonInterface $now,
        ?string $adminUserId,
    ): array {
        $walletRefund = $escrow->refund_method === AdmEscrowLedger::REFUND_WALLET;
        if ($invoice) {
            $invoice->update([
                'payment_status' => $spec['invoice_status'],
                'refunded_amount' => $walletRefund ? $spec['refund_amount'] : null,
                'refunded_at' => $walletRefund ? $now : null,
                'refund_transaction_ref' => $spec['refund_ref'],
            ]);

            if ($walletRefund) {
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
        }

        OpsShipmentLeg::where('cargo_booking_id', $booking->id)
            ->whereNotIn('status', [OpsShipmentLeg::STATUS_FAILED, OpsShipmentLeg::STATUS_COMPLETED, OpsShipmentLeg::STATUS_CANCELLED])
            ->update(['status' => OpsShipmentLeg::STATUS_CANCELLED]);

        if (! in_array($booking->cargo_status, [OpsCargoBooking::STATUS_FAILED, OpsCargoBooking::STATUS_CANCELLED, OpsCargoBooking::STATUS_DELIVERED], true)) {
            $booking->update(['cargo_status' => OpsCargoBooking::STATUS_CANCELLED]);
        }

        OpsTrackingEvent::create([
            'cargo_booking_id' => $booking->id,
            'event_type' => $spec['invoice_status'] === AdmInvoice::STATUS_REFUNDED ? 'refund_approved' : 'demurrage_approved',
            'source' => 'administrative',
            'actor_role' => 'admin',
            'actor_user_id' => $adminUserId,
            'event_name' => $spec['tracking_event'],
            'current_status' => $booking->cargo_status,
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
