<?php

namespace App\Modules\Shared\Services;

use App\Jobs\SendSettledShipmentDocumentsJob;
use App\Modules\Operator\Services\LegExecutionService;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use Illuminate\Support\Facades\DB;

class CustomsDocumentCheckout
{
    public function __construct(private CustomsDocumentPrerequisite $documents) {}

    public function open(AdmInvoice $invoice, User $customer, bool $regenerate = false): ?array
    {
        return app(PayGPaymentGatewayService::class)->checkoutWithPreparation($customer, $regenerate, function () use ($invoice, $customer): ?AdmInvoice {
            // Serialize issuance with document uploads and reviews, which also lock the booking.
            $booking = $invoice->cargo_booking_id ? OpsCargoBooking::lockForUpdate()->findOrFail($invoice->cargo_booking_id) : null;
            $locked = AdmInvoice::where('user_id', $customer->id)->lockForUpdate()->findOrFail($invoice->id);
            if (! in_array($locked->payment_status, AdmInvoice::OUTSTANDING, true)
                || $booking?->cargo_status === OpsCargoBooking::STATUS_CANCELLED) {
                return null;
            }

            $this->documents->assertReady($booking);
            if ($locked->awaiting_customs_review) {
                // A policy change can remove the requirement without another review event.
                $locked->update(['awaiting_customs_review' => false, 'payment_window_started_at' => now()]);
                $invoice->setRawAttributes($locked->getAttributes(), true);
            }
            if ($booking && (float) $locked->total_invoice_amount <= 0) {
                $this->settleCoveredInvoice($booking, $locked);
                $invoice->setRawAttributes($locked->getAttributes(), true);

                return null;
            }

            return $locked;
        });
    }

    // Caller holds the booking lock (or created it in this transaction).
    public function settleCoveredInvoice(OpsCargoBooking $booking, AdmInvoice $invoice): void
    {
        $this->documents->assertReady($booking);
        $invoice->update(['payment_status' => AdmInvoice::STATUS_PAID_SETTLED, 'paid_at' => now()]);
        app(EscrowSettlementService::class)->fundEscrowFromPaidInvoice($invoice);
        DB::afterCommit(function () use ($booking, $invoice): void {
            WaNotificationService::notifyCountryPreAlert($booking);
            app(LegExecutionService::class)->notifyBookingReadyForDispatch($booking);
            SendSettledShipmentDocumentsJob::dispatchForInvoice($invoice);
        });
    }
}
