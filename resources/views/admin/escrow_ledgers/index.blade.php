@extends('layouts.dashboard')

@section('title', 'Financial Command Center')

@section('content')
<div class="space-y-5 min-w-0">
  <x-layout.page-header
    title="Financial Command Center"
    subtitle="Escrow ledgers, operator leg payouts, and revenue split settlement pools."
  >
    <x-slot:actions>
      <x-ui.button :href="route('admin.finance.escrow')" variant="primary" size="sm" icon="shield">
        Full Escrow Console
      </x-ui.button>
    </x-slot:actions>
  </x-layout.page-header>

  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
    <x-ui.kpi label="Gross Freight Invoiced" :value="'IDR ' . number_format($totalPaid + $totalUnpaid, 0, ',', '.')" icon="file" tone="cyan" />
    <x-ui.kpi label="Settled Net Profit (12%)" :value="'IDR ' . number_format($platformCut, 0, ',', '.')" icon="check" tone="emerald" />
    <x-ui.kpi label="Operator Haulage Pool (78%)" :value="'IDR ' . number_format($operatorPool, 0, ',', '.')" icon="ship" tone="amber" />
    <x-ui.kpi label="Tax &amp; Port Dues (10%)" :value="'IDR ' . number_format($portDues, 0, ',', '.')" icon="globe" tone="indigo" />
  </div>

  @if(($totalRefunded ?? 0) > 0 || ($totalDemurrage ?? 0) > 0)
    <x-ui.alert type="info" title="Dispute Refunds &amp; Demurrage" :dismissible="false">
      <span class="tabular-nums">
        Refunds Issued: <strong class="font-mono text-ink-primary">IDR {{ number_format((float) $totalRefunded, 0, ',', '.') }}</strong>
        &bull; Hub Demurrage: <strong class="font-mono text-ink-primary">IDR {{ number_format((float) $totalDemurrage, 0, ',', '.') }}</strong>
      </span>
    </x-ui.alert>
  @endif

  <div class="flex flex-wrap gap-2 border-b border-border-subtle pb-3" role="tablist" aria-label="Financial Command Tabs">
    @foreach (['escrow' => 'Escrow Ledger', 'payouts' => 'Leg Payouts & Disbursement', 'splits' => 'Revenue Split & Credit Wallet'] as $k => $lbl)
      <button type="button" role="tab" data-fin-tab="{{ $k }}" aria-selected="{{ $k === 'escrow' ? 'true' : 'false' }}"
        class="min-h-[44px] rounded-xl border px-4 py-2 text-xs font-semibold cursor-pointer transition {{ $k === 'escrow' ? 'border-cyan-glow bg-cyan-glow/15 text-cyan-glow' : 'border-border-hairline bg-surface-1 text-ink-secondary hover:text-ink-primary' }}">
        {{ $lbl }}
      </button>
    @endforeach
  </div>

  <div data-fin-panel="escrow">
    <x-ui.card title="Escrow Ledgers &amp; Gateway Transactions" icon="shield" padding="p-0">
      <x-ui.table card-mobile>
        <x-slot:head><tr><th>Waybill</th><th>Shipper</th><th>Total Held</th><th>Milestones</th><th>Status</th></tr></x-slot:head>
        @forelse($escrowLedgers ?? [] as $el)
          <tr>
            <td class="font-mono text-xs font-semibold text-cyan-glow">{{ $el->cargoBooking?->tracking_number ?? '-' }}</td>
            <td class="text-xs">{{ $el->cargoBooking?->shipper?->name ?? 'Shipper' }}</td>
            <td class="font-mono tabular-nums font-semibold">IDR {{ number_format((float) $el->total_paid_amount, 0, ',', '.') }}</td>
            <td class="text-xs font-mono">{{ ($el->milestone_1_released_at ? 'M1 ' : '') . ($el->milestone_2_released_at ? 'M2 ' : '') . ($el->milestone_3_released_at ? 'M3' : '') ?: 'HELD' }}</td>
            <td><x-ui.badge :status="$el->escrow_status" size="xs">{{ str_replace('_', ' ', $el->escrow_status) }}</x-ui.badge></td>
          </tr>
        @empty
          <tr><td colspan="5" class="py-5 text-center text-xs text-ink-muted">No escrow ledgers recorded yet.</td></tr>
        @endforelse
      </x-ui.table>
    </x-ui.card>
  </div>

  <div data-fin-panel="payouts" class="hidden space-y-3">
    @if (session('payout_updated'))
      <x-ui.alert type="success">{{ session('payout_updated') }}</x-ui.alert>
    @endif
    <x-ui.button :href="route('admin.finance.payouts.export')" variant="secondary">Export Batch Payout CSV</x-ui.button>
    @if ($errors->hasAny(['disbursement_reference', 'disbursement_notes', 'payout_account']))
      <x-ui.alert type="danger">{{ $errors->first() }}</x-ui.alert>
    @endif
    <x-ui.card title="Leg Payouts &amp; Operator Disbursements" icon="ship" padding="p-0">
      <x-ui.table card-mobile>
        <x-slot:head><tr><th>Waybill</th><th>Leg</th><th>Operator</th><th>Payout (IDR)</th><th>Status</th></tr></x-slot:head>
        @forelse($legPayouts ?? [] as $lp)
          <tr>
            <td class="font-mono text-xs font-semibold text-cyan-glow">{{ $lp->cargoBooking?->tracking_number ?? '-' }}</td>
            <td class="text-xs font-mono">Leg #{{ $lp->shipmentLeg?->sequence_order ?? '-' }} ({{ $lp->shipmentLeg?->transport_mode ?? '-' }})</td>
            <td class="text-xs">{{ $lp->operatorProfile?->user?->name ?? 'Unassigned' }}
              @if ($lp->operatorProfile)
                <details class="mt-1">
                  <summary class="cursor-pointer text-cyan-glow">Payout Account</summary>
                  <form action="{{ route('admin.finance.payouts.account', $lp->operatorProfile) }}" method="POST" class="mt-2 space-y-2">
                    @csrf
                    @method('PUT')
                    <x-ui.input :id="'account-'.$lp->id" name="payout_account" label="Bank and Account Number" maxlength="120"
                      :placeholder="$lp->operatorProfile->payout_account ? 'Account on file' : null" required />
                    <x-ui.button type="submit" size="sm">Save Account</x-ui.button>
                  </form>
                </details>
              @endif
            </td>
            <td class="font-mono tabular-nums font-semibold">IDR {{ number_format((float) $lp->payout_amount_idr, 0, ',', '.') }}</td>
            <td class="space-y-2">
              @php($payoutState = $lp->payoutState())
              <x-ui.badge :status="$payoutState" size="xs">{{ $payoutState }}</x-ui.badge>
              @if($payoutState === 'READY')
                <details class="text-xs">
                  <summary class="cursor-pointer text-cyan-glow">Record Transfer</summary>
                  <form method="POST" action="{{ route('admin.finance.payouts.disburse', $lp) }}" class="mt-2 space-y-2">
                    @csrf
                    <x-ui.input :id="'transfer-'.$lp->id" name="disbursement_reference" label="Transfer Reference" maxlength="120" required />
                    <x-ui.input :id="'notes-'.$lp->id" name="disbursement_notes" label="Transfer Notes" maxlength="2000" />
                    <x-ui.button type="submit" size="sm">Mark Disbursed</x-ui.button>
                  </form>
                </details>
              @elseif($lp->disbursement_reference)
                <div class="font-mono">{{ $lp->disbursement_reference }}</div>
              @endif
            </td>
          </tr>
        @empty
          <tr><td colspan="5" class="py-5 text-center text-xs text-ink-muted">No leg payouts allocated yet.</td></tr>
        @endforelse
      </x-ui.table>
    </x-ui.card>
  </div>

  <div data-fin-panel="splits" class="hidden space-y-5">
    <x-ui.card title="Revenue Split Ledger (78% / 12% / 10%)" icon="clipboard" padding="p-0">
      <x-ui.table card-mobile>
        <x-slot:head><tr><th>Waybill</th><th>Gross (IDR)</th><th>Operator (78%)</th><th>Platform (12%)</th><th>Tax/Port (10%)</th></tr></x-slot:head>
        @forelse($revenueSplits ?? [] as $rs)
          <tr>
            <td class="font-mono text-xs font-semibold text-cyan-glow">{{ $rs->cargoBooking?->tracking_number ?? '-' }}</td>
            <td class="font-mono tabular-nums">IDR {{ number_format((float) $rs->gross_amount, 0, ',', '.') }}</td>
            <td class="font-mono tabular-nums text-amber-glow">IDR {{ number_format((float) $rs->operator_share_amount, 0, ',', '.') }}</td>
            <td class="font-mono tabular-nums text-emerald-glow">IDR {{ number_format((float) $rs->platform_fee_amount, 0, ',', '.') }}</td>
            <td class="font-mono tabular-nums text-indigo-glow">IDR {{ number_format((float) ($rs->tax_port_dues_amount ?? 0), 0, ',', '.') }}</td>
          </tr>
        @empty
          <tr><td colspan="5" class="py-5 text-center text-xs text-ink-muted">No settled revenue splits yet.</td></tr>
        @endforelse
      </x-ui.table>
    </x-ui.card>
  </div>
</div>
@endsection

@push('scripts')
<script>
  (function () {
    const tabs = document.querySelectorAll('[data-fin-tab]');
    const panels = document.querySelectorAll('[data-fin-panel]');
    tabs.forEach(function (tab) {
      tab.addEventListener('click', function () {
        const key = tab.getAttribute('data-fin-tab');
        tabs.forEach(function (t) {
          const on = t.getAttribute('data-fin-tab') === key;
          t.setAttribute('aria-selected', String(on));
          t.className = 'min-h-[44px] rounded-xl border px-4 py-2 text-xs font-semibold cursor-pointer transition ' +
            (on ? 'border-cyan-glow bg-cyan-glow/15 text-cyan-glow' : 'border-border-hairline bg-surface-1 text-ink-secondary hover:text-ink-primary');
        });
        panels.forEach(function (p) { p.classList.toggle('hidden', p.getAttribute('data-fin-panel') !== key); });
      });
    });
    @if (session('payout_updated') || $errors->hasAny(['disbursement_reference', 'disbursement_notes', 'payout_account']))
      document.querySelector('[data-fin-tab="payouts"]')?.click();
    @endif
  })();
</script>
@endpush
