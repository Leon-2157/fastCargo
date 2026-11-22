<x-ui.card title="Linked Consignment Waybill &amp; Cargo Items" icon="ship">
  <x-slot:actions>
    @if($invoice->booking)
      <x-ui.badge tone="cyan" size="xs" class="font-mono">{{ $invoice->booking->tracking_number }}</x-ui.badge>
    @endif
  </x-slot:actions>

  @if($invoice->booking)
    <dl class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs mb-4">
      <div class="sm:col-span-2 rounded-xl border border-border-subtle bg-surface-0/70 p-3">
        <dt class="text-ink-muted">Maritime Corridor</dt>
        <dd class="mt-1 font-semibold text-ink-primary">
          {{ $invoice->booking->route?->originPort?->name ?? $invoice->booking->originHub?->name ?? $invoice->booking->origin_hub_id ?? 'Origin Hub' }}
          <span class="text-cyan-glow mx-1">&rarr;</span>
          {{ $invoice->booking->route?->destinationPort?->name ?? $invoice->booking->destinationHub?->name ?? $invoice->booking->destination_hub_id ?? 'Destination Hub' }}
        </dd>
      </div>

      <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
        <dt class="text-ink-muted">Cargo Status</dt>
        <dd class="mt-1">
          <x-ui.badge :status="$invoice->booking->cargo_status" size="xs">{{ $invoice->booking->cargo_status }}</x-ui.badge>
        </dd>
      </div>

      <div class="sm:col-span-3 rounded-xl border border-border-subtle bg-surface-0/70 p-3">
        <dt class="text-ink-muted">Total Weight / Vol</dt>
        <dd class="mt-0.5 font-mono font-semibold text-ink-primary tabular-nums">
          {{ number_format((float) $invoice->booking->total_weight_kg, 1) }} kg / {{ number_format((float) $invoice->booking->total_volume_cbm, 2) }} CBM
        </dd>
      </div>
    </dl>

    @if($invoice->booking->items && $invoice->booking->items->isNotEmpty())
      <x-ui.table dense card-mobile>
        <x-slot:head>
          <tr>
            <th>Commodity Description</th>
            <th>HS Code</th>
            <th>Qty</th>
            <th>Weight (kg)</th>
          </tr>
        </x-slot:head>

        @foreach($invoice->booking->items as $item)
          <tr>
            <td class="font-semibold text-ink-primary">{{ $item->commodity_description ?? $item->item_name ?? 'Cargo Item' }}</td>
            <td class="font-mono text-xs text-cyan-glow">{{ $item->hs_code ?? '—' }}</td>
            <td class="font-mono text-xs tabular-nums">{{ $item->quantity ?? 1 }} {{ $item->packaging_type ?? 'Pkg' }}</td>
            <td class="font-mono text-xs tabular-nums">{{ number_format((float) ($item->weight_kg ?? 0), 1) }}</td>
          </tr>
        @endforeach
      </x-ui.table>
    @endif
  @else
    <p class="text-xs text-ink-muted">No consignment booking linked to this invoice.</p>
  @endif
</x-ui.card>

<x-ui.card title="Escrow Vault &amp; Milestone Allocation" icon="shield">
  <x-slot:actions>
    <x-ui.button :href="route('admin.finance.escrow')" variant="secondary" size="sm">
      Open Escrow Ledger
    </x-ui.button>
  </x-slot:actions>

  @php $escrow = $invoice->booking?->escrowLedger; @endphp
  @if($escrow)
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-center">
      <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3 space-y-1.5">
        <div class="text-[11px] font-semibold uppercase tracking-wider text-ink-muted">M1: Gate-In (30%)</div>
        <div class="font-mono text-sm font-bold text-ink-primary tabular-nums">
          IDR {{ number_format($escrow->milestone_1_pickup_amount, 0, ',', '.') }}
        </div>
        <x-ui.badge :tone="$escrow->milestone_1_released_at ? 'emerald' : 'amber'" size="xs">
          {{ $escrow->milestone_1_released_at ? 'Released' : 'Locked' }}
        </x-ui.badge>
      </div>

      <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3 space-y-1.5">
        <div class="text-[11px] font-semibold uppercase tracking-wider text-ink-muted">M2: Vessel Sailing (40%)</div>
        <div class="font-mono text-sm font-bold text-ink-primary tabular-nums">
          IDR {{ number_format($escrow->milestone_2_sailing_amount, 0, ',', '.') }}
        </div>
        <x-ui.badge :tone="$escrow->milestone_2_released_at ? 'emerald' : 'amber'" size="xs">
          {{ $escrow->milestone_2_released_at ? 'Released' : 'Locked' }}
        </x-ui.badge>
      </div>

      <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3 space-y-1.5">
        <div class="text-[11px] font-semibold uppercase tracking-wider text-ink-muted">M3: ePOD Delivery (30%)</div>
        <div class="font-mono text-sm font-bold text-ink-primary tabular-nums">
          IDR {{ number_format($escrow->milestone_3_delivered_amount, 0, ',', '.') }}
        </div>
        <x-ui.badge :tone="$escrow->milestone_3_released_at ? 'emerald' : 'amber'" size="xs">
          {{ $escrow->milestone_3_released_at ? 'Released' : 'Locked' }}
        </x-ui.badge>
      </div>
    </div>
  @else
    <p class="text-xs text-ink-muted">Escrow vault will be automatically funded once this invoice is settled.</p>
  @endif
</x-ui.card>

<x-ui.card title="Gateway Payment Attempts &amp; Settlement Logs" icon="clipboard" padding="p-0">
  @if($invoice->paymentTransactions->isEmpty())
    <div class="p-6">
      <x-ui.empty-state
        icon="clipboard"
        title="No gateway transactions"
        description="No gateway payment transactions recorded for this invoice yet."
      />
    </div>
  @else
    <x-ui.table dense card-mobile>
      <x-slot:head>
        <tr>
          <th>Transaction Ref</th>
          <th>Gateway / Channel</th>
          <th>Amount</th>
          <th>Status</th>
          <th>Paid At</th>
        </tr>
      </x-slot:head>

      @foreach($invoice->paymentTransactions as $tx)
        @php
          $isSettled = in_array($tx->payment_status, ['SETTLEMENT', 'SETTLED', 'PAID_SETTLED'], true);
        @endphp
        <tr>
          <td class="font-mono text-xs font-semibold text-cyan-glow">{{ $tx->transaction_ref }}</td>
          <td>
            <div class="flex flex-wrap items-center gap-1.5">
              <x-ui.badge tone="slate" size="xs">{{ $tx->payment_gateway }}</x-ui.badge>
              <x-ui.badge tone="indigo" size="xs">{{ $tx->payment_channel }}</x-ui.badge>
            </div>
          </td>
          <td class="font-mono font-semibold text-ink-primary tabular-nums whitespace-nowrap">
            IDR {{ number_format($tx->amount, 0, ',', '.') }}
          </td>
          <td>
            <x-ui.badge :tone="$isSettled ? 'emerald' : 'amber'" size="xs" dot>
              {{ $tx->payment_status }}
            </x-ui.badge>
          </td>
          <td class="font-mono text-xs text-ink-muted tabular-nums">
            {{ $tx->paid_at ? \Carbon\Carbon::parse($tx->paid_at)->format('d M Y, H:i T') : '—' }}
          </td>
        </tr>
      @endforeach
    </x-ui.table>
  @endif
</x-ui.card>
