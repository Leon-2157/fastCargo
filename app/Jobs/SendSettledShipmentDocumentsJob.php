<?php

namespace App\Jobs;

use App\Mail\SettledShipmentDocumentsMail;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Services\Documents\ShipmentDocumentGenerator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

class SendSettledShipmentDocumentsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(
        public string $invoiceId
    ) {}

    public static function dispatchForInvoice(AdmInvoice $invoice): void
    {
        $invoice->load('user', 'booking.shipper');
        $recipient = $invoice->user ?? $invoice->booking?->shipper;
        if ($recipient && $invoice->booking && $recipient->notificationChannelEnabled('whatsapp') && $recipient->phone) {
            $customerPortal = rtrim((string) config('app.portal_urls.customer'), '/');
            $message = "*[FastCargo Shipment Documents Ready]*\n"
                ."Waybill: {$invoice->booking->tracking_number}\n"
                ."Invoice PDF: {$customerPortal}/invoices/{$invoice->id}/pdf\n"
                ."A6 QR Shipping Label: {$customerPortal}/bookings/{$invoice->booking->id}/label";
            SendWhatsAppNotification::dispatch($recipient->phone, $message, 'settled_documents');
        }
        static::dispatch($invoice->id);
    }

    public function handle(ShipmentDocumentGenerator $generator): void
    {
        $invoice = AdmInvoice::with([
            'user.addresses',
            'booking.shipper',
            'booking.originHub',
            'booking.destinationHub',
            'booking.shipmentLegs',
            'booking.items',
            'booking.escrowLedger',
        ])->find($this->invoiceId);

        if (! $invoice || $invoice->payment_status !== AdmInvoice::STATUS_PAID_SETTLED || ! $invoice->booking) {
            return;
        }

        $recipient = $invoice->user ?? $invoice->booking->shipper;
        if (! $recipient) {
            return;
        }

        if (! $recipient->notificationChannelEnabled('email') || blank($recipient->email)) {
            return;
        }

        $invoicePdf = $generator->renderCommercialInvoicePdf($invoice);
        $labelPdf = $generator->renderShippingLabelPdf($invoice->booking);
        Mail::to($recipient->email)->send(new SettledShipmentDocumentsMail($invoice, $invoicePdf, $labelPdf));
    }
}
