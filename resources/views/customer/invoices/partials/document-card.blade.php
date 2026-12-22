@php
  $directory = app(\App\Modules\Shared\Services\CountryDirectoryService::class);
  $fx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
  $tz = app(\App\Modules\Shared\Services\UserTimezoneService::class);
  $activeCurrency = $fx->activeCurrency();
  $customerViewer = auth('customer')->user();
  $shipper = $invoice->user ?? $invoice->booking?->shipper ?? $customerViewer;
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
  $statusTone = match ($invoice->payment_status) {
    'PAID_SETTLED' => 'emerald',
    'REFUNDED' => 'cyan',
    'PARTIALLY_REFUNDED' => 'indigo',
    'CANCELLED' => 'crimson',
    default => 'amber',
  };
  $origHub = $booking?->originHub ?? $booking?->route?->originPort;
  $destHub = $booking?->destinationHub ?? $booking?->route?->destinationPort;
  $origLabel = $directory->formatHubLabel($origHub) ?: ($origHub?->name ?? '-');
  $destLabel = $directory->formatHubLabel($destHub) ?: ($destHub?->name ?? '-');
  $showMode = $booking?->route?->transport_mode ?? ($booking?->service_tier === 'EXPRESS' ? 'AIR / EXPRESS' : 'MULTI-LEG');
  $invoiceConverted = $activeCurrency !== 'IDR'
      ? $fx->convertFromIdr($netPayable, $activeCurrency)
      : null;
@endphp

<x-ui.card class="flex h-full min-h-0 flex-col" padding="p-4 sm:p-5 flex flex-1 flex-col min-h-0 overflow-y-auto">
  <div class="mb-3.5 flex flex-wrap items-center justify-between gap-3 border-b border-border-subtle pb-3">
    <div class="flex items-center gap-2.5">
      <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-blue-200 bg-blue-50 text-blue-700">
        <x-icon name="globe" :size="18" />
      </span>
      <div>
        <h2 class="font-display text-base font-semibold text-ink-primary">FastCargo Enterprise</h2>
        <p class="text-xs text-ink-muted">{{ __('Issued') }} {{ $tz->format($invoice->created_at, $customerViewer, 'd M Y') }}</p>
      </div>
    </div>

    <x-ui.badge data-invoice-status-badge :tone="$statusTone" size="md" dot>
      {{ __(str_replace('_', ' ', (string) $invoice->payment_status)) }}
    </x-ui.badge>
  </div>

  <div class="mb-3.5 grid grid-cols-1 gap-3 md:grid-cols-2">
    <div class="rounded-xl border border-slate-200 bg-slate-50 space-y-1 p-3">
      <div class="text-[11px] font-semibold uppercase tracking-wider text-ink-muted">{{ __('Billed To (Shipper)') }}</div>
      <div class="font-display text-sm font-semibold text-ink-primary">{{ $shipper?->name ?? __('Shipper') }}</div>
      <div class="space-y-0.5 text-xs text-ink-secondary break-words">
        @if($shipper?->email)<div>{{ $shipper->email }}</div>@endif
        @if($shipper?->phone)<div class="font-mono tabular-nums">{{ $shipper->phone }}</div>@endif
        @if($shipperAddress)
          <div>{{ collect([$shipperAddress->street, $shipperAddress->city, $shipperAddress->country])->filter()->implode(', ') }}</div>
        @endif
      </div>
    </div>

    <div class="rounded-xl border border-slate-200 bg-slate-50 space-y-1 p-3 md:text-right">
      <div class="text-[11px] font-semibold uppercase tracking-wider text-ink-muted">{{ __('Consignment') }}</div>
      @if($booking)
        <div class="font-mono text-sm font-semibold text-blue-700 tabular-nums">
          <a href="{{ route('customer.bookings.show', $booking->id) }}" class="hover:underline">{{ $booking->tracking_number }}</a>
        </div>
        <div class="text-xs font-medium text-ink-primary">{{ $origLabel }} &rarr; {{ $destLabel }}</div>
        <div class="text-xs text-ink-muted">{{ __($showMode) }} &middot; {{ __($booking->service_tier ?: 'REGULAR') }}</div>
      @else
        <div class="text-xs text-ink-secondary">{{ __('Standard Freight Fee') }}</div>
      @endif
    </div>
  </div>

  <div class="min-h-0">
    <x-ui.table dense>
      <x-slot:head>
        <tr>
          <th>{{ __('Charge Component') }}</th>
          <th>{{ __('Mode') }}</th>
          <th class="text-right">{{ __('Distance') }}</th>
          <th class="text-right">{{ __('Amount') }} ({{ $activeCurrency }})</th>
        </tr>
      </x-slot:head>

      @forelse($legs as $leg)
        <tr>
          <td>
            <div class="font-semibold text-ink-primary">{{ __('Leg') }} #{{ $leg->sequence_order }} &middot; {{ __(ucwords(strtolower(str_replace('_', ' ', (string) $leg->leg_type)))) }}</div>
            <div class="text-xs text-ink-muted">{{ $directory->formatHubLabel($leg->fromHub) ?: __('Pickup') }} &rarr; {{ $directory->formatHubLabel($leg->toHub) ?: __('Delivery') }}</div>
          </td>
          <td><x-ui.badge tone="slate" size="xs">{{ __($leg->transport_mode) }}</x-ui.badge></td>
          <td class="text-right font-mono text-xs tabular-nums">{{ $leg->distance_km !== null ? number_format((float) $leg->distance_km, 2) . ' km' : '-' }}</td>
          <td class="text-right font-mono font-semibold text-ink-primary tabular-nums whitespace-nowrap">
            {{ $fx->convertFromIdr((float) $leg->leg_fee_idr, $activeCurrency)['formatted'] }}
          </td>
        </tr>
      @empty
        <tr>
          <td>
            <div class="font-semibold text-ink-primary">{{ __('Corridor Cross-Border Freight') }}</div>
            <div class="text-xs text-ink-muted">{{ $origLabel }} &rarr; {{ $destLabel }}</div>
          </td>
          <td><x-ui.badge tone="slate" size="xs">{{ __($showMode) }}</x-ui.badge></td>
          <td class="text-right font-mono text-xs tabular-nums">{{ $booking?->total_distance_km !== null ? number_format((float) $booking->total_distance_km, 2) . ' km' : '-' }}</td>
          <td class="text-right font-mono font-semibold text-ink-primary tabular-nums whitespace-nowrap">
            {{ $fx->convertFromIdr($grossTotal, $activeCurrency)['formatted'] }}
          </td>
        </tr>
      @endforelse

      @if($legs->isNotEmpty() && $ancillary > 0)
        <tr>
          <td>
            <div class="font-semibold text-ink-primary">{{ __('Terminal Handling, Customs & Cargo Insurance') }}</div>
            <div class="text-xs text-ink-muted">{{ __('Port handling fees, customs filing, and transit coverage') }}</div>
          </td>
          <td><x-ui.badge tone="slate" size="xs">{{ __('STATUTORY') }}</x-ui.badge></td>
          <td class="text-right font-mono text-xs text-ink-muted">-</td>
          <td class="text-right font-mono font-semibold text-ink-primary tabular-nums whitespace-nowrap">
            {{ $fx->convertFromIdr($ancillary, $activeCurrency)['formatted'] }}
          </td>
        </tr>
      @endif
    </x-ui.table>
  </div>

  @if($promoDiscount > 0 || $creditUsed > 0)
    <div class="mt-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs space-y-1.5 shrink-0">
      <div class="flex items-center justify-between gap-2">
        <span class="text-ink-secondary">{{ __('Gross Freight') }}</span>
        <span class="font-mono font-semibold text-ink-primary tabular-nums">
          {{ $fx->convertFromIdr($grossTotal, $activeCurrency)['formatted'] }}
        </span>
      </div>
      @if($promoDiscount > 0)
        <div class="flex items-center justify-between gap-2">
          <span class="text-ink-secondary">
            {{ __('Promo discount') }}
            @if($invoice->promo_code)
              <span class="ml-1 rounded border border-blue-200 bg-blue-50 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-blue-700">{{ $invoice->promo_code }}</span>
            @endif
          </span>
          <span class="font-mono font-semibold text-emerald-700 tabular-nums">
            - {{ $fx->convertFromIdr($promoDiscount, $activeCurrency)['formatted'] }}
          </span>
        </div>
      @endif
      @if($creditUsed > 0)
        <div class="flex items-center justify-between gap-2">
          <span class="text-ink-secondary">{{ __('Credit Wallet') }}</span>
          <span class="font-mono font-semibold text-emerald-700 tabular-nums">
            - {{ $fx->convertFromIdr($creditUsed, $activeCurrency)['formatted'] }}
          </span>
        </div>
      @endif
    </div>
  @endif

  @if ($rounding !== 0.0)
    <p class="mt-2 flex justify-between gap-2 text-xs text-ink-secondary">
      <span>{{ __('Invoice rounding') }}</span>
      <span>{{ $rounding < 0 ? '−' : '+' }} IDR {{ number_format(abs($rounding), 2, ',', '.') }}</span>
    </p>
  @endif
  <div class="mt-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-blue-200 bg-blue-50/80 px-4 py-3 shrink-0">
    <span class="text-xs font-semibold uppercase tracking-wider text-slate-700">{{ __('Grand Total Payable') }}</span>
    <div class="text-right">
      <div class="font-mono text-lg font-bold text-blue-700 tabular-nums">
        {{ $invoiceConverted ? $invoiceConverted['formatted'] : ('IDR ' . number_format($netPayable, 0, ',', '.')) }}
      </div>
      @if ($invoiceConverted)
        <div class="font-mono text-xs text-ink-secondary tabular-nums">
          {{ __('Settlement:') }} IDR {{ number_format($netPayable, 0, ',', '.') }}
        </div>
      @endif
    </div>
  </div>
</x-ui.card>
