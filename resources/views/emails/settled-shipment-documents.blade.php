<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <title>FastCargo Shipment Documents</title>
</head>
<body style="font-family: Arial, sans-serif; color: #0f172a; line-height: 1.5; padding: 20px;">
  <h2 style="color: #0284c7; margin-bottom: 8px;">FastCargo Payment Settled &amp; Shipment Documents</h2>
  <p>Hello {{ $invoice->user?->name ?? 'Customer' }},</p>
  <p>
    Your payment for invoice <strong>{{ $invoice->invoice_number }}</strong>
    @if($invoice->booking)
      (Waybill: <strong>{{ $invoice->booking->tracking_number }}</strong>)
    @endif
    has been settled and secured in the FastCargo Escrow Ledger.
  </p>
  <p>Attached to this email are your official PDF documents:</p>
  <ul>
    <li><strong>Commercial Invoice</strong> ({{ $invoice->invoice_number }})</li>
    <li><strong>A6 QR Cargo Shipping Label</strong> (ready to print &amp; affix to cargo)</li>
  </ul>
  @if($invoice->booking)
    <p>
      Live tracking: <a href="{{ rtrim((string) config('app.portal_urls.landing', 'http://fastcargo.local:8080'), '/') }}/track/{{ $invoice->booking->tracking_number }}">{{ $invoice->booking->tracking_number }}</a>
    </p>
  @endif
  <p style="font-size: 12px; color: #64748b;">FastCargo ASEAN Freight &amp; Multi-Modal Logistics Operating System</p>
</body>
</html>

