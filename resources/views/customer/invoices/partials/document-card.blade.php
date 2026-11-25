@php
  $directory = app(\App\Modules\Shared\Services\CountryDirectoryService::class);
  $fx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
  $activeCurrency = $fx->activeCurrency();
  $shipper = $invoice->user ?? $invoice->booking?->shipper ?? auth('customer')->user();
  $shipperAddress = $shipper?->addresses?->first();
  $booking = $invoice->booking;
  $legs = $booking?->shipmentLegs ?? collect();
  $legsTotal = (float) $legs->sum('leg_fee_idr');
  $ancillary = $legs->isNotEmpty() ? max(0.0, round((float) $invoice->total_invoice_amount - $legsTotal, 2)) : 0.0;
  $statusTone = match ($invoice->payment_status) {
    'PAID_SETTLED' => 'emerald',
    'REFUNDED' => 'cyan',
    'PARTIALLY_REFUNDED' => 'indigo',
    'CANCELLED' => 'crimson',
    default => 'amber',
  };
  $origHub = $booking?->originHub ?? $booking?->route?->originPort;
  $destHub = $booking?->destinationHub ?? $booking?->route?->destinationPort;
  $origLabel = $directory->formatHubLabel($origHub) ?: ($origHub?->name ?? '—');
  $destLabel = $directory->formatHubLabel($destHub) ?: ($destHub?->name ?? '—');
  $showMode = $booking?->route?->transport_mode ?? ($booking?->service_tier === 'EXPRESS' ? 'AIR / EXPRESS' : 'MULTI-LEG');
  $invoiceDisplayCurrency = $activeCurrency !== 'IDR'
      ? $activeCurrency
      : strtoupper((string) ($invoice->currency_code ?? 'IDR'));
  $invoiceConverted = $invoiceDisplayCurrency !== 'IDR'
      ? $fx->convertFromIdr((float) $invoice->total_invoice_amount, $invoiceDisplayCurrency)
      : null;
@endphp

<x-ui.card class="flex h-full min-h-0 flex-col" padding="p-4 sm:p-5 flex flex-1 flex-col min-h-0 overflow-y-auto">
  <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-border-subtle pb-3.5">
    <div class="flex items-center gap-2.5">
      <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-cyan-glow/35 bg-cyan-glow/12 text-cyan-glow">
        <x-icon name="globe" :size="18" />
      </span>
      <div>
        <h2 class="font-display text-base font-semibold text-ink-primary">FastCargo Enterprise</h2>
        <p class="text-xs text-ink-muted">Issued {{ $invoice->created_at->format('d M Y') }} &middot; Due {{ \Carbon\Carbon::parse($invoice->due_date)->format('d M Y') }}</p>
      </div>
    </div>

    <x-ui.badge :tone="$statusTone" size="md" dot>
      {{ str_replace('_', ' ', $invoice->payment_status) }}
    </x-ui.badge>
  </div>

  <div class="mb-4 grid grid-cols-1 gap-3 md:grid-cols-2">
    <div class="fc-surface-elevated space-y-1 p-3.5">
      <div class="text-[11px] font-semibold uppercase tracking-wider text-ink-muted">Billed To (Shipper)</div>
      <div class="font-display text-sm font-semibold text-ink-primary">{{ $shipper?->name ?? 'Shipper' }}</div>
      <div class="space-y-0.5 text-xs text-ink-secondary break-words">
        @if($shipper?->email)<div>{{ $shipper->email }}</div>@endif
        @if($shipper?->phone)<div class="font-mono tabular-nums">{{ $shipper->phone }}</div>@endif
        @if($shipperAddress)
          <div>{{ collect([$shipperAddress->street, $shipperAddress->city, $shipperAddress->country])->filter()->implode(', ') }}</div>
        @endif
      </div>
    </div>

    <div class="fc-surface-elevated space-y-1 p-3.5 md:text-right">
      <div class="text-[11px] font-semibold uppercase tracking-wider text-ink-muted">Consignment</div>
      @if($booking)
        <div class="font-mono text-sm font-semibold text-cyan-glow tabular-nums">
          <a href="{{ route('customer.bookings.show', $booking->id) }}" class="hover:underline">{{ $booking->tracking_number }}</a>
        </div>
        <div class="text-xs font-medium text-ink-primary">{{ $origLabel }} &rarr; {{ $destLabel }}</div>
        <div class="text-xs text-ink-muted">{{ $showMode }} &middot; {{ $booking->service_tier ?: 'REGULAR' }}</div>
      @else
        <div class="text-xs text-ink-secondary">Standard Freight Fee</div>
      @endif
    </div>
  </div>

  <div class="min-h-0 flex-1">
    <x-ui.table dense>
      <x-slot:head>
        <tr>
          <th>Charge Component</th>
          <th>Mode</th>
          <th class="text-right">Distance</th>
          <th class="text-right">Amount ({{ $activeCurrency }})</th>
        </tr>
      </x-slot:head>

      @forelse($legs as $leg)
        <tr>
          <td>
            <div class="font-semibold text-ink-primary">Leg #{{ $leg->sequence_order }} &middot; {{ ucwords(strtolower(str_replace('_', ' ', (string) $leg->leg_type))) }}</div>
            <div class="text-xs text-ink-muted">{{ $directory->formatHubLabel($leg->fromHub) ?: 'Pickup' }} &rarr; {{ $directory->formatHubLabel($leg->toHub) ?: 'Delivery' }}</div>
          </td>
          <td><x-ui.badge tone="slate" size="xs">{{ $leg->transport_mode }}</x-ui.badge></td>
          <td class="text-right font-mono text-xs tabular-nums">{{ $leg->distance_km !== null ? number_format((float) $leg->distance_km, 2) . ' km' : '—' }}</td>
          <td class="text-right font-mono font-semibold text-ink-primary tabular-nums whitespace-nowrap">
            {{ $fx->convertFromIdr((float) $leg->leg_fee_idr, $activeCurrency)['formatted'] }}
          </td>
        </tr>
      @empty
        <tr>
          <td>
            <div class="font-semibold text-ink-primary">Corridor Cross-Border Freight</div>
            <div class="text-xs text-ink-muted">{{ $origLabel }} &rarr; {{ $destLabel }}</div>
          </td>
          <td><x-ui.badge tone="slate" size="xs">{{ $showMode }}</x-ui.badge></td>
          <td class="text-right font-mono text-xs tabular-nums">{{ $booking?->total_distance_km !== null ? number_format((float) $booking->total_distance_km, 2) . ' km' : '—' }}</td>
          <td class="text-right font-mono font-semibold text-ink-primary tabular-nums whitespace-nowrap">
            {{ $fx->convertFromIdr((float) $invoice->total_invoice_amount, $activeCurrency)['formatted'] }}
          </td>
        </tr>
      @endforelse

      @if($legs->isNotEmpty() && $ancillary > 0)
        <tr>
          <td>
            <div class="font-semibold text-ink-primary">Terminal Handling, Customs &amp; Cargo Insurance</div>
            <div class="text-xs text-ink-muted">Port handling fees, customs filing, and transit coverage</div>
          </td>
          <td><x-ui.badge tone="slate" size="xs">STATUTORY</x-ui.badge></td>
          <td class="text-right font-mono text-xs text-ink-muted">—</td>
          <td class="text-right font-mono font-semibold text-ink-primary tabular-nums whitespace-nowrap">
            {{ $fx->convertFromIdr($ancillary, $activeCurrency)['formatted'] }}
          </td>
        </tr>
      @endif
    </x-ui.table>
  </div>

  <div class="mt-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-border-strong bg-cyan-glow/10 px-4 py-3 shrink-0">
    <span class="text-xs font-semibold uppercase tracking-wider text-ink-secondary">Grand Total Payable</span>
    <div class="text-right">
      <div class="font-mono text-lg font-semibold text-cyan-glow tabular-nums">
        {{ $invoiceConverted ? $invoiceConverted['formatted'] : ('IDR ' . number_format((float) $invoice->total_invoice_amount, 0, ',', '.')) }}
      </div>
      @if ($invoiceConverted)
        <div class="font-mono text-xs text-ink-secondary tabular-nums">
          Settlement: IDR {{ number_format((float) $invoice->total_invoice_amount, 0, ',', '.') }}
        </div>
      @endif
    </div>
  </div>
</x-ui.card>
