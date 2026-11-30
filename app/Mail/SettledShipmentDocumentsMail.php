<?php

namespace App\Mail;

use App\Modules\Shared\Models\AdmInvoice;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SettledShipmentDocumentsMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public AdmInvoice $invoice,
        public string $invoicePdfBinary,
        public string $labelPdfBinary,
    ) {}

    public function envelope(): Envelope
    {
        $tracking = $this->invoice->booking?->tracking_number ?? $this->invoice->invoice_number;

        return new Envelope(
            subject: __('FastCargo Shipment Documents & A6 QR Label - :tracking', ['tracking' => $tracking]),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.settled-shipment-documents',
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        $tracking = $this->invoice->booking?->tracking_number ?? 'WAYBILL';

        return [
            Attachment::fromData(fn () => $this->invoicePdfBinary, "FastCargo-Invoice-{$this->invoice->invoice_number}.pdf")
                ->withMime('application/pdf'),
            Attachment::fromData(fn () => $this->labelPdfBinary, "FastCargo-Label-{$tracking}.pdf")
                ->withMime('application/pdf'),
        ];
    }
}
