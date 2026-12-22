<?php

namespace App\Modules\Customer\Livewire\Concerns;

use App\Modules\Customer\Services\BookingCancellation;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsCargoItem;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Services\PayG\DiscardedQrisCheckouts;
use App\Modules\Shared\Services\PromoCheckoutService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

trait CancelsWizardCheckout
{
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

            if ($booking?->customsDocuments()->exists()) {
                // A submitted booking has document history to retain; cancel rather than deleting it.
                if ($error = app(BookingCancellation::class)->cancel(Auth::guard('customer')->user(), $booking->id)) {
                    $this->addError('payment', $error);

                    return;
                }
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
}
