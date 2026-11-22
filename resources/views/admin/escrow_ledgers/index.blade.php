@extends('layouts.dashboard')

@section('title', 'Financial Cockpit & Revenue Splits')

@section('content')
<div class="space-y-5 min-w-0">
  <x-layout.page-header
    title="Financial Cockpit &amp; Settlement Pools"
    subtitle="Platform take rates, operator disbursements, and QRIS settlement volume."
  >
    <x-slot:actions>
      <x-ui.button :href="route('admin.finance.escrow')" variant="primary" size="sm" icon="shield">
        Inspect Escrow Ledger
      </x-ui.button>
    </x-slot:actions>
  </x-layout.page-header>

  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
    <x-ui.kpi
      label="Gross Freight Invoiced"
      :value="'IDR ' . number_format($totalPaid + $totalUnpaid, 0, ',', '.')"
      icon="file"
      tone="cyan"
    />
    <x-ui.kpi
      label="Settled Net Profit (12%)"
      :value="'IDR ' . number_format($platformCut, 0, ',', '.')"
      icon="check"
      tone="emerald"
    />
    <x-ui.kpi
      label="Operator Haulage Pool (78%)"
      :value="'IDR ' . number_format($operatorPool, 0, ',', '.')"
      icon="ship"
      tone="amber"
    />
    <x-ui.kpi
      label="Tax &amp; Port Dues (10%)"
      :value="'IDR ' . number_format($portDues, 0, ',', '.')"
      icon="globe"
      tone="indigo"
    />
  </div>

  @if(($totalRefunded ?? 0) > 0 || ($totalDemurrage ?? 0) > 0)
    <x-ui.alert type="info" title="Dispute Refunds &amp; Demurrage" :dismissible="false">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <span class="tabular-nums">
          Customer Refunds Issued:
          <strong class="font-mono text-ink-primary">IDR {{ number_format((float) $totalRefunded, 0, ',', '.') }}</strong>
          &bull; Authorized Hub Demurrage:
          <strong class="font-mono text-ink-primary">IDR {{ number_format((float) $totalDemurrage, 0, ',', '.') }}</strong>
        </span>
        <x-ui.button :href="route('admin.finance.escrow')" variant="secondary" size="sm">
          Inspect Ledger
        </x-ui.button>
      </div>
    </x-ui.alert>
  @endif

  <x-ui.card title="Recent Gateway Transactions" icon="clipboard" padding="p-0">
    @if($recentTransactions->isEmpty())
      <div class="p-6">
        <x-ui.empty-state
          icon="file"
          title="No recent payment transactions"
          description="No recent payment transactions recorded."
        />
      </div>
    @else
      <x-ui.table card-mobile>
        <x-slot:head>
          <tr>
            <th>Transaction Ref</th>
            <th>Gateway</th>
            <th>Channel</th>
            <th>Settled Amount</th>
            <th>Status</th>
            <th>Paid Timestamp</th>
          </tr>
        </x-slot:head>

        @foreach($recentTransactions as $tx)
          @php
            $txTone = match(true) {
              in_array($tx->payment_status, ['SETTLEMENT', 'SETTLED', 'PAID_SETTLED'], true) => 'emerald',
              $tx->payment_status === 'REFUNDED' => 'cyan',
              $tx->payment_status === 'PENDING' => 'amber',
              default => 'slate',
            };
          @endphp
          <tr>
            <td class="font-mono text-xs font-semibold text-cyan-glow">{{ $tx->transaction_ref }}</td>
            <td>
              <x-ui.badge tone="slate" size="xs">{{ $tx->payment_gateway }}</x-ui.badge>
            </td>
            <td>
              <x-ui.badge tone="indigo" size="xs">{{ $tx->payment_channel }}</x-ui.badge>
            </td>
            <td class="font-mono font-semibold text-ink-primary tabular-nums whitespace-nowrap">
              IDR {{ number_format($tx->amount, 0, ',', '.') }}
            </td>
            <td>
              <x-ui.badge :tone="$txTone" size="xs" dot>{{ $tx->payment_status }}</x-ui.badge>
            </td>
            <td class="font-mono text-xs text-ink-muted tabular-nums">
              {{ $tx->paid_at ? \Carbon\Carbon::parse($tx->paid_at)->format('d M Y, H:i T') : '—' }}
            </td>
          </tr>
        @endforeach
      </x-ui.table>
    @endif
  </x-ui.card>
</div>
@endsection
