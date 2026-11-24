@php
  $shipper = $invoice->user ?? $invoice->booking?->shipper ?? auth('customer')->user();
  $shipperAddress = $shipper?->addresses?->first();
  $statusTone = match ($invoice->payment_status) {
    'PAID_SETTLED' => 'emerald',
    'REFUNDED' => 'cyan',
    'PARTIALLY_REFUNDED' => 'indigo',
    'CANCELLED' => 'crimson',
    default => 'amber',
  };
@endphp

<x-ui.card padding="p-5 sm:p-6">
  <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border-subtle pb-4 mb-5">
    <div class="flex items-center gap-2.5">
      <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-cyan-glow/35 bg-cyan-glow/12 text-cyan-glow">
        <x-icon name="globe" :size="20" />
      </span>
      <div>
        <h2 class="font-display text-lg font-semibold text-ink-primary">FastCargo Enterprise</h2>
        <p class="text-xs text-ink-muted">ASEAN Cross-Border Freight Billing Statement</p>
      </div>
    </div>

    <x-ui.badge :tone="$statusTone" size="md" dot>
      {{ str_replace('_', ' ', $invoice->payment_status) }}
    </x-ui.badge>
  </div>

  <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
    <div class="fc-surface-elevated p-4 space-y-1">
      <div class="text-[11px] font-semibold uppercase tracking-wider text-ink-muted">
        Billed To (Shipper)
      </div>
      <div class="font-display text-base font-semibold text-ink-primary">
        {{ $shipper?->name ?? 'Shipper' }}
      </div>
      <div class="text-xs text-ink-secondary space-y-0.5 break-words">
        @if($shipper?->email)
          <div>{{ $shipper->email }}</div>
        @endif
        @if($shipper?->phone)
          <div class="font-mono tabular-nums">Phone: {{ $shipper->phone }}</div>
        @endif
        @if($shipperAddress)
          <div>{{ collect([$shipperAddress->street, $shipperAddress->city, $shipperAddress->country])->filter()->implode(', ') }}</div>
        @endif
      </div>
    </div>

    <div class="fc-surface-elevated p-4 space-y-1 md:text-right">
      <div class="text-[11px] font-semibold uppercase tracking-wider text-ink-muted">
        Consignment Tracking
      </div>
      @if($invoice->booking)
        @php
          $showOriginId = $invoice->booking->route?->origin_port_id ?? $invoice->booking->origin_hub_id ?? '-';
          $showDestId = $invoice->booking->route?->destination_port_id ?? $invoice->booking->destination_hub_id ?? '-';
          $showMode = $invoice->booking->route?->transport_mode ?? ($invoice->booking->service_tier === 'EXPRESS' ? 'AIR / EXPRESS' : 'MULTI-LEG');
        @endphp
        <div class="font-mono text-base font-semibold text-cyan-glow tabular-nums">
          <a href="{{ route('customer.bookings.show', $invoice->booking->id) }}" class="inline-flex min-h-[44px] sm:min-h-0 items-center hover:underline">
            {{ $invoice->booking->tracking_number }}
          </a>
        </div>
        <div class="text-xs text-ink-secondary font-mono">
          Route: {{ $showOriginId }} &rarr; {{ $showDestId }}
        </div>
        <div class="text-xs text-ink-muted">
          Mode: {{ $showMode }} Corridor
        </div>
      @else
        <div class="text-xs text-ink-secondary">Standard Freight Fee</div>
      @endif
    </div>
  </div>

  <x-ui.table>
    <x-slot:head>
      <tr>
        <th>Line Item Description</th>
        <th class="text-center">Rate Type</th>
        <th class="text-right">Qty / Weight</th>
        <th class="text-right">Subtotal (IDR)</th>
      </tr>
    </x-slot:head>

    <tr>
      <td>
        <div class="font-semibold text-ink-primary">Corridor Base Freight Fee</div>
        <div class="text-xs text-ink-muted">Ocean/Air haulage &amp; transit slot allocation</div>
      </td>
      <td class="text-center"><x-ui.badge tone="slate" size="xs">Base</x-ui.badge></td>
      <td class="text-right font-mono tabular-nums">1 Consignment</td>
      <td class="text-right font-mono font-semibold text-ink-primary tabular-nums">
        {{ number_format($invoice->total_invoice_amount * 0.75, 0, ',', '.') }}
      </td>
    </tr>
    <tr>
      <td>
        <div class="font-semibold text-ink-primary">Terminal Handling Charges (THC) &amp; Port Dues</div>
        <div class="text-xs text-ink-muted">Gate-in inspection, quay crane moves, terminal handling</div>
      </td>
      <td class="text-center"><x-ui.badge tone="slate" size="xs">Fixed</x-ui.badge></td>
      <td class="text-right font-mono tabular-nums">1 Unit</td>
      <td class="text-right font-mono font-semibold text-ink-primary tabular-nums">
        {{ number_format($invoice->total_invoice_amount * 0.15, 0, ',', '.') }}
      </td>
    </tr>
    <tr>
      <td>
        <div class="font-semibold text-ink-primary">Customs Pre-Clearance &amp; Marine Cargo Indemnity</div>
        <div class="text-xs text-ink-muted">Automated ASEAN single window customs filing &amp; 0.2% marine risk coverage</div>
      </td>
      <td class="text-center"><x-ui.badge tone="slate" size="xs">Indemnity</x-ui.badge></td>
      <td class="text-right font-mono tabular-nums">1 Policy</td>
      <td class="text-right font-mono font-semibold text-ink-primary tabular-nums">
        {{ number_format($invoice->total_invoice_amount * 0.10, 0, ',', '.') }}
      </td>
    </tr>
  </x-ui.table>

  @php
    $fxService = app(\App\Modules\Shared\Services\ExchangeRateService::class);
    $activeDisplayCurrency = $fxService->activeCurrency();
    $invoiceDisplayCurrency = $activeDisplayCurrency !== 'IDR'
        ? $activeDisplayCurrency
        : strtoupper((string) ($invoice->currency_code ?? 'IDR'));
    $invoiceConverted = $invoiceDisplayCurrency !== 'IDR'
        ? $fxService->convertFromIdr((float) $invoice->total_invoice_amount, $invoiceDisplayCurrency)
        : null;
  @endphp

  <div class="mt-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-border-strong bg-cyan-glow/10 px-4 py-3">
    <span class="text-xs font-semibold uppercase tracking-wider text-ink-secondary">
      Grand Total Payable
    </span>
    <div class="text-right">
      <div class="font-mono text-lg font-semibold text-cyan-glow tabular-nums">
        IDR {{ number_format($invoice->total_invoice_amount, 0, ',', '.') }}
      </div>
      @if ($invoiceConverted)
        <div class="font-mono text-xs text-ink-secondary tabular-nums">
          &approx; {{ $invoiceConverted['formatted'] }} (Settlement in IDR)
        </div>
      @endif
    </div>
  </div>
</x-ui.card>
