<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <title>{{ __('FastCargo Commercial Invoice') }} - {{ $invoice->invoice_number }}</title>
  <style>
    body { font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; font-size: 11px; color: #1e293b; line-height: 1.4; padding: 18px; }
    .header { width: 100%; border-bottom: 2px solid #0284c7; padding-bottom: 12px; margin-bottom: 16px; }
    .title { font-size: 20px; font-weight: bold; color: #0f172a; margin: 0; }
    .subtitle { font-size: 10px; color: #475569; margin-top: 2px; }
    .meta-table { width: 100%; margin-bottom: 16px; border-collapse: collapse; }
    .meta-table td { vertical-align: top; width: 50%; padding-right: 10px; }
    .label { font-size: 9px; font-weight: bold; text-transform: uppercase; color: #64748b; margin-bottom: 3px; }
    .value { font-size: 12px; font-weight: bold; color: #0f172a; }
    .items-table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
    .items-table th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px 8px; font-size: 10px; text-transform: uppercase; text-align: left; }
    .items-table td { border: 1px solid #cbd5e1; padding: 6px 8px; font-size: 10px; }
    .text-right { text-align: right; }
    .text-center { text-align: center; }
    .total-box { float: right; width: 48%; margin-top: 6px; }
    .total-table { width: 100%; border-collapse: collapse; }
    .total-table td { padding: 5px 8px; font-size: 11px; border-bottom: 1px solid #e2e8f0; }
    .grand-total { background: #0f172a; color: #ffffff; font-size: 12px; font-weight: bold; }
    .stamp { display: inline-block; padding: 4px 10px; border: 2px solid; border-radius: 4px; font-weight: bold; text-transform: uppercase; font-size: 10px; }
    .stamp-paid { color: #059669; border-color: #059669; }
    .stamp-unpaid { color: #e11d48; border-color: #e11d48; }
    .escrow-box { border: 1px solid #cbd5e1; background: #f8fafc; padding: 8px 10px; margin-bottom: 14px; font-size: 10px; }
    .footer { clear: both; margin-top: 32px; padding-top: 10px; border-top: 1px solid #e2e8f0; font-size: 9px; color: #64748b; text-align: center; }
  </style>
</head>
<body>
  @php
    $directory = app(\App\Modules\Shared\Services\CountryDirectoryService::class);
    $tz = app(\App\Modules\Shared\Services\UserTimezoneService::class);
    $shipper = $invoice->user ?? $invoice->booking?->shipper;
    $shipperAddress = $shipper?->addresses?->first();
    $booking = $invoice->booking;
    $legs = $booking?->shipmentLegs ?? collect();
    $netPayable = (float) $invoice->total_invoice_amount;
    $promoDiscount = (float) ($invoice->promo_discount_idr ?? 0);
    $creditUsed = (float) ($invoice->credit_used_idr ?? 0);
    $rounding = (float) ($invoice->rounding_adjustment_idr ?? 0);
    $grossTotal = round($netPayable + $promoDiscount + $creditUsed - $rounding, 2);
    $legsTotal = (float) $legs->sum('leg_fee_idr');
    $ancillary = $legs->isNotEmpty() ? max(0.0, round($grossTotal - $legsTotal, 2)) : 0.0;
    $origHub = $booking?->originHub ?? $booking?->route?->originPort;
    $destHub = $booking?->destinationHub ?? $booking?->route?->destinationPort;
    $origLabel = $directory->formatHubLabel($origHub) ?: ($origHub?->name ?? '-');
    $destLabel = $directory->formatHubLabel($destHub) ?: ($destHub?->name ?? '-');
    $displayCurrency = strtoupper((string) ($invoice->currency_code ?? $invoice->currency ?? 'IDR'));
    $rateSnapshot = (float) ($invoice->exchange_rate_snapshot ?? 1);
    $displayAmount = $invoice->display_amount !== null ? (float) $invoice->display_amount : $netPayable;
    $escrowStatus = $booking?->escrowLedger?->escrow_status ?? ($invoice->payment_status === 'PAID_SETTLED' ? 'HELD_IN_ESCROW' : 'AWAITING_PAYMENT');
  @endphp

  <table class="header">
    <tr>
      <td>
        <div class="title">{{ __('FastCargo Commercial Invoice') }}</div>
        <div class="subtitle">{{ __('World Cross-Border Freight & Multi-Modal Logistics Operating System') }}</div>
        <div style="font-size: 9px; color: #64748b; margin-top: 3px;">{{ config('app.billing_address', 'Jakarta, Indonesia') }}</div>
      </td>
      <td style="text-align: right; vertical-align: top;">
        <div class="value" style="font-size: 14px; color: #0284c7;">{{ $invoice->invoice_number }}</div>
        <div style="margin-top: 6px;">
          @if($invoice->payment_status === 'PAID_SETTLED')
            <span class="stamp stamp-paid">{{ __('PAID & SETTLED') }}</span>
          @elseif($invoice->isRefundedOrPartial())
            <span class="stamp" style="color: #0284c7; border-color: #0284c7;">{{ __('refund.status.' . $invoice->refundDisbursementState()) }}</span>
          @elseif($invoice->payment_status === 'REFUNDED')
            <span class="stamp" style="color: #0284c7; border-color: #0284c7;">{{ __('REFUNDED') }}</span>
          @elseif($invoice->payment_status === 'PARTIALLY_REFUNDED')
            <span class="stamp" style="color: #0284c7; border-color: #0284c7;">{{ __('PARTIALLY REFUNDED') }}</span>
          @elseif($invoice->payment_status === 'CANCELLED')
            <span class="stamp stamp-unpaid">{{ __('CANCELLED') }}</span>
          @else
            <span class="stamp stamp-unpaid">{{ __('UNPAID / OUTSTANDING') }}</span>
          @endif
        </div>
      </td>
    </tr>
  </table>

  <table class="meta-table">
    <tr>
      <td>
        <div class="label">{{ __('Billed To (Shipper)') }}</div>
        <div class="value">{{ $shipper?->name ?? __('Shipper') }}</div>
        @if($shipper?->email)<div>{{ __('Email:') }} {{ $shipper->email }}</div>@endif
        @if($shipper?->phone)<div>{{ __('Phone:') }} {{ $shipper->phone }}</div>@endif
        @if($shipperAddress)
          <div>{{ collect([$shipperAddress->street, $shipperAddress->city, $shipperAddress->country])->filter()->implode(', ') }}</div>
        @endif
      </td>
      <td>
        <div class="label">{{ __('Invoice & FX Snapshot') }}</div>
        <div><strong>{{ __('Issue Date:') }}</strong> {{ $tz->format($invoice->created_at, $shipper, 'd F Y') }}</div>
        <div><strong>{{ __('Due Date:') }}</strong> {{ \Carbon\Carbon::parse($invoice->due_date)->format('d F Y') }}</div>
        <div><strong>{{ __('Settlement Currency:') }}</strong> IDR ({{ __('Display:') }} {{ $displayCurrency }} @ 1 {{ $displayCurrency }} = {{ number_format($rateSnapshot, 2, '.', ',') }} IDR)</div>
        @if($booking)
          <div><strong>{{ __('Waybill:') }}</strong> {{ $booking->tracking_number }} ({{ __($booking->service_tier ?: 'REGULAR') }})</div>
          <div><strong>{{ __('Corridor:') }}</strong> {{ $origLabel }} &rarr; {{ $destLabel }}</div>
        @endif
      </td>
    </tr>
  </table>

  <div class="escrow-box">
    <strong>{{ __('Escrow Ledger Status:') }}</strong> {{ __(str_replace('_', ' ', $escrowStatus)) }}
    @if($booking)
      &nbsp;|&nbsp; <strong>{{ __('HS Code:') }}</strong> {{ $booking->hs_code ?: '-' }}
      &nbsp;|&nbsp; <strong>{{ __('Load:') }}</strong> {{ number_format((float) $booking->total_weight_kg, 2) }} kg / {{ number_format((float) $booking->total_volume_cbm, 3) }} cbm
    @endif
  </div>

  <table class="items-table">
    <thead>
      <tr>
        <th style="width: 8%;">#</th>
        <th style="width: 42%;">{{ __('Leg / Fee Component') }}</th>
        <th style="width: 18%;">{{ __('Corridor') }}</th>
        <th style="width: 12%;">{{ __('Mode') }}</th>
        <th class="text-right" style="width: 20%;">{{ __('Amount (IDR)') }}</th>
      </tr>
    </thead>
    <tbody>
      @forelse($legs as $leg)
        <tr>
          <td class="text-center">{{ $leg->sequence_order }}</td>
          <td>{{ __(ucwords(strtolower(str_replace('_', ' ', (string) $leg->leg_type)))) }}</td>
          <td>{{ $directory->formatHubLabel($leg->fromHub) ?: __('Pickup') }} &rarr; {{ $directory->formatHubLabel($leg->toHub) ?: __('Delivery') }}</td>
          <td>{{ __($leg->transport_mode) }}</td>
          <td class="text-right">{{ number_format((float) $leg->leg_fee_idr, 2, ',', '.') }}</td>
        </tr>
      @empty
        <tr>
          <td class="text-center">1</td>
          <td>{{ __('Corridor Freight & Port Handling') }}</td>
          <td>{{ $origLabel }} &rarr; {{ $destLabel }}</td>
          <td>{{ __($booking?->service_tier ?? 'MULTI') }}</td>
          <td class="text-right">{{ number_format($grossTotal, 2, ',', '.') }}</td>
        </tr>
      @endforelse
      @if($legs->isNotEmpty() && $ancillary > 0)
        <tr>
          <td class="text-center">+</td>
          <td>{{ __('Terminal Handling, Customs Pre-Filing & Marine Insurance') }}</td>
          <td>{{ $origLabel }} / {{ $destLabel }}</td>
          <td>{{ __('STATUTORY') }}</td>
          <td class="text-right">{{ number_format($ancillary, 2, ',', '.') }}</td>
        </tr>
      @endif
    </tbody>
  </table>

  <div class="total-box">
    <table class="total-table">
      @if ($promoDiscount > 0 || $creditUsed > 0)
        <tr>
          <td><strong>{{ __('Gross Freight') }} (IDR):</strong></td>
          <td class="text-right">IDR {{ number_format($grossTotal, 2, ',', '.') }}</td>
        </tr>
        @if ($promoDiscount > 0)
          <tr>
            <td>{{ __('Promo discount') }}@if($invoice->promo_code) ({{ $invoice->promo_code }})@endif</td>
            <td class="text-right" style="color: #059669;">- IDR {{ number_format($promoDiscount, 2, ',', '.') }}</td>
          </tr>
        @endif
        @if ($creditUsed > 0)
          <tr>
            <td>{{ __('Credit Wallet') }}</td>
            <td class="text-right" style="color: #059669;">- IDR {{ number_format($creditUsed, 2, ',', '.') }}</td>
          </tr>
        @endif
      @endif
      @if ($rounding !== 0.0)
        <tr>
          <td>{{ __('Invoice rounding') }}</td>
          <td class="text-right">{{ $rounding < 0 ? '−' : '+' }} IDR {{ number_format(abs($rounding), 2, ',', '.') }}</td>
        </tr>
      @endif
      <tr>
        <td><strong>{{ __('Total Settlement (IDR):') }}</strong></td>
        <td class="text-right">IDR {{ number_format($netPayable, 2, ',', '.') }}</td>
      </tr>
      @if($displayCurrency !== 'IDR')
        <tr>
          <td><strong>{{ __('Display Equivalent (:currency):', ['currency' => $displayCurrency]) }}</strong></td>
          <td class="text-right">{{ $displayCurrency }} {{ number_format($displayAmount, 2, '.', ',') }}</td>
        </tr>
      @endif
      @if($landedCost ?? null)
        <tr><td colspan="2"><strong>{{ __('Estimated Import Duty & Tax (Informational / Non-Binding)') }}</strong></td></tr>
        @foreach (['normal' => __('Standard duty'), 'atiga' => __('ATIGA Form D')] as $key => $label)
          @if ($scenario = $landedCost[$key])
            <tr>
              <td>{{ $label }} ({{ $scenario['duty_rate'] }}%)</td>
              <td class="text-right">IDR {{ number_format($scenario['total'], 2, ',', '.') }}</td>
            </tr>
          @endif
        @endforeach
      @endif
      @if($invoice->refunded_at || $invoice->refund_transaction_ref)
        @php
          $refundState = $invoice->refundDisbursementState();
          $pdfRefundAmount = $refundState === 'pending' ? $booking?->escrowLedger?->approved_refund_amount : $invoice->refunded_amount;
          $pdfDemurrage = (float) ($booking?->escrowLedger?->demurrage_amount ?? 0);
        @endphp
        @if($invoice->payment_status === 'PARTIALLY_REFUNDED' && $pdfDemurrage > 0)
          <tr>
            <td><strong>{{ __('Hub Demurrage Settlement:') }}</strong></td>
            <td class="text-right">IDR {{ number_format($pdfDemurrage, 2, ',', '.') }}</td>
          </tr>
        @endif
        <tr>
          <td><strong>{{ __('Refund amount') }} ({{ $invoice->refund_transaction_ref ?? 'ESCROW' }})</strong></td>
          <td class="text-right">{{ $pdfRefundAmount !== null ? 'IDR '.number_format((float) $pdfRefundAmount, 2, ',', '.') : '-' }}</td>
        </tr>
      @endif
      <tr class="grand-total">
        <td style="color: #fff; padding: 7px 8px;">{{ __('TOTAL PAYABLE (IDR):') }}</td>
        <td class="text-right" style="color: #fff; padding: 7px 8px;">IDR {{ number_format($netPayable, 2, ',', '.') }}</td>
      </tr>
    </table>
  </div>

  <div class="footer">
    <p>{{ __('Computer-generated commercial invoice recorded under FastCargo World Governance Ledger.') }}<br>
    {{ __('Billing Inquiry:') }} {{ config('app.billing_email', 'billing@fastcargo.id') }}</p>
  </div>
</body>
</html>

