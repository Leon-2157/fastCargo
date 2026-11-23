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
use App\Modules\Shared\Services\PayGPaymentGatewayService;
use App\Modules\Shared\Services\PromoCheckoutService;
use App\Modules\Shared\Services\RoutingEngineService;
use App\Modules\Shared\Services\UnpaidBookingExpirationService;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait HandlesQrisCheckout
{
    public ?string $promoCode = null;

    public bool $applyCreditWallet = false;

    public bool $reviewingPayment = false;

    public function openPaymentReview(): void
    {
        $this->validate(['recipientEmail' => 'nullable|email|max:255', 'recipientPhone' => 'nullable|string|max:50']);
        $this->reviewingPayment = true;
        $this->dispatch('wizard-step-changed', step: 4);
    }

    public function returnToCustomsReview(): void
    {
        $this->reviewingPayment = false;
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
        if (app(UnpaidBookingExpirationService::class)->cancelIfExpired($invoice)) {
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
        $this->isPaid = $invoice->payment_status === AdmInvoice::STATUS_PAID_SETTLED;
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
            WaNotificationService::notifyBookingCreated($createdBooking, $createdInvoice);
            if ($createdInvoice->payment_status !== AdmInvoice::STATUS_PAID_SETTLED) {
                app(PayGPaymentGatewayService::class)->resolveOrGenerateCheckout($createdInvoice, $user);
            }

            $this->reviewingCheckout = $this->reviewingPayment = false;
            $this->createdBookingId = $createdBooking->id;
            $this->createdInvoiceId = $createdInvoice->id;
            $this->createdTrackingNumber = $createdBooking->tracking_number;
            $this->isPaid = $createdInvoice->payment_status === AdmInvoice::STATUS_PAID_SETTLED;
            $this->showSuccessModal = $this->isPaid;
            $this->currentStep = 3;
            $this->dispatch('wizard-step-changed', step: 3);
        }
    }

    public function pollPaymentStatus(): void
    {
        if (! $this->createdInvoiceId || $this->isPaid) {
            return;
        }

        $invoice = AdmInvoice::where('id', $this->createdInvoiceId)->where('user_id', Auth::guard('customer')->id())->first();
        if ($invoice && $invoice->payment_status === AdmInvoice::STATUS_PAID_SETTLED) {
            $this->markCheckoutPaid();
        }
    }

    public function regenerateQris(): void
    {
        if (! $this->createdInvoiceId || $this->isPaid) {
            return;
        }

        $user = Auth::guard('customer')->user();
        $invoice = AdmInvoice::where('id', $this->createdInvoiceId)->where('user_id', $user->id)->firstOrFail();

        if ($invoice->payment_status === AdmInvoice::STATUS_PAID_SETTLED) {
            $this->markCheckoutPaid();

            return;
        }

        app(PayGPaymentGatewayService::class)->regenerateCheckout($invoice, $user);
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

            if ($invoice) {
                if ($invoice->payment_status === AdmInvoice::STATUS_UNPAID) {
                    app(PromoCheckoutService::class)->release($invoice);
                }
                PaymentTransaction::where('invoice_id', $invoice->id)->delete();
                $invoice->delete();
            }

            if ($booking && $booking->cargo_status === 'BOOKED') {
                foreach ([OpsTrackingEvent::class, OpsCargoItem::class, OpsShipmentLeg::class] as $childModel) {
                    $childModel::where('cargo_booking_id', $booking->id)->delete();
                }
                $booking->delete();
            }

            $this->reset('createdBookingId', 'createdInvoiceId', 'createdTrackingNumber', 'isPaid', 'showSuccessModal');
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
