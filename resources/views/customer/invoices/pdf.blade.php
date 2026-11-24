<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <title>FastCargo Invoice - {{ $invoice->invoice_number }}</title>
  <style>
    body { font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; font-size: 12px; color: #333; line-height: 1.4; padding: 20px; }
    .header { width: 100%; border-bottom: 2px solid #224abe; padding-bottom: 15px; margin-bottom: 20px; }
    .title { font-size: 22px; font-weight: bold; color: #224abe; margin: 0; }
    .subtitle { font-size: 11px; color: #666; margin-top: 3px; }
    .meta-table { width: 100%; margin-bottom: 25px; }
    .meta-table td { vertical-align: top; width: 50%; }
    .label { font-size: 10px; font-weight: bold; text-transform: uppercase; color: #777; margin-bottom: 4px; }
    .value { font-size: 13px; font-weight: bold; color: #111; }
    .items-table { width: 100%; border-collapse: collapse; margin-bottom: 25px; }
    .items-table th { background: #f4f6fa; border: 1px solid #ddd; padding: 8px 10px; font-size: 11px; text-transform: uppercase; text-align: left; }
    .items-table td { border: 1px solid #ddd; padding: 8px 10px; font-size: 11px; }
    .items-table .text-right { text-align: right; }
    .items-table .text-center { text-align: center; }
    .total-box { float: right; width: 45%; margin-top: 10px; }
    .total-table { width: 100%; border-collapse: collapse; }
    .total-table td { padding: 6px 10px; font-size: 12px; }
    .grand-total { background: #224abe; color: #fff; font-size: 14px; font-weight: bold; }
    .footer { clear: both; margin-top: 50px; padding-top: 15px; border-top: 1px solid #eee; font-size: 10px; color: #888; text-align: center; }
    .stamp { display: inline-block; padding: 6px 14px; border: 2px solid; border-radius: 4px; font-weight: bold; text-transform: uppercase; font-size: 11px; }
    .stamp-paid { color: #198754; border-color: #198754; }
    .stamp-unpaid { color: #d63384; border-color: #d63384; }
  </style>
</head>
<body>

  <table class="header">
    <tr>
      <td>
        <div class="title">FastCargo Enterprise</div>
        <div class="subtitle">ASEAN Cross-Border Freight &amp; Multi-Modal Logistics Operating System</div>
        <div style="font-size: 10px; color: #666; margin-top: 4px;">Menara Astra Lt. 32, Jl. Jend. Sudirman Kav. 5-6, Jakarta 10220, Indonesia</div>
      </td>
      <td style="text-align: right; vertical-align: top;">
        <div class="value" style="font-size: 16px; color: #224abe;">{{ $invoice->invoice_number }}</div>
        <div style="margin-top: 8px;">
          @if($invoice->payment_status === 'PAID_SETTLED')
            <span class="stamp stamp-paid">PAID &amp; SETTLED</span>
          @elseif($invoice->payment_status === 'REFUNDED')
            <span class="stamp" style="color: #0284c7; border-color: #0284c7;">REFUNDED</span>
          @elseif($invoice->payment_status === 'PARTIALLY_REFUNDED')
            <span class="stamp" style="color: #224abe; border-color: #224abe;">PARTIALLY REFUNDED</span>
          @elseif($invoice->payment_status === 'CANCELLED')
            <span class="stamp stamp-unpaid">CANCELLED</span>
          @else
            <span class="stamp stamp-unpaid">UNPAID / OUTSTANDING</span>
          @endif
        </div>
      </td>
    </tr>
  </table>

  <table class="meta-table">
    @php
      $shipper = $invoice->user ?? $invoice->booking?->shipper;
      $shipperAddress = $shipper?->addresses?->first();
    @endphp
    <tr>
      <td>
        <div class="label">Billed To (Shipper)</div>
        <div class="value">{{ $shipper?->name ?? 'Shipper' }}</div>
        @if($shipper?->email)
          <div style="margin-top: 4px;">Email: {{ $shipper->email }}</div>
        @endif
        @if($shipper?->phone)
          <div style="margin-top: 2px;">Phone: {{ $shipper->phone }}</div>
        @endif
        @if($shipperAddress)
          <div style="margin-top: 2px;">{{ collect([$shipperAddress->street, $shipperAddress->city, $shipperAddress->country])->filter()->implode(', ') }}</div>
        @endif
      </td>
      <td>
        <div class="label">Invoice Specifications</div>
        <div><strong>Issue Date:</strong> {{ $invoice->created_at->format('d F Y') }}</div>
        <div><strong>Payment Due Date:</strong> {{ \Carbon\Carbon::parse($invoice->due_date)->format('d F Y') }}</div>
        @if($invoice->booking)
          @php
            $pdfOriginId = app(\App\Modules\Shared\Services\CountryDirectoryService::class)->formatHubLabel($invoice->booking->originHub ?? $invoice->booking->route?->originPort) ?: '—';
            $pdfDestId = app(\App\Modules\Shared\Services\CountryDirectoryService::class)->formatHubLabel($invoice->booking->destinationHub ?? $invoice->booking->route?->destinationPort) ?: '—';
            $pdfMode = $invoice->booking->route?->transport_mode ?? ($invoice->booking->service_tier === 'EXPRESS' ? 'AIR / EXPRESS' : 'MULTI-LEG');
          @endphp
          <div style="margin-top: 4px;"><strong>Tracking Consignment:</strong> {{ $invoice->booking->tracking_number }}</div>
          <div><strong>Corridor:</strong> {{ $pdfOriginId }} &rarr; {{ $pdfDestId }} ({{ $pdfMode }})</div>
          @if ($invoice->booking->total_distance_km !== null)
            <div><strong>{{ __('booking.total_distance', ['km' => number_format((float) $invoice->booking->total_distance_km, 2)]) }}</strong></div>
            @foreach ($invoice->booking->shipmentLegs as $leg)
              @if ($leg->distance_km !== null)
                <div>{{ $leg->sequence_order }}. {{ str_replace('_', ' ', $leg->leg_type) }} · {{ number_format((float) $leg->distance_km, 2) }} km</div>
              @endif
            @endforeach
          @endif
          <div><strong>Total Load:</strong> {{ number_format($invoice->booking->total_weight_kg, 1) }} KG / {{ number_format($invoice->booking->total_volume_cbm, 3) }} CBM</div>
        @endif
      </td>
    </tr>
  </table>

  <table class="items-table">
    <thead>
      <tr>
        <th style="width: 50%;">Description</th>
        <th class="text-center" style="width: 15%;">Type</th>
        <th class="text-center" style="width: 15%;">Unit / Qty</th>
        <th class="text-right" style="width: 20%;">Amount (IDR)</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td>
          <strong>Corridor Cross-Border Freight</strong><br>
          <span style="color: #666; font-size: 10px;">Primary line haulage &amp; container space booking</span>
        </td>
        <td class="text-center">Line Haul</td>
        <td class="text-center">1 Consignment</td>
        <td class="text-right">{{ number_format($invoice->total_invoice_amount * 0.75, 2, ',', '.') }}</td>
      </tr>
      <tr>
        <td>
          <strong>Terminal Handling Charges (THC) &amp; Port Dues</strong><br>
          <span style="color: #666; font-size: 10px;">Quay crane moves, storage, and port entrance clearance</span>
        </td>
        <td class="text-center">Terminal Dues</td>
        <td class="text-center">1 Unit</td>
        <td class="text-right">{{ number_format($invoice->total_invoice_amount * 0.15, 2, ',', '.') }}</td>
      </tr>
      <tr>
        <td>
          <strong>Customs Clearance Pre-Filing &amp; Marine Cargo Indemnity</strong><br>
          <span style="color: #666; font-size: 10px;">ASEAN Single Window e-customs and 0.2% cargo insurance</span>
        </td>
        <td class="text-center">Statutory</td>
        <td class="text-center">1 Policy</td>
        <td class="text-right">{{ number_format($invoice->total_invoice_amount * 0.10, 2, ',', '.') }}</td>
      </tr>
    </tbody>
  </table>

  <div class="total-box">
    <table class="total-table">
      <tr>
        <td><strong>Subtotal:</strong></td>
        <td class="text-right">IDR {{ number_format($invoice->total_invoice_amount, 2, ',', '.') }}</td>
      </tr>
      <tr>
        <td><strong>VAT / PPN (0% Export Freight):</strong></td>
        <td class="text-right">IDR 0,00</td>
      </tr>
      <tr class="grand-total">
        <td style="color: #fff; padding: 8px 10px;">TOTAL PAYABLE:</td>
        <td class="text-right" style="color: #fff; padding: 8px 10px;">IDR {{ number_format($invoice->total_invoice_amount, 2, ',', '.') }}</td>
      </tr>
      @if($invoice->refunded_at || $invoice->refund_transaction_ref)
        @php
          $pdfRefundAmount = (float) ($invoice->refunded_amount ?? 0);
          $pdfDemurrage = (float) ($invoice->booking?->escrowLedger?->demurrage_amount ?? max(0.0, round((float) $invoice->total_invoice_amount - $pdfRefundAmount, 2)));
        @endphp
        @if($invoice->payment_status === 'PARTIALLY_REFUNDED' && $pdfDemurrage > 0)
          <tr>
            <td><strong>Hub Demurrage Settlement:</strong></td>
            <td class="text-right">IDR {{ number_format($pdfDemurrage, 2, ',', '.') }}</td>
          </tr>
        @endif
        <tr>
          <td><strong>Refunded ({{ $invoice->refund_transaction_ref ?? 'ESCROW' }}):</strong></td>
          <td class="text-right" style="color: #0284c7;">- IDR {{ number_format($pdfRefundAmount, 2, ',', '.') }}</td>
        </tr>
      @endif
    </table>
  </div>

  <div style="clear: both;"></div>

  <div class="footer">
    <p>This is a computer-generated tax and freight invoice. No physical signature is required under electronic commerce regulations.<br>
    All transactions are recorded immutably under FastCargo Governance Ledger. Inquiry: {{ config('app.billing_email', 'billing@example.com') }}</p>
  </div>

</body>
</html>
