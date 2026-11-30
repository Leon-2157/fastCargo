<?php

namespace App\Modules\Shared\Services\PayG;

use App\Jobs\SendSettledShipmentDocumentsJob;
use App\Jobs\SendWhatsAppNotification;
use App\Modules\Operator\Services\LegExecutionService;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use App\Notifications\ShipmentStatusNotification;
use Illuminate\Support\Facades\DB;

class SettlementNotifier
{
    public function notifySettled(AdmInvoice $invoice, PaymentTransaction $transaction): void
    {
        if ($invoice->booking) {
            WaNotificationService::notifyCountryPreAlert($invoice->booking);
            $bookingForChain = $invoice->booking;
            DB::afterCommit(function () use ($bookingForChain, $invoice): void {
                app(LegExecutionService::class)->notifyBookingReadyForDispatch($bookingForChain);
                SendSettledShipmentDocumentsJob::dispatchForInvoice($invoice);
            });
        }

        $payer = User::find($transaction->payer_user_id);
        if (! $payer) {
            return;
        }

        $trackingNo = $invoice->booking?->tracking_number ?? $invoice->invoice_number;
        $trackUrl = $invoice->booking
            ? route('customer.bookings.show', $invoice->booking->id, false)
            : route('customer.invoices.show', $invoice->id, false);

        try {
            $payer->notify(new ShipmentStatusNotification(
                $trackingNo,
                'PAID_SETTLED',
                __('Payment Confirmed & Escrow Active', [], $payer->locale),
                __('Invoice :invoice settled.', ['invoice' => $invoice->invoice_number], $payer->locale),
                $trackUrl
            ));
        } catch (\Throwable) {
        }

        if (! empty($payer->phone) && $payer->notificationChannelEnabled('whatsapp')) {
            $channelLabel = $transaction->payment_channel ?? 'QRIS';
            $waMsg = "*[FastCargo Payment Settlement]*\n\n"
                ."Hello {$payer->name},\n"
                .'Your payment of *IDR '.number_format((float) $transaction->amount, 0, ',', '.').'* '
                ."via *PayG ({$channelLabel})* for invoice *#{$invoice->invoice_number}* has been confirmed!\n\n"
                ."Funds are securely held in the FastCargo ASEAN Escrow Ledger and will be released to the operating hub across shipment milestones.\n\n"
                .'Track shipment: '.url('/track/'.($invoice->booking?->tracking_number ?? ''));

            SendWhatsAppNotification::dispatch($payer->phone, $waMsg, 'payment_settlement');
        }
    }
}
