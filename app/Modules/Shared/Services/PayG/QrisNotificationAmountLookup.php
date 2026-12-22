<?php

namespace App\Modules\Shared\Services\PayG;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\PaymentTransaction;
use Illuminate\Database\Eloquent\Builder;

final class QrisNotificationAmountLookup
{
    /**
     * @return Builder<PaymentTransaction>
     */
    public static function pending(int $amount): Builder
    {
        return self::recent($amount)
            ->whereIn('payment_channel', PaymentTransaction::QRIS_CHANNELS)
            ->where('payment_status', PaymentTransaction::STATUS_PENDING)
            ->whereHas('invoice', static function (Builder $query): void {
                $query->whereNotIn('payment_status', [
                    AdmInvoice::STATUS_PAID_SETTLED,
                    AdmInvoice::STATUS_CANCELLED,
                    AdmInvoice::STATUS_REFUNDED,
                    AdmInvoice::STATUS_PARTIALLY_REFUNDED,
                ]);
            });
    }

    public static function recent(int $amount, bool $includeOriginalAmount = false): Builder
    {
        return PaymentTransaction::query()
            ->where(function (Builder $q) use ($amount, $includeOriginalAmount): void {
                $q->where('payable_override_amount', (float) $amount)
                    ->orWhere(function (Builder $q2) use ($amount, $includeOriginalAmount): void {
                        $q2->where('amount', (float) $amount);
                        if (! $includeOriginalAmount) {
                            $q2->whereNull('payable_override_amount');
                        }
                    });
            })
            ->where('created_at', '>=', now()->subHours(24));
    }
}
