<?php

namespace App\Modules\Shared\Services\PayG;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Services\UnpaidBookingExpirationService;
use Illuminate\Support\Facades\Date;
use InvalidArgumentException;

class QrisPaymentReferenceLookup
{
    public function __construct(private readonly UnpaidBookingExpirationService $expirationService) {}

    public function findForUpdate(string $reference): ?PaymentTransaction
    {
        $reference = trim($reference);
        $matchingTransactions = PaymentTransaction::query()
            ->where('transaction_ref', $reference)
            ->whereIn('payment_channel', ['QRIS', 'QRIS_DYNAMIC']);

        // Booking expiration also locks the invoice before its payment transactions.
        $invoice = AdmInvoice::query()
            ->where('id', '=', (clone $matchingTransactions)->select('invoice_id'))
            ->lockForUpdate()
            ->first();
        if (! $invoice) {
            return null;
        }

        $transaction = $matchingTransactions
            ->where('invoice_id', $invoice->id)
            ->lockForUpdate()
            ->first();

        if ($transaction?->transaction_ref !== $reference) {
            return null;
        }

        return $transaction->setRelation('invoice', $invoice);
    }

    public function isActive(PaymentTransaction $transaction): bool
    {
        $invoice = $transaction->invoice;
        if ($transaction->payment_status !== PaymentTransaction::STATUS_PENDING
            || in_array($invoice->payment_status, [AdmInvoice::STATUS_PAID_SETTLED, AdmInvoice::STATUS_CANCELLED], true)
            || $invoice->isRefundedOrPartial()
            || $this->expirationService->isExpired($invoice)) {
            return false;
        }

        $expiresAt = $transaction->raw_gateway_payload['expires_at'] ?? null;

        try {
            return $expiresAt === null || (is_string($expiresAt) && Date::parse($expiresAt)->isFuture());
        } catch (InvalidArgumentException) {
            return false;
        }
    }
}
