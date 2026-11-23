<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\PromoCode;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PromoCheckoutService
{
    public function __construct(private CustomerCreditWalletService $wallet) {}

    public function reserve(OpsCargoBooking $booking, float $gross, ?string $code, bool $useCredit): array
    {
        $code = Str::upper(trim((string) $code));
        $discount = 0.0;
        if ($code !== '') {
            $promo = PromoCode::where('code', $code)->lockForUpdate()->first();
            if (! $promo || ! $promo->is_active || $promo->starts_at?->isFuture() || $promo->expires_at?->isPast()
                || ($promo->usage_limit !== null && $promo->used_count >= $promo->usage_limit)
                || ($promo->service_tier && $promo->service_tier !== $booking->service_tier)
                || (float) $promo->min_order_idr > $gross) {
                throw ValidationException::withMessages(['promoCode' => 'This promo code is unavailable for the shipment.']);
            }

            $value = (float) $promo->discount_value;
            $discount = round(min($gross, (float) ($promo->max_discount_idr ?? $gross), $promo->discount_type === 'PERCENT' ? $gross * $value / 100 : $value), 2);
            $promo->increment('used_count');
        }

        return [
            'promo_code' => $code !== '' ? $code : null,
            'promo_discount_idr' => $discount,
            'credit_used_idr' => $useCredit ? $this->wallet->redeem($booking->shipper_id, $booking->id, $gross - $discount) : 0,
        ];
    }

    public function release(AdmInvoice $invoice): void
    {
        if ((float) $invoice->credit_used_idr > 0) {
            $this->wallet->credit($invoice->user_id, $invoice->cargo_booking_id, (float) $invoice->credit_used_idr, 'Released checkout credit', 'ADMIN_ADJUSTMENT');
        }

        if ($invoice->promo_code) {
            PromoCode::where('code', $invoice->promo_code)->where('used_count', '>', 0)->decrement('used_count');
        }
    }
}
