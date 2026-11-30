<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <title>{{ __('FastCargo Shipment Documents') }}</title>
</head>
<body style="font-family: Arial, sans-serif; color: #0f172a; line-height: 1.5; padding: 20px;">
  <h2 style="color: #0284c7; margin-bottom: 8px;">{{ __('FastCargo Payment Settled & Shipment Documents') }}</h2>
  <p>{{ __('Hello :name,', ['name' => $invoice->user?->name ?? __('Customer')]) }}</p>
  <p>
    {{ __('Your payment for invoice') }} <strong>{{ $invoice->invoice_number }}</strong>
    @if($invoice->booking)
      ({{ __('Waybill:') }} <strong>{{ $invoice->booking->tracking_number }}</strong>)
    @endif
    {{ __('has been settled and secured in the FastCargo Escrow Ledger.') }}
  </p>
  <p>{{ __('Attached to this email are your official PDF documents:') }}</p>
  <ul>
    <li><strong>{{ __('Commercial Invoice') }}</strong> ({{ $invoice->invoice_number }})</li>
    <li><strong>{{ __('A6 QR Cargo Shipping Label') }}</strong> ({{ __('ready to print & affix to cargo') }})</li>
  </ul>
  @if($invoice->booking)
    <p>
      {{ __('Live tracking:') }} <a href="{{ rtrim((string) config('app.portal_urls.landing', 'http://fastcargo.local:8080'), '/') }}/track/{{ $invoice->booking->tracking_number }}">{{ $invoice->booking->tracking_number }}</a>
    </p>
  @endif
  <p style="font-size: 12px; color: #64748b;">{{ __('FastCargo World Freight & Multi-Modal Logistics Operating System') }}</p>
</body>
</html>

