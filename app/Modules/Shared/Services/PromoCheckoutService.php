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
            if (! $promo) {
                throw ValidationException::withMessages(['promoCode' => __('Promo code :code is invalid.', ['code' => $code])]);
            }
            if (! $promo->is_active) {
                throw ValidationException::withMessages(['promoCode' => __('This promo code is no longer active.')]);
            }
            if ($promo->starts_at?->isFuture()) {
                throw ValidationException::withMessages(['promoCode' => __('This promo code is not yet active.')]);
            }
            if ($promo->expires_at?->isPast()) {
                throw ValidationException::withMessages(['promoCode' => __('This promo code has expired.')]);
            }
            if ($promo->usage_limit !== null && $promo->used_count >= $promo->usage_limit) {
                throw ValidationException::withMessages(['promoCode' => __('This promo code has reached its usage quota.')]);
            }
            if ($promo->service_tier && $promo->service_tier !== $booking->service_tier) {
                throw ValidationException::withMessages(['promoCode' => __('This promo code is only valid for :tier shipments.', ['tier' => $promo->service_tier])]);
            }
            if ((float) $promo->min_order_idr > $gross) {
                throw ValidationException::withMessages(['promoCode' => __('Minimum order of IDR :amount is required for this promo code.', ['amount' => number_format((float) $promo->min_order_idr, 0, ',', '.')])]);
            }

            $value = (float) $promo->discount_value;
            $rawDiscount = $promo->discount_type === 'PERCENT' ? ($gross * $value / 100) : $value;
            $maxCap = ($promo->max_discount_idr !== null && (float) $promo->max_discount_idr > 0)
                ? (float) $promo->max_discount_idr
                : $gross;
            $discount = max(0.0, round(min($gross, $maxCap, $rawDiscount), 2));
            if ($discount <= 0.0) {
                throw ValidationException::withMessages(['promoCode' => __('This promo code cannot be applied to a zero-amount order.')]);
            }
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
