<?php

namespace App\Modules\Shared\Services\Documents;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Services\LandedCostEstimatorService;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;

class ShipmentDocumentGenerator
{
    public function renderCommercialInvoicePdf(AdmInvoice $invoice): string
    {
        $invoice->loadMissing([
            'user.addresses',
            'booking.shipper',
            'booking.originHub',
            'booking.destinationHub',
            'booking.route.originPort',
            'booking.route.destinationPort',
            'booking.shipmentLegs.fromHub',
            'booking.shipmentLegs.toHub',
            'booking.items',
            'booking.escrowLedger',
        ]);

        return Pdf::loadView('pdf.commercial-invoice', [
            'invoice' => $invoice,
            'landedCost' => $invoice->booking ? app(LandedCostEstimatorService::class)->forBooking($invoice->booking) : null,
        ])->setPaper('a4', 'portrait')->output();
    }

    public function renderShippingLabelPdf(OpsCargoBooking $booking): string
    {
        $booking->loadMissing([
            'shipper',
            'originHub',
            'destinationHub',
            'route.originPort',
            'route.destinationPort',
            'items',
            'shipmentLegs',
        ]);

        $landingUrl = rtrim((string) config('app.portal_urls.landing', 'http://fastcargo.local:8080'), '/');
        $trackUrl = "{$landingUrl}/track/{$booking->tracking_number}";
        $qrDataUri = $this->buildQrDataUri($trackUrl, 160);

        return Pdf::loadView('pdf.shipping-label-a6', [
            'booking' => $booking,
            'trackUrl' => $trackUrl,
            'qrDataUri' => $qrDataUri,
        ])->setPaper([0, 0, 297.64, 419.53], 'portrait')->output();
    }

    public function commercialInvoiceFilename(AdmInvoice $invoice): string
    {
        return "FastCargo-Invoice-{$invoice->invoice_number}.pdf";
    }

    public function shippingLabelFilename(OpsCargoBooking $booking): string
    {
        return "FastCargo-Label-{$booking->tracking_number}.pdf";
    }

    public function buildQrDataUri(string $content, int $size = 160): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd)))
            ->writeString($content);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
