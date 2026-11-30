<?php

namespace App\Modules\Customer\Livewire\Concerns;

use App\Modules\Customer\Services\BookingOrderService;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsCargoItem;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\PromoCode;
use App\Modules\Shared\Services\PayG\DiscardedQrisCheckouts;
use App\Modules\Shared\Services\PayGPaymentGatewayService;
use App\Modules\Shared\Services\PromoCheckoutService;
use App\Modules\Shared\Services\RoutingEngineService;
use App\Modules\Shared\Services\UnpaidBookingExpirationService;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

trait HandlesQrisCheckout
{
    public ?string $promoCode = null;

    public ?string $promoAppliedCode = null;

    public bool $applyCreditWallet = false;

    public bool $reviewingPayment = false;

    public bool $isCheckoutTerminated = false;

    public ?string $restorationNotice = null;

    public function updatedPromoCode(?string $value = null): void
    {
        $this->resetErrorBag('promoCode');
        $code = Str::upper(trim((string) ($value ?? $this->promoCode)));
        if ($code === '') {
            $this->promoAppliedCode = null;

            return;
        }

        $eval = $this->evaluatePromoCode($code, max(0.0, (float) $this->grandTotal));
        $this->promoAppliedCode = $eval['valid'] ? $eval['code'] : null;
    }

    public function updatedApplyCreditWallet(): void
    {
        $walletBalance = max(0.0, (float) (Auth::guard('customer')->user()?->credit_balance_idr ?? 0));
        if ($walletBalance <= 0.0) {
            $this->applyCreditWallet = false;
        }
    }

    public function applyPromoCode(): void
    {
        $this->resetErrorBag('promoCode');
        $code = Str::upper(trim((string) $this->promoCode));

        if ($code === '') {
            $this->promoCode = null;
            $this->promoAppliedCode = null;

            return;
        }

        $eval = $this->evaluatePromoCode($code, max(0.0, (float) $this->grandTotal));
        if (! $eval['valid']) {
            $this->promoAppliedCode = null;
            $this->addError('promoCode', (string) $eval['error']);

            return;
        }

        $this->promoCode = $eval['code'];
        $this->promoAppliedCode = $eval['code'];
    }

    public function clearPromoCode(): void
    {
        $this->promoCode = null;
        $this->promoAppliedCode = null;
        $this->resetErrorBag('promoCode');
    }

    /**
     * @return array{gross_idr: float, promo_code: ?string, promo_discount_idr: float, promo_valid: bool, wallet_balance_idr: float, wallet_applied_idr: float, net_payable_idr: float}
     */
    protected function checkoutPreview(): array
    {
        $gross = max(0.0, round((float) $this->grandTotal, 2));
        $walletBalance = max(0.0, round((float) (Auth::guard('customer')->user()?->credit_balance_idr ?? 0), 2));
        if ($walletBalance <= 0.0) {
            $this->applyCreditWallet = false;
        }

        $code = Str::upper(trim((string) ($this->promoCode ?? '')));
        $promoDiscount = 0.0;
        $promoValid = false;
        $appliedCode = null;

        if ($code !== '') {
            $eval = $this->evaluatePromoCode($code, $gross);
            if ($eval['valid']) {
                $promoValid = true;
                $appliedCode = $eval['code'];
                $promoDiscount = $eval['discount_idr'];
            }
        }

        $remainingAfterPromo = max(0.0, round($gross - $promoDiscount, 2));
        $walletApplied = $this->applyCreditWallet ? min($walletBalance, $remainingAfterPromo) : 0.0;
        $netPayable = max(0.0, round($remainingAfterPromo - $walletApplied, 2));

        return [
            'gross_idr' => $gross,
            'promo_code' => $appliedCode,
            'promo_discount_idr' => $promoDiscount,
            'promo_valid' => $promoValid,
            'wallet_balance_idr' => $walletBalance,
            'wallet_applied_idr' => $walletApplied,
            'net_payable_idr' => $netPayable,
        ];
    }

    /**
     * @return array{valid: bool, code: string, discount_idr: float, error: ?string}
     */
    private function evaluatePromoCode(string $code, float $gross): array
    {
        $promo = PromoCode::where('code', $code)->first();
        if (! $promo) {
            return ['valid' => false, 'code' => $code, 'discount_idr' => 0.0, 'error' => __('Promo code :code is invalid.', ['code' => $code])];
        }
        if (! $promo->is_active) {
            return ['valid' => false, 'code' => $code, 'discount_idr' => 0.0, 'error' => __('This promo code is no longer active.')];
        }
        if ($promo->starts_at?->isFuture()) {
            return ['valid' => false, 'code' => $code, 'discount_idr' => 0.0, 'error' => __('This promo code is not yet active.')];
        }
        if ($promo->expires_at?->isPast()) {
            return ['valid' => false, 'code' => $code, 'discount_idr' => 0.0, 'error' => __('This promo code has expired.')];
        }
        if ($promo->usage_limit !== null && $promo->used_count >= $promo->usage_limit) {
            return ['valid' => false, 'code' => $code, 'discount_idr' => 0.0, 'error' => __('This promo code has reached its usage quota.')];
        }
        if ($promo->service_tier && $promo->service_tier !== $this->serviceTier) {
            return ['valid' => false, 'code' => $code, 'discount_idr' => 0.0, 'error' => __('This promo code is only valid for :tier shipments.', ['tier' => $promo->service_tier])];
        }
        if ((float) $promo->min_order_idr > $gross) {
            return [
                'valid' => false,
                'code' => $code,
                'discount_idr' => 0.0,
                'error' => __('Minimum order of IDR :amount is required for this promo code.', ['amount' => number_format((float) $promo->min_order_idr, 0, ',', '.')]),
            ];
        }

        $value = (float) $promo->discount_value;
        $rawDiscount = $promo->discount_type === 'PERCENT' ? ($gross * $value / 100) : $value;
        $maxCap = ($promo->max_discount_idr !== null && (float) $promo->max_discount_idr > 0)
            ? (float) $promo->max_discount_idr
            : $gross;
        $discount = max(0.0, round(min($gross, $maxCap, $rawDiscount), 2));

        if ($discount <= 0.0) {
            return ['valid' => false, 'code' => $code, 'discount_idr' => 0.0, 'error' => __('This promo code cannot be applied to a zero-amount order.')];
        }

        return ['valid' => true, 'code' => $code, 'discount_idr' => $discount, 'error' => null];
    }

    public function openPaymentReview(): void
    {
        $this->validate(['recipientEmail' => 'nullable|email|max:255', 'recipientPhone' => 'nullable|string|max:50']);
        $this->reviewingPayment = true;
        $this->dispatch('wizard-step-changed', step: 4);
    }

    public function returnToCustomsReview(): void
    {
        $this->reviewingPayment = false;
        if ($this->isDomesticRoute()) {
            $this->reviewingCheckout = false;
            $this->dispatch('wizard-step-changed', step: 2);

            return;
        }
        $this->dispatch('wizard-step-changed', step: 3);
    }

    public ?string $recipientEmail = null;

    public ?string $recipientPhone = null;

    protected function restoreStep3FromInvoice(string $invoiceId): bool
    {
        $userId = Auth::guard('customer')->id();
        if (! $userId) {
            return false;
        }

        $invoice = AdmInvoice::where('id', $invoiceId)->where('user_id', $userId)->with(['booking.items'])->first();
        if (! $invoice || ! $invoice->booking) {
            return false;
        }
        if (in_array($invoice->payment_status, [
            AdmInvoice::STATUS_CANCELLED,
            AdmInvoice::STATUS_REFUNDED,
            AdmInvoice::STATUS_PARTIALLY_REFUNDED,
        ], true) || $invoice->booking->cargo_status === OpsCargoBooking::STATUS_CANCELLED) {
            $this->restorationNotice = __('This invoice is cancelled or refunded and can no longer be checked out.');
            $this->createdInvoiceId = null;

            return false;
        }
        if (app(UnpaidBookingExpirationService::class)->cancelIfExpired($invoice)) {
            $this->restorationNotice = __('This invoice expired after the 24-hour unpaid payment window.');
            $this->createdInvoiceId = null;

            return false;
        }

        $booking = $invoice->booking;
        $this->createdBookingId = $booking->id;
        $this->createdInvoiceId = $invoice->id;
        $this->createdTrackingNumber = $booking->tracking_number;
        $this->originPortId = $booking->origin_hub_id;
        $this->destinationPortId = $booking->destination_hub_id;
        $this->recipientEmail = $booking->recipient_email;
        $this->recipientPhone = $booking->recipient_phone;
        $this->originLat = $booking->origin_lat !== null ? (float) $booking->origin_lat : null;
        $this->originLng = $booking->origin_lng !== null ? (float) $booking->origin_lng : null;
        $this->destinationLat = $booking->destination_lat !== null ? (float) $booking->destination_lat : null;
        $this->destinationLng = $booking->destination_lng !== null ? (float) $booking->destination_lng : null;
        $this->pickupInstructions = (string) $booking->pickup_instructions;
        $this->originAddress = (string) ($booking->origin_address ?? '');
        $this->destinationAddress = (string) ($booking->destination_address ?? '');
        $this->serviceTier = (string) $booking->service_tier;
        $this->cargoType = (string) $booking->cargo_type;
        $this->hsCode = (string) ($booking->hs_code ?? '');
        $this->declaredValue = (float) $booking->declared_goods_value;
        $this->items = $booking->items->map(fn (OpsCargoItem $item): array => [
            'uid' => Str::uuid()->toString(),
            'item_name' => $item->item_name,
            'package_type' => $item->package_type,
            'quantity' => (int) $item->quantity,
            'weight_kg' => (float) $item->weight_kg,
            'length_cm' => (float) $item->length_cm,
            'width_cm' => (float) $item->width_cm,
            'height_cm' => (float) $item->height_cm,
            'volume_cbm' => (float) $item->volume_cbm,
            'is_dangerous_good' => (bool) $item->is_dangerous_good,
        ])->values()->all() ?: [$this->blankItem()];

        $this->recalculateSummary();
        $this->isCheckoutTerminated = false;
        $this->isPaid = $invoice->payment_status === AdmInvoice::STATUS_PAID_SETTLED;
        if (! $this->isPaid && app(PayGPaymentGatewayService::class)->currentCheckout($invoice) === null) {
            $this->regenerateQris();
        }
        $this->showSuccessModal = $this->isPaid;
        $this->currentStep = 3;

        return true;
    }

    // Lock consignment + multi-leg plan + UNPAID invoice, issue QRIS checkout, and enter Step 3.
    public function proceedToPayment(): void
    {
        if ($this->createdBookingId !== null && $this->createdInvoiceId !== null) {
            $this->currentStep = 3;
            $this->dispatch('wizard-step-changed', step: 3);

            return;
        }

        $this->validateActiveHubSelection();
        $this->validateStepTwoFields();
        $this->recalculateSummary();
        $this->validateRoutingSafety();

        $user = Auth::guard('customer')->user();
        $originHub = Port::findOrFail($this->originPortId);
        $destHub = Port::findOrFail($this->destinationPortId);

        $routingEngine = app(RoutingEngineService::class);
        $plan = $routingEngine->planRoute(
            $originHub, $destHub, $this->serviceTier, $this->cargoType,
            max(0.1, $this->totalWeight), max(0.01, $this->totalVolume),
            $this->originHubDistanceKm, $this->destinationHubDistanceKm, (float) ($this->declaredValue ?: 0)
        );

        $this->validateCustomsScreening($plan['legs']);

        $this->validate([
            'pickupInstructions' => 'nullable|string|max:500',
            'recipientEmail' => 'nullable|email|max:255',
            'recipientPhone' => 'nullable|string|max:50',
            'promoCode' => 'nullable|string|max:32',
        ]);
        $items = array_map(fn (array $item): array => [
            'item_name' => $item['item_name'],
            'hs_code' => $this->hsCode,
            'package_type' => $item['package_type'],
            'quantity' => (int) $item['quantity'],
            'weight_kg' => (float) $item['weight_kg'],
            'length_cm' => (float) ($item['length_cm'] ?? 0),
            'width_cm' => (float) ($item['width_cm'] ?? 0),
            'height_cm' => (float) ($item['height_cm'] ?? 0),
            'volume_cbm' => (float) ($item['volume_cbm'] ?? 0),
            'is_dangerous_good' => ! empty($item['is_dangerous_good']),
        ], $this->items);
        [$createdBooking, $createdInvoice] = app(BookingOrderService::class)->create($user, $originHub, $destHub, $plan, [
            'hs_code' => $this->hsCode,
            'pickup_instructions' => trim($this->pickupInstructions) === '' ? null : trim($this->pickupInstructions),
            'origin_address' => $this->originAddress ?: "{$originHub->city} Terminal Dispatch",
            'origin_lat' => $this->originLat,
            'origin_lng' => $this->originLng,
            'destination_address' => $this->destinationAddress ?: "{$destHub->city} Terminal Hub",
            'destination_lat' => $this->destinationLat,
            'destination_lng' => $this->destinationLng,
            'cargo_type' => $this->cargoType,
            'total_weight_kg' => $this->totalWeight,
            'total_volume_cbm' => $this->totalVolume,
            'declared_goods_value' => $this->declaredValue,
            'currency' => $this->currency,
            'recipient_email' => $this->recipientEmail ?: null,
            'recipient_phone' => $this->recipientPhone ?: null,
        ], $items, $this->transitDays ?: 2, $this->promoCode, $this->applyCreditWallet);

        if ($createdBooking !== null && $createdInvoice !== null) {
            $this->forgetWizardDraft();
            WaNotificationService::notifyBookingCreated($createdBooking, $createdInvoice);
            $this->reviewingCheckout = $this->reviewingPayment = false;
            $this->isCheckoutTerminated = false;
            $this->createdBookingId = $createdBooking->id;
            $this->createdInvoiceId = $createdInvoice->id;
            $this->createdTrackingNumber = $createdBooking->tracking_number;
            $this->isPaid = $createdInvoice->payment_status === AdmInvoice::STATUS_PAID_SETTLED;
            if (! $this->isPaid) {
                $this->regenerateQris();
            }
            $this->showSuccessModal = $this->isPaid;
            $this->currentStep = 3;
            $this->dispatch('wizard-step-changed', step: 3);
        }
    }

    public function pollPaymentStatus(): void
    {
        if (! $this->createdInvoiceId || $this->isPaid || $this->isCheckoutTerminated) {
            return;
        }

        $invoice = AdmInvoice::where('id', $this->createdInvoiceId)
            ->where('user_id', Auth::guard('customer')->id())
            ->with('booking')
            ->first();

        if (! $invoice || in_array($invoice->payment_status, [
            AdmInvoice::STATUS_CANCELLED,
            AdmInvoice::STATUS_REFUNDED,
            AdmInvoice::STATUS_PARTIALLY_REFUNDED,
        ], true) || $invoice->booking?->cargo_status === OpsCargoBooking::STATUS_CANCELLED) {
            $this->isCheckoutTerminated = true;
            $this->addError('payment', __('This invoice has been cancelled or refunded.'));

            return;
        }

        if (app(UnpaidBookingExpirationService::class)->cancelIfExpired($invoice)) {
            $this->isCheckoutTerminated = true;
            $this->addError('payment', __('This invoice expired after the 24-hour payment window.'));

            return;
        }

        if ($invoice->payment_status === AdmInvoice::STATUS_PAID_SETTLED) {
            $this->markCheckoutPaid();
        }
    }

    public function regenerateQris(): void
    {
        if (! $this->createdInvoiceId || $this->isPaid || $this->isCheckoutTerminated) {
            return;
        }

        $user = Auth::guard('customer')->user();
        $invoice = AdmInvoice::where('id', $this->createdInvoiceId)->where('user_id', $user->id)->firstOrFail();

        if ($invoice->payment_status === AdmInvoice::STATUS_PAID_SETTLED) {
            $this->markCheckoutPaid();

            return;
        }

        if (in_array($invoice->payment_status, [
            AdmInvoice::STATUS_CANCELLED,
            AdmInvoice::STATUS_REFUNDED,
            AdmInvoice::STATUS_PARTIALLY_REFUNDED,
        ], true) || app(UnpaidBookingExpirationService::class)->cancelIfExpired($invoice)) {
            $this->isCheckoutTerminated = true;
            $this->addError('payment', __('This invoice is no longer eligible for QRIS payment.'));

            return;
        }

        $this->resetErrorBag('payment');
        try {
            app(PayGPaymentGatewayService::class)->regenerateCheckout($invoice, $user);
        } catch (Throwable $exception) {
            report($exception);
            $this->pollPaymentStatus();
            if (! $this->isPaid && ! $this->isCheckoutTerminated) {
                $this->addError('payment', __('booking.regenerate_qris_failed'));
            }
        }
    }

    // Discard an uncommitted UNPAID Step 3 booking so editing items leaves zero orphan invoices.
    public function cancelAndEditConsignment(): void
    {
        if (! $this->createdBookingId || ! $this->createdInvoiceId) {
            $this->currentStep = 2;

            return;
        }

        $userId = Auth::guard('customer')->id();

        DB::transaction(function () use ($userId): void {
            $invoice = AdmInvoice::where('id', $this->createdInvoiceId)->where('user_id', $userId)->lockForUpdate()->first();
            $booking = OpsCargoBooking::where('id', $this->createdBookingId)->where('shipper_id', $userId)->lockForUpdate()->first();

            if ($invoice && $invoice->payment_status === AdmInvoice::STATUS_PAID_SETTLED) {
                $this->markCheckoutPaid();

                return;
            }

            if ($invoice && in_array($invoice->payment_status, [
                AdmInvoice::STATUS_REFUNDED,
                AdmInvoice::STATUS_PARTIALLY_REFUNDED,
            ], true)) {
                $this->isCheckoutTerminated = true;
                $this->addError('payment', __('Refunded invoices cannot be edited or deleted.'));

                return;
            }

            if ($invoice && $invoice->payment_status === AdmInvoice::STATUS_CANCELLED) {
                $this->reset('createdBookingId', 'createdInvoiceId', 'createdTrackingNumber', 'isPaid', 'isCheckoutTerminated', 'showSuccessModal');
                $this->currentStep = 2;

                return;
            }

            if ($invoice) {
                if (in_array($invoice->payment_status, [
                    AdmInvoice::STATUS_UNPAID,
                    AdmInvoice::STATUS_OVERDUE,
                    AdmInvoice::STATUS_PARTIALLY_PAID,
                ], true)) {
                    app(PromoCheckoutService::class)->release($invoice);
                }
                app(DiscardedQrisCheckouts::class)->retain($invoice);
                PaymentTransaction::where('invoice_id', $invoice->id)->delete();
                $invoice->delete();
            }

            if ($booking && $booking->cargo_status === 'BOOKED') {
                foreach ([OpsTrackingEvent::class, OpsCargoItem::class, OpsShipmentLeg::class] as $childModel) {
                    $childModel::where('cargo_booking_id', $booking->id)->delete();
                }
                $booking->delete();
            }

            $this->reset('createdBookingId', 'createdInvoiceId', 'createdTrackingNumber', 'isPaid', 'isCheckoutTerminated', 'showSuccessModal');
            $this->currentStep = 2;
        });

        $this->dispatch('wizard-step-changed', step: $this->currentStep);
    }

    private function markCheckoutPaid(): void
    {
        $this->isPaid = true;
        $this->showSuccessModal = true;
    }
}
