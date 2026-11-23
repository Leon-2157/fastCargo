<?php

namespace App\Modules\Shared\Services\PayG;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Services\PayGPaymentGatewayService;
use Illuminate\Support\Str;

class InvoiceCodeLookup
{
    /**
     * Resolve an invoice & pending transaction by INV-*, RPN-*, QRIS-*, or UUID.
     *
     * @return array{invoice: AdmInvoice, transaction: PaymentTransaction}|null
     */
    public function resolveForCheckout(string $code, PayGPaymentGatewayService $payg): ?array
    {
        $trimmed = trim($code);
        if ($trimmed === '') {
            return null;
        }

        $invoice = $this->findInvoice($trimmed);
        if (! $invoice) {
            return null;
        }

        $tx = $invoice->paymentTransactions()
            ->where('payment_status', PaymentTransaction::STATUS_PENDING)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        if (! $tx && $invoice->user && $invoice->payment_status !== AdmInvoice::STATUS_PAID_SETTLED) {
            $payg->resolveOrGenerateCheckout($invoice, $invoice->user);
            $tx = $invoice->paymentTransactions()
                ->where('payment_status', PaymentTransaction::STATUS_PENDING)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->first();
        }

        if (! $tx) {
            $tx = $invoice->paymentTransactions()->orderByDesc('created_at')->first();
        }

        if (! $tx) {
            return null;
        }

        return ['invoice' => $invoice, 'transaction' => $tx];
    }

    private function findInvoice(string $code): ?AdmInvoice
    {
        $tx = PaymentTransaction::with('invoice.user')->where('transaction_ref', $code)->first();
        if ($tx?->invoice) {
            return $tx->invoice;
        }

        $invoice = AdmInvoice::with('user')->where('invoice_number', $code)->first();
        if ($invoice) {
            return $invoice;
        }

        $booking = OpsCargoBooking::with('invoices.user')->where('tracking_number', $code)->first();
        if ($booking) {
            return $booking->invoices->sortByDesc('created_at')->first();
        }

        if (Str::isUuid($code)) {
            $byInvId = AdmInvoice::with('user')->find($code);
            if ($byInvId) {
                return $byInvId;
            }
            $byTxId = PaymentTransaction::with('invoice.user')->find($code);
            if ($byTxId?->invoice) {
                return $byTxId->invoice;
            }
            $byBookingId = OpsCargoBooking::with('invoices.user')->find($code);
            if ($byBookingId) {
                return $byBookingId->invoices->sortByDesc('created_at')->first();
            }
        }

        return null;
    }
}
