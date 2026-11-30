@inject('fx', 'App\Modules\Shared\Services\ExchangeRateService')
@inject('tz', 'App\Modules\Shared\Services\UserTimezoneService')
@php
  $activeCurrency = $fx->activeCurrency();
  $fmt = fn (float $amount): string => $fx->convertFromIdr($amount, $activeCurrency)['formatted'];
  $adminUser = auth('admin')->user();
@endphp
<section class="adm-panel p-5 min-w-0" aria-label="{{ __('Linked Consignment Waybill & Cargo Items') }}">
  <header class="flex flex-wrap items-center justify-between gap-2.5 pb-3.5 mb-4 border-b border-slate-400/15">
    <div class="flex items-center gap-2.5 min-w-0">
      <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-cyan-glow/30 bg-cyan-glow/10 text-cyan-glow">
        <x-icon name="ship" :size="16" />
      </span>
      <h2 class="font-display text-sm font-semibold text-slate-100 truncate">{{ __('Linked Consignment Waybill & Cargo Items') }}</h2>
    </div>

    @if($invoice->booking)
      <x-ui.badge tone="cyan" size="xs" class="font-mono shrink-0">{{ $invoice->booking->tracking_number }}</x-ui.badge>
    @endif
  </header>

  @if($invoice->booking)
    <dl class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs mb-4">
      <div class="sm:col-span-2 adm-panel-elevated p-3 min-w-0">
        <dt class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ __('Route Corridor') }}</dt>
        <dd class="mt-1 font-semibold text-slate-100 break-words">
          {{ $invoice->booking->route?->originPort?->name ?? $invoice->booking->originHub?->name ?? $invoice->booking->origin_hub_id ?? __('Origin Hub') }}
          <span class="text-cyan-glow mx-1" aria-hidden="true">&rarr;</span>
          {{ $invoice->booking->route?->destinationPort?->name ?? $invoice->booking->destinationHub?->name ?? $invoice->booking->destination_hub_id ?? __('Destination Hub') }}
        </dd>
      </div>

      <div class="adm-panel-elevated p-3 min-w-0">
        <dt class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ __('Cargo Status') }}</dt>
        <dd class="mt-1">
          <x-ui.badge :status="$invoice->booking->cargo_status" size="xs">{{ __(str_replace('_', ' ', (string) $invoice->booking->cargo_status)) }}</x-ui.badge>
        </dd>
      </div>

      <div class="sm:col-span-3 adm-panel-elevated p-3 min-w-0">
        <dt class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ __('Total Weight / Vol') }}</dt>
        <dd class="mt-1 font-mono font-semibold text-slate-100 tabular-nums">
          {{ number_format((float) $invoice->booking->total_weight_kg, 1) }} kg / {{ number_format((float) $invoice->booking->total_volume_cbm, 2) }} CBM
        </dd>
      </div>
    </dl>

    @if($invoice->booking->items && $invoice->booking->items->isNotEmpty())
      <div class="adm-table-shell">
        <div class="overflow-x-auto adm-thin-scroll">
          <table class="cockpit-table-card w-full text-left text-xs text-slate-300 [&_th]:px-3 [&_td]:px-3">
            <thead class="sticky top-0 z-10">
              <tr>
                <th>{{ __('Commodity Description') }}</th>
                <th>{{ __('HS Code') }}</th>
                <th>{{ __('Qty') }}</th>
                <th class="text-right">{{ __('Weight (kg)') }}</th>
              </tr>
            </thead>
            <tbody>
              @foreach($invoice->booking->items as $item)
                <tr>
                  <td data-label="{{ __('Commodity Description') }}" class="font-semibold text-slate-100 min-w-0">
                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Commodity Description') }}</span>
                    {{ $item->commodity_description ?? $item->item_name ?? __('Cargo Item') }}
                  </td>
                  <td data-label="{{ __('HS Code') }}" class="font-mono text-xs text-cyan-glow whitespace-nowrap">
                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('HS Code') }}</span>
                    {{ $item->hs_code ?? '-' }}
                  </td>
                  <td data-label="{{ __('Qty') }}" class="font-mono text-xs tabular-nums whitespace-nowrap">
                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Qty') }}</span>
                    {{ $item->quantity ?? 1 }} {{ $item->package_type ? __(str_replace('_', ' ', (string) $item->package_type)) : __('Pkg') }}
                  </td>
                  <td data-label="{{ __('Weight (kg)') }}" class="font-mono text-xs tabular-nums sm:text-right whitespace-nowrap">
                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Weight (kg)') }}</span>
                    {{ number_format((float) ($item->weight_kg ?? 0), 1) }}
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    @endif
  @else
    <p class="text-xs text-slate-400">{{ __('No consignment booking linked to this invoice.') }}</p>
  @endif
</section>

<section class="adm-panel p-5 min-w-0" aria-label="{{ __('Escrow Vault & Milestone Allocation') }}">
  <header class="flex flex-wrap items-center justify-between gap-2.5 pb-3.5 mb-4 border-b border-slate-400/15">
    <div class="flex items-center gap-2.5 min-w-0">
      <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-cyan-glow/30 bg-cyan-glow/10 text-cyan-glow">
        <x-icon name="shield" :size="16" />
      </span>
      <h2 class="font-display text-sm font-semibold text-slate-100 truncate">{{ __('Escrow Vault & Milestone Allocation') }}</h2>
    </div>

    <x-ui.button :href="route('admin.finance.escrow')" variant="secondary" size="sm" class="sm:min-h-[34px] shrink-0">
      {{ __('Open Escrow Ledger') }}
    </x-ui.button>
  </header>

  @php $escrow = $invoice->booking?->escrowLedger; @endphp
  @if($escrow)
    @php
      $defaultMiles = \App\Modules\Shared\Services\Escrow\EscrowPolicy::percentages(\App\Modules\Shared\Services\Escrow\EscrowPolicy::MILESTONES);
      $escrowTotalBase = (float) ($escrow->total_paid_amount ?? 0);
      $fmtPct = static fn (mixed $v): string => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
      $m1Pct = $escrowTotalBase > 0 ? $fmtPct(round(((float) $escrow->milestone_1_pickup_amount / $escrowTotalBase) * 100, 1)) : $fmtPct($defaultMiles['escrow_milestone_1_percent']);
      $m2Pct = $escrowTotalBase > 0 ? $fmtPct(round(((float) $escrow->milestone_2_sailing_amount / $escrowTotalBase) * 100, 1)) : $fmtPct($defaultMiles['escrow_milestone_2_percent']);
      $m3Pct = $escrowTotalBase > 0 ? $fmtPct(round(((float) $escrow->milestone_3_delivered_amount / $escrowTotalBase) * 100, 1)) : $fmtPct($defaultMiles['escrow_milestone_3_percent']);
    @endphp
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-center">
      <div class="adm-panel-elevated p-3 space-y-1.5">
        <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ __('M1: Gate-In') }} ({{ $m1Pct }}%)</div>
        <div class="font-mono text-sm font-bold text-slate-100 tabular-nums">
          {{ $fmt((float) $escrow->milestone_1_pickup_amount) }}
        </div>
        <x-ui.badge :tone="$escrow->milestone_1_released_at ? 'emerald' : 'amber'" size="xs">
          {{ $escrow->milestone_1_released_at ? __('Released') : __('Locked') }}
        </x-ui.badge>
      </div>

      <div class="adm-panel-elevated p-3 space-y-1.5">
        <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ __('M2: Linehaul Transit') }} ({{ $m2Pct }}%)</div>
        <div class="font-mono text-sm font-bold text-slate-100 tabular-nums">
          {{ $fmt((float) $escrow->milestone_2_sailing_amount) }}
        </div>
        <x-ui.badge :tone="$escrow->milestone_2_released_at ? 'emerald' : 'amber'" size="xs">
          {{ $escrow->milestone_2_released_at ? __('Released') : __('Locked') }}
        </x-ui.badge>
      </div>

      <div class="adm-panel-elevated p-3 space-y-1.5">
        <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ __('M3: ePOD Delivery') }} ({{ $m3Pct }}%)</div>
        <div class="font-mono text-sm font-bold text-slate-100 tabular-nums">
          {{ $fmt((float) $escrow->milestone_3_delivered_amount) }}
        </div>
        <x-ui.badge :tone="$escrow->milestone_3_released_at ? 'emerald' : 'amber'" size="xs">
          {{ $escrow->milestone_3_released_at ? __('Released') : __('Locked') }}
        </x-ui.badge>
      </div>
    </div>
  @else
    <p class="text-xs text-slate-400">{{ __('Escrow vault will be automatically funded once this invoice is settled.') }}</p>
  @endif
</section>

<section class="adm-table-shell min-w-0" aria-label="{{ __('Gateway Payment Attempts & Settlement Logs') }}">
  <header class="shrink-0 px-4 py-3 border-b border-slate-400/15 bg-[#09101E] flex items-center gap-2.5 min-w-0">
    <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-cyan-glow/30 bg-cyan-glow/10 text-cyan-glow">
      <x-icon name="clipboard" :size="16" />
    </span>
    <h2 class="font-display text-sm font-semibold text-slate-100 truncate">{{ __('Gateway Payment Attempts & Settlement Logs') }}</h2>
  </header>

  @if($invoice->paymentTransactions->isEmpty())
    <div class="p-6">
      <x-ui.empty-state
        icon="clipboard"
        :title="__('No gateway transactions')"
        :description="__('No gateway payment transactions recorded for this invoice yet.')"
      />
    </div>
  @else
    <div class="overflow-x-auto adm-thin-scroll">
      <table class="cockpit-table-card w-full text-left text-xs text-slate-300 [&_th]:px-3 [&_td]:px-3">
        <thead class="sticky top-0 z-10">
          <tr>
            <th>{{ __('Transaction Ref') }}</th>
            <th>{{ __('Gateway / Channel') }}</th>
            <th>{{ __('Amount') }}</th>
            <th>{{ __('Status') }}</th>
            <th>{{ __('Paid At') }}</th>
          </tr>
        </thead>
        <tbody>
          @foreach($invoice->paymentTransactions as $tx)
            @php
              $isSettled = in_array($tx->payment_status, ['SETTLEMENT', 'SETTLED', 'PAID_SETTLED'], true);
            @endphp
            <tr>
              <td data-label="{{ __('Transaction Ref') }}" class="font-mono text-xs font-semibold text-cyan-glow whitespace-nowrap">
                <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Transaction Ref') }}</span>
                {{ $tx->transaction_ref }}
              </td>
              <td data-label="{{ __('Gateway / Channel') }}">
                <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Gateway / Channel') }}</span>
                <div class="flex flex-wrap items-center gap-1.5">
                  <x-ui.badge tone="slate" size="xs">{{ $tx->payment_gateway }}</x-ui.badge>
                  <x-ui.badge tone="indigo" size="xs">{{ __(str_replace('_', ' ', (string) $tx->payment_channel)) }}</x-ui.badge>
                </div>
              </td>
              <td data-label="{{ __('Amount') }}" class="font-mono font-semibold text-slate-100 tabular-nums whitespace-nowrap">
                <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Amount') }}</span>
                {{ $fmt((float) $tx->amount) }}
              </td>
              <td data-label="{{ __('Status') }}">
                <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Status') }}</span>
                <x-ui.badge :tone="$isSettled ? 'emerald' : 'amber'" size="xs" dot>
                  {{ __(str_replace('_', ' ', (string) $tx->payment_status)) }}
                </x-ui.badge>
              </td>
              <td data-label="{{ __('Paid At') }}" class="font-mono text-xs text-slate-300 tabular-nums whitespace-nowrap">
                <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Paid At') }}</span>
                {{ $tx->paid_at ? $tz->format($tx->paid_at, $adminUser, 'd M Y, H:i T') : '-' }}
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  @endif
</section>
