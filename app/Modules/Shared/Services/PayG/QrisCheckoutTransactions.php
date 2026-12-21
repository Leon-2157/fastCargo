<?php

namespace App\Modules\Shared\Services\PayG;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\ExchangeRateService;

final class QrisCheckoutTransactions
{
    public static function active(AdmInvoice $invoice): ?PaymentTransaction
    {
        return $invoice->paymentTransactions()
            ->whereIn('payment_channel', PaymentTransaction::QRIS_CHANNELS)
            ->where('payment_status', PaymentTransaction::STATUS_PENDING)
            ->latest('created_at')->orderByDesc('id')->get()
            ->first(fn (PaymentTransaction $transaction): bool => $transaction->qrisExpiresAt()?->gt(now()) === true);
    }

    public static function latest(AdmInvoice $invoice): ?PaymentTransaction
    {
        return $invoice->paymentTransactions()
            ->whereIn('payment_channel', PaymentTransaction::QRIS_CHANNELS)
            ->orderByRaw('CASE WHEN payment_status = ? THEN 0 ELSE 1 END', [PaymentTransaction::STATUS_PENDING])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $rawPayload
     */
    public static function recordPending(AdmInvoice $invoice, User $customer, string $ref, float $payableAmount, string $engine, string $channel, array $rawPayload): PaymentTransaction
    {
        $fx = app(ExchangeRateService::class);
        $displayCurrency = $fx->normalizeCurrency((string) ($invoice->currency_code ?? $fx->activeCurrency()));
        $fxSnapshot = $fx->convertFromIdr($payableAmount, $displayCurrency);

        return PaymentTransaction::create([
            'transaction_ref' => $ref,
            'invoice_id' => $invoice->id,
            'payer_user_id' => $customer->id,
            'payment_gateway' => strtoupper($engine),
            'payment_channel' => strtoupper($channel),
            'amount' => $payableAmount,
            'currency_code' => $displayCurrency,
            'exchange_rate_snapshot' => $fxSnapshot['rate_to_idr'],
            'display_amount' => $fxSnapshot['amount'],
            'payment_status' => 'PENDING',
            'raw_gateway_payload' => $rawPayload,
        ]);
    }
}
