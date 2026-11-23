<?php

namespace App\Jobs;

use App\Mail\SettledShipmentDocumentsMail;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Services\Documents\ShipmentDocumentGenerator;
use App\Modules\Shared\WhatsApp\WaGatewayClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendSettledShipmentDocumentsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(
        public string $invoiceId
    ) {}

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

        $prefs = is_array($recipient->notification_preferences ?? null) ? $recipient->notification_preferences : [];
        $sendEmail = (bool) ($prefs['email'] ?? true);
        $sendWhatsapp = (bool) ($prefs['whatsapp'] ?? true);

        $invoicePdf = $generator->renderCommercialInvoicePdf($invoice);
        $labelPdf = $generator->renderShippingLabelPdf($invoice->booking);

        if ($sendEmail && is_string($recipient->email) && trim($recipient->email) !== '') {
            try {
                Mail::to($recipient->email)->send(new SettledShipmentDocumentsMail($invoice, $invoicePdf, $labelPdf));
            } catch (Throwable $e) {
                Log::warning('Failed sending settled shipment documents email', [
                    'invoice_id' => $invoice->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($sendWhatsapp && is_string($recipient->phone) && trim($recipient->phone) !== '') {
            $customerPortal = rtrim((string) config('app.portal_urls.customer', 'http://customer.fastcargo.local:8080'), '/');
            $invoiceUrl = "{$customerPortal}/invoices/{$invoice->id}/pdf";
            $labelUrl = "{$customerPortal}/bookings/{$invoice->booking->id}/label";

            $waText = "*[FastCargo Shipment Documents Ready]*\n"
                ."Waybill: *{$invoice->booking->tracking_number}*\n"
                ."Invoice PDF: {$invoiceUrl}\n"
                ."A6 QR Shipping Label: {$labelUrl}";

            $normalizedPhone = WaGatewayClient::normalizePhone($recipient->phone);
            if (strlen($normalizedPhone) >= 8) {
                SendWhatsAppNotification::dispatch($normalizedPhone, $waText, 'settled_documents');
            }
        }
    }
}
