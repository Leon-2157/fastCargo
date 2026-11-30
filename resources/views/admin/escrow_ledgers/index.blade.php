@extends('layouts.dashboard')

@section('title', __('Financial Command Center'))
@section('admin-viewport-lock', '1')

@section('content')
@inject('fx', 'App\Modules\Shared\Services\ExchangeRateService')
@php
  $activeCurrency = $fx->activeCurrency();
  $fmt = fn (float $amount): string => $fx->convertFromIdr($amount, $activeCurrency)['formatted'];
  $feePct = $feePercentages ?? \App\Modules\Shared\Services\Escrow\EscrowPolicy::percentages(\App\Modules\Shared\Services\Escrow\EscrowPolicy::FEES);
  $milePct = $milestonePercentages ?? \App\Modules\Shared\Services\Escrow\EscrowPolicy::percentages(\App\Modules\Shared\Services\Escrow\EscrowPolicy::MILESTONES);
  $fmtPct = static fn (mixed $v): string => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
  $platformPctLabel = $fmtPct($feePct['platform_fee_percent']);
  $operatorPctLabel = $fmtPct($feePct['operator_pool_percent']);
  $portPctLabel = $fmtPct($feePct['port_dues_percent']);
  $m1PctLabel = $fmtPct($milePct['escrow_milestone_1_percent']);
  $m2PctLabel = $fmtPct($milePct['escrow_milestone_2_percent']);
  $m3PctLabel = $fmtPct($milePct['escrow_milestone_3_percent']);

  $initialTab = match (true) {
    $errors->hasAny(['refund_transfer_reference', 'refund_transfer_amount', 'refund_transferred_at']), request('tab') === 'refunds' => 'refunds',
    session('payout_updated') !== null, $errors->hasAny(['disbursement_reference', 'disbursement_notes', 'payout_account']), request('tab') === 'payouts' => 'payouts',
    request('tab') === 'splits' => 'splits',
    default => 'escrow',
  };
  $escrowTotal = method_exists($escrowLedgers, 'total') ? $escrowLedgers->total() : count($escrowLedgers ?? []);
  $payoutTotal = method_exists($legPayouts, 'total') ? $legPayouts->total() : count($legPayouts ?? []);
  $splitTotal = method_exists($revenueSplits, 'total') ? $revenueSplits->total() : count($revenueSplits ?? []);
@endphp

<div class="w-full min-w-0 flex flex-col gap-3 lg:flex-1 lg:min-h-0">
  <span class="sr-only">{{ __('Financial Command Center') }}</span>

  <section class="shrink-0 grid grid-cols-2 lg:grid-cols-4 gap-2.5 min-w-0" aria-label="{{ __('Financial Command Center') }}">
    <div class="rounded-2xl bg-[#0B1222] border border-cyan-glow/20 px-3.5 py-2.5 flex items-center justify-between gap-2.5 min-w-0">
      <div class="min-w-0">
        <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 truncate">{{ __('Gross Freight') }}</div>
        <div class="mt-0.5 font-mono tabular-nums text-base sm:text-lg xl:text-xl font-bold text-[#7DD3FC] truncate">
          {{ $fmt((float) ($totalPaid + $totalUnpaid)) }}
        </div>
      </div>
      <span class="hidden sm:inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-cyan-glow/25 bg-cyan-glow/10 text-cyan-glow">
        <x-icon name="file" :size="16" />
      </span>
    </div>

    <div class="rounded-2xl bg-[#0B1222] border border-emerald-glow/20 px-3.5 py-2.5 flex items-center justify-between gap-2.5 min-w-0">
      <div class="min-w-0">
        <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 truncate">{{ __('Platform Fee (:pct%)', ['pct' => $platformPctLabel]) }}</div>
        <div class="mt-0.5 font-mono tabular-nums text-base sm:text-lg xl:text-xl font-bold text-[#6EE7B7] truncate">
          {{ $fmt((float) $platformCut) }}
        </div>
      </div>
      <span class="hidden sm:inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-emerald-glow/25 bg-emerald-glow/10 text-emerald-glow">
        <x-icon name="check" :size="16" />
      </span>
    </div>

    <div class="rounded-2xl bg-[#0B1222] border border-amber-glow/20 px-3.5 py-2.5 flex items-center justify-between gap-2.5 min-w-0">
      <div class="min-w-0">
        <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 truncate">{{ __('Operator Pool (:pct%)', ['pct' => $operatorPctLabel]) }}</div>
        <div class="mt-0.5 font-mono tabular-nums text-base sm:text-lg xl:text-xl font-bold text-[#FCD34D] truncate">
          {{ $fmt((float) $operatorPool) }}
        </div>
      </div>
      <span class="hidden sm:inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-amber-glow/25 bg-amber-glow/10 text-amber-glow">
        <x-icon name="ship" :size="16" />
      </span>
    </div>

    <div class="rounded-2xl bg-[#0B1222] border border-indigo-glow/20 px-3.5 py-2.5 flex items-center justify-between gap-2.5 min-w-0">
      <div class="min-w-0">
        <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 truncate">{{ __('Tax & Port (:pct%)', ['pct' => $portPctLabel]) }}</div>
        <div class="mt-0.5 font-mono tabular-nums text-base sm:text-lg xl:text-xl font-bold text-[#A5B4FC] truncate">
          {{ $fmt((float) $portDues) }}
        </div>
      </div>
      <span class="hidden sm:inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-indigo-glow/25 bg-indigo-glow/10 text-indigo-glow">
        <x-icon name="globe" :size="16" />
      </span>
    </div>
  </section>

  @if(($totalRefunded ?? 0) > 0 || ($totalDemurrage ?? 0) > 0)
    <x-ui.alert type="info" :dismissible="false" class="shrink-0 py-2">
      <span class="text-xs tabular-nums">
        <strong class="font-semibold text-slate-100">{{ __('Dispute Refunds & Demurrage') }}:</strong>
        {{ __('Refunds Issued:') }} <strong class="font-mono text-slate-100">{{ $fmt((float) $totalRefunded) }}</strong>
        &bull; {{ __('Hub Demurrage:') }} <strong class="font-mono text-slate-100">{{ $fmt((float) $totalDemurrage) }}</strong>
      </span>
    </x-ui.alert>
  @endif

  @if(session('info'))
    <x-ui.alert type="info" class="shrink-0 py-2">{{ session('info') }}</x-ui.alert>
  @endif

  <div class="shrink-0 flex flex-wrap items-center justify-between gap-2.5 min-w-0">
    <div class="flex flex-wrap items-center gap-1.5 min-w-0" role="tablist" aria-label="{{ __('Financial Command Tabs') }}">
      <button
        type="button"
        id="finTab-escrow"
        role="tab"
        data-fin-tab="escrow"
        aria-controls="finPanel-escrow"
        aria-selected="{{ $initialTab === 'escrow' ? 'true' : 'false' }}"
        class="adm-tab-pill min-h-[44px] sm:min-h-[36px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $initialTab === 'escrow' ? 'is-active' : '' }}"
      >
        <span>{{ __('Escrow Ledger') }}</span>
        <span class="inline-flex items-center justify-center rounded-full bg-cyan-glow/20 px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none text-[#F8FAFC]">{{ number_format($escrowTotal) }}</span>
      </button>

      <button
        type="button"
        id="finTab-payouts"
        role="tab"
        data-fin-tab="payouts"
        aria-controls="finPanel-payouts"
        aria-selected="{{ $initialTab === 'payouts' ? 'true' : 'false' }}"
        class="adm-tab-pill min-h-[44px] sm:min-h-[36px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $initialTab === 'payouts' ? 'is-active' : '' }}"
      >
        <span>{{ __('Leg Payouts') }}</span>
        <span class="inline-flex items-center justify-center rounded-full bg-cyan-glow/20 px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none text-[#F8FAFC]">{{ number_format($payoutTotal) }}</span>
      </button>

      <button
        type="button"
        id="finTab-refunds"
        role="tab"
        data-fin-tab="refunds"
        aria-controls="finPanel-refunds"
        aria-selected="{{ $initialTab === 'refunds' ? 'true' : 'false' }}"
        class="adm-tab-pill min-h-[44px] sm:min-h-[36px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $initialTab === 'refunds' ? 'is-active' : '' }}"
      >
        {{ __('External refunds') }} <span class="font-mono tabular-nums">{{ $pendingRefunds->total() }}</span>
      </button>

      <button
        type="button"
        id="finTab-splits"
        role="tab"
        data-fin-tab="splits"
        aria-controls="finPanel-splits"
        aria-selected="{{ $initialTab === 'splits' ? 'true' : 'false' }}"
        class="adm-tab-pill min-h-[44px] sm:min-h-[36px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $initialTab === 'splits' ? 'is-active' : '' }}"
      >
        <span>{{ __('Revenue Splits') }}</span>
        <span class="inline-flex items-center justify-center rounded-full bg-cyan-glow/20 px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none text-[#F8FAFC]">{{ number_format($splitTotal) }}</span>
      </button>
    </div>

    <div class="flex flex-wrap items-center gap-2 shrink-0">
      <x-ui.button
        :href="route('admin.reports.export', ['category' => 'escrow'])"
        variant="secondary"
        size="sm"
        icon="file"
        data-fin-export="escrow"
        class="sm:min-h-[36px] rounded-full {{ $initialTab === 'escrow' ? '' : 'hidden' }}"
      >
        {{ __('Export Escrow Ledger CSV') }}
      </x-ui.button>

      <x-ui.button
        :href="route('admin.finance.payouts.export')"
        variant="secondary"
        size="sm"
        icon="file"
        data-fin-export="payouts"
        class="sm:min-h-[36px] rounded-full {{ $initialTab === 'payouts' ? '' : 'hidden' }}"
      >
        {{ __('Export Batch Payout CSV') }}
      </x-ui.button>

      <x-ui.button
        :href="route('admin.finance.index', ['tab' => 'splits', 'export' => 'splits'])"
        variant="secondary"
        size="sm"
        icon="file"
        data-fin-export="splits"
        class="sm:min-h-[36px] rounded-full {{ $initialTab === 'splits' ? '' : 'hidden' }}"
      >
        {{ __('Export Revenue Splits CSV') }}
      </x-ui.button>
    </div>
  </div>

  <section class="adm-table-shell lg:flex-1 lg:min-h-0" aria-label="{{ __('Escrow Ledger') }}">
    <div
      id="finPanel-escrow"
      role="tabpanel"
      aria-labelledby="finTab-escrow"
      data-fin-panel="escrow"
      class="flex flex-col flex-1 min-h-0 {{ $initialTab === 'escrow' ? '' : 'hidden' }}"
    >
      @if(($escrowLedgers ?? collect())->isEmpty())
        <div class="flex-1 min-h-0 flex items-center justify-center p-6">
          <x-ui.empty-state
            icon="shield"
            :title="__('No escrow ledgers recorded yet.')"
            :description="__('No active escrow entries found.')"
          />
        </div>
      @else
        <div class="lg:flex-1 lg:min-h-0 overflow-x-auto lg:overflow-y-auto adm-thin-scroll">
          <table class="cockpit-table-card w-full text-left text-xs text-slate-300 [&_th]:px-3 [&_td]:px-3">
            <thead class="lg:sticky lg:top-0 lg:z-10">
              <tr>
                <th>{{ __('Waybill') }}</th>
                <th>{{ __('Total Held') }}</th>
                <th>{{ __('Milestone 1 (:pct% Gate-In)', ['pct' => $m1PctLabel]) }}</th>
                <th>{{ __('Milestone 2 (:pct% Linehaul Transit)', ['pct' => $m2PctLabel]) }}</th>
                <th>{{ __('Milestone 3 (:pct% Delivery)', ['pct' => $m3PctLabel]) }}</th>
                <th>{{ __('Status') }}</th>
                <th class="text-right">{{ __('Manual Release') }}</th>
              </tr>
            </thead>
            <tbody>
              @foreach($escrowLedgers as $el)
                @php
                  $escrowTone = match ($el->escrow_status) {
                    'FULLY_SETTLED' => 'emerald',
                    'REFUNDED' => 'cyan',
                    'PARTIAL_REFUNDED', 'PARTIALLY_REFUNDED' => 'indigo',
                    'DISPUTE_FROZEN' => 'crimson',
                    default => 'amber',
                  };
                  $bookingCanRelease = $el->cargoBooking
                    && $el->allowsManualMilestone($el->cargoBooking)
                    && ! $el->cargoBooking->shipmentLegs->contains('customs_status', 'CUSTOMS_HOLD');
                  $nextMilestone = $el->milestone_1_released_at ? ($el->milestone_2_released_at ? 3 : 2) : 1;
                  $nextMilestoneLabel = match ($nextMilestone) {
                    1 => __('Milestone 1 (:pct% Gate-In)', ['pct' => $m1PctLabel]),
                    2 => __('Milestone 2 (:pct% Linehaul Transit)', ['pct' => $m2PctLabel]),
                    default => __('Milestone 3 (:pct% Delivery)', ['pct' => $m3PctLabel]),
                  };
                  $nextMilestoneAmount = match ($nextMilestone) {
                    1 => (float) $el->milestone_1_pickup_amount,
                    2 => (float) $el->milestone_2_sailing_amount,
                    default => (float) $el->milestone_3_delivered_amount,
                  };
                  $releaseConfirmMsg = __('Release :milestone (:amount) for waybill :waybill?', [
                    'milestone' => $nextMilestoneLabel,
                    'amount' => $fmt($nextMilestoneAmount),
                    'waybill' => $el->cargoBooking?->tracking_number ?? '-',
                  ]);
                @endphp
                <tr>
                  <td data-label="{{ __('Waybill') }}" class="min-w-0">
                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Waybill') }}</span>
                    <div class="font-mono text-xs font-semibold text-cyan-glow tabular-nums whitespace-nowrap">
                      {{ $el->cargoBooking?->tracking_number ?? '-' }}
                    </div>
                    <div class="text-xs text-slate-400 truncate">{{ $el->cargoBooking?->shipper?->name ?? __('Shipper') }}</div>
                    @if($el->legPayouts->isNotEmpty())
                      <div class="mt-1.5 pt-1.5 border-t border-slate-400/15 space-y-0.5">
                        <div class="text-[11px] font-semibold text-slate-300">{{ __('Operator Split (:pct%):', ['pct' => $operatorPctLabel]) }}</div>
                        @foreach($el->legPayouts as $payout)
                          <div class="text-[11px] text-slate-400 tabular-nums">
                            {{ __('Leg #:order (:type):', ['order' => $payout->shipmentLeg?->sequence_order ?? '?', 'type' => __(ucwords(strtolower(str_replace('_', ' ', (string) ($payout->shipmentLeg?->leg_type ?? 'LEG')))))]) }}
                            <span class="font-mono font-semibold text-slate-100">{{ $fmt((float) $payout->payout_amount_idr) }}</span>
                            &rarr; {{ $payout->operatorProfile?->user?->name ?? $payout->operatorProfile?->employee_id ?? __('Station') }}
                          </div>
                        @endforeach
                      </div>
                    @endif
                  </td>

                  <td data-label="{{ __('Total Held') }}" class="tabular-nums whitespace-nowrap">
                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Total Held') }}</span>
                    <div class="font-mono font-semibold text-slate-100">
                      {{ $fmt((float) $el->total_paid_amount) }}
                    </div>
                    @if($el->refund_transaction_ref || (float) ($el->refunded_amount ?? 0) > 0 || (float) ($el->demurrage_amount ?? 0) > 0)
                      <div class="mt-1 space-y-0.5 text-[11px] text-slate-400">
                        @if($el->refund_transaction_ref)
                          <div>{{ __('Ref:') }} <code class="font-mono text-cyan-glow">{{ $el->refund_transaction_ref }}</code></div>
                        @endif
                        @if($el->approved_refund_amount !== null || $el->refunded_amount !== null)
                          <div class="font-mono">{{ __('Refund amount') }} {{ $fmt((float) ($el->approved_refund_amount ?? $el->refunded_amount)) }}</div>
                        @endif
                        @if($el->refund_transfer_reference)
                          <div>{{ __('Transfer reference') }} <code class="font-mono">{{ $el->refund_transfer_reference }}</code></div>
                        @endif
                        @if((float) ($el->demurrage_amount ?? 0) > 0)
                          <div class="font-mono">{{ __('Demurrage:') }} {{ $fmt((float) $el->demurrage_amount) }}</div>
                        @endif
                      </div>
                    @endif
                  </td>

                  <td data-label="{{ __('Milestone 1 (:pct% Gate-In)', ['pct' => $m1PctLabel]) }}" class="tabular-nums">
                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Milestone 1 (:pct% Gate-In)', ['pct' => $m1PctLabel]) }}</span>
                    <div class="font-mono text-xs font-semibold text-slate-100 whitespace-nowrap">
                      {{ $fmt((float) $el->milestone_1_pickup_amount) }}
                    </div>
                    <div class="mt-1">
                      <x-ui.badge :tone="$el->milestone_1_released_at ? 'emerald' : 'amber'" size="xs">
                        {{ $el->milestone_1_released_at ? __('Released') : __('Locked') }}
                      </x-ui.badge>
                    </div>
                  </td>

                  <td data-label="{{ __('Milestone 2 (:pct% Linehaul Transit)', ['pct' => $m2PctLabel]) }}" class="tabular-nums">
                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Milestone 2 (:pct% Linehaul Transit)', ['pct' => $m2PctLabel]) }}</span>
                    <div class="font-mono text-xs font-semibold text-slate-100 whitespace-nowrap">
                      {{ $fmt((float) $el->milestone_2_sailing_amount) }}
                    </div>
                    <div class="mt-1">
                      <x-ui.badge :tone="$el->milestone_2_released_at ? 'emerald' : 'amber'" size="xs">
                        {{ $el->milestone_2_released_at ? __('Released') : __('Locked') }}
                      </x-ui.badge>
                    </div>
                  </td>

                  <td data-label="{{ __('Milestone 3 (:pct% Delivery)', ['pct' => $m3PctLabel]) }}" class="tabular-nums">
                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Milestone 3 (:pct% Delivery)', ['pct' => $m3PctLabel]) }}</span>
                    <div class="font-mono text-xs font-semibold text-slate-100 whitespace-nowrap">
                      {{ $fmt((float) $el->milestone_3_delivered_amount) }}
                    </div>
                    <div class="mt-1">
                      <x-ui.badge :tone="$el->milestone_3_released_at ? 'emerald' : 'amber'" size="xs">
                        {{ $el->milestone_3_released_at ? __('Released') : __('Locked') }}
                      </x-ui.badge>
                    </div>
                  </td>

                  <td data-label="{{ __('Status') }}">
                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Status') }}</span>
                    <x-ui.badge :tone="$escrowTone" size="xs" dot>
                      {{ $el->refundDisbursementState() ? __('refund.status.' . $el->refundDisbursementState()) : __(str_replace('_', ' ', (string) $el->escrow_status)) }}
                    </x-ui.badge>
                  </td>

                  <td data-label="{{ __('Manual Release') }}" class="text-right">
                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Manual Release') }}</span>
                    @if(in_array($el->escrow_status, ['REFUNDED', 'PARTIAL_REFUNDED', 'PARTIALLY_REFUNDED'], true))
                      <span class="text-xs text-ink-muted">{{ __('refund.status.' . $el->refundDisbursementState()) }}</span>
                    @elseif($el->escrow_status === 'DISPUTE_FROZEN')
                      <span class="text-xs font-semibold text-[#FDA4AF]">{{ __('Frozen') }}</span>
                    @elseif($el->escrow_status === 'FULLY_SETTLED')
                      <span class="text-xs font-semibold text-[#6EE7B7]">{{ __('Settled') }}</span>
                    @elseif(! $bookingCanRelease)
                      <span class="text-xs font-semibold text-[#FCD34D]">{{ __('Held (:status)', ['status' => __(str_replace('_', ' ', (string) ($el->cargoBooking?->cargo_status ?? 'HOLD')))]) }}</span>
                    @else
                      <form
                        method="POST"
                        action="{{ route('admin.finance.escrow.release', $el->id) }}"
                        class="inline-block"
                        onsubmit="return confirm({{ json_encode($releaseConfirmMsg) }});"
                      >
                        @csrf
                        <input type="hidden" name="milestone" value="{{ $nextMilestone }}">
                        <x-ui.button type="submit" variant="emerald" size="sm" class="sm:min-h-[34px]">
                          {{ __('Release Next') }}
                        </x-ui.button>
                      </form>
                    @endif
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>

        @if(method_exists($escrowLedgers, 'hasPages') && $escrowLedgers->hasPages())
          <footer class="shrink-0 px-4 py-2.5 border-t border-slate-400/15 bg-[#09101E]">
            {{ $escrowLedgers->links() }}
          </footer>
        @endif
      @endif
    </div>

    @include('admin.escrow_ledgers.refunds')

    <div
      id="finPanel-payouts"
      role="tabpanel"
      aria-labelledby="finTab-payouts"
      data-fin-panel="payouts"
      class="flex flex-col flex-1 min-h-0 {{ $initialTab === 'payouts' ? '' : 'hidden' }}"
    >
      @if(session('payout_updated') || $errors->hasAny(['disbursement_reference', 'disbursement_notes', 'payout_account']))
        <div class="shrink-0 px-3.5 py-2.5 border-b border-slate-400/15 bg-[#09101E] space-y-2">
          @if(session('payout_updated'))
            <x-ui.alert type="success" class="py-2">{{ session('payout_updated') }}</x-ui.alert>
          @endif
          @if($errors->hasAny(['disbursement_reference', 'disbursement_notes', 'payout_account']))
            <x-ui.alert type="danger" class="py-2">{{ $errors->first() }}</x-ui.alert>
          @endif
        </div>
      @endif

      @if(($legPayouts ?? collect())->isEmpty())
        <div class="flex-1 min-h-0 flex items-center justify-center p-6">
          <x-ui.empty-state
            icon="ship"
            :title="__('No leg payouts allocated yet.')"
            :description="__('No leg payouts allocated yet.')"
          />
        </div>
      @else
        <div class="lg:flex-1 lg:min-h-0 overflow-x-auto lg:overflow-y-auto adm-thin-scroll">
          <table class="cockpit-table-card w-full text-left text-xs text-slate-300 [&_th]:px-3 [&_td]:px-3">
            <thead class="lg:sticky lg:top-0 lg:z-10">
              <tr>
                <th>{{ __('Waybill') }}</th>
                <th>{{ __('Leg') }}</th>
                <th>{{ __('Operator') }}</th>
                <th>{{ __('Payout (:currency)', ['currency' => $activeCurrency]) }}</th>
                <th>{{ __('Status') }}</th>
                <th class="text-right">{{ __('Actions') }}</th>
              </tr>
            </thead>
            <tbody>
              @foreach($legPayouts as $lp)
                @php
                  $payoutState = $lp->payoutState($lp->cargoBooking?->escrowLedger);
                  $maskedAccount = $lp->operatorProfile?->maskedPayoutAccount();
                @endphp
                <tr>
                  <td data-label="{{ __('Waybill') }}" class="font-mono text-xs font-semibold text-cyan-glow tabular-nums whitespace-nowrap">
                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Waybill') }}</span>
                    {{ $lp->cargoBooking?->tracking_number ?? '-' }}
                  </td>
                  <td data-label="{{ __('Leg') }}" class="text-xs font-mono whitespace-nowrap">
                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Leg') }}</span>
                    @if($lp->incident_id)
                      {{ __('Field Cost Incident') }}
                    @else
                      {{ __('Leg #:order (:mode)', ['order' => $lp->shipmentLeg?->sequence_order ?? '-', 'mode' => $lp->shipmentLeg?->transport_mode ? __($lp->shipmentLeg->transport_mode) : '-']) }}
                    @endif
                  </td>
                  <td data-label="{{ __('Operator') }}" class="min-w-0">
                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Operator') }}</span>
                    <div class="font-semibold text-slate-100 truncate">{{ $lp->operatorProfile?->user?->name ?? __('Unassigned') }}</div>
                    @if($maskedAccount)
                      <div class="text-[11px] font-mono text-cyan-glow/90 truncate" title="{{ $maskedAccount }}">{{ $maskedAccount }}</div>
                    @else
                      <div class="text-[11px] font-medium text-[#FCD34D] truncate">{{ __('No bank account on file') }}</div>
                    @endif
                  </td>
                  <td data-label="{{ __('Payout (:currency)', ['currency' => $activeCurrency]) }}" class="font-mono tabular-nums font-semibold text-slate-100 whitespace-nowrap">
                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Payout (:currency)', ['currency' => $activeCurrency]) }}</span>
                    {{ $fmt((float) $lp->payout_amount_idr) }}
                  </td>
                  <td data-label="{{ __('Status') }}">
                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Status') }}</span>
                    <div class="flex flex-col items-start gap-1">
                      <x-ui.badge :status="$payoutState" size="xs">{{ __($payoutState) }}</x-ui.badge>
                      @if($lp->disbursement_reference)
                        <span class="font-mono text-[11px] text-slate-400">{{ $lp->disbursement_reference }}</span>
                      @endif
                    </div>
                  </td>
                  <td data-label="{{ __('Actions') }}" class="text-right">
                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Actions') }}</span>
                    <div class="inline-flex flex-wrap items-center justify-start sm:justify-end gap-2">
                      @if($lp->operatorProfile)
                        <x-ui.button
                          type="button"
                          variant="secondary"
                          size="sm"
                          class="sm:min-h-[34px]"
                          data-fc-toggle="modal"
                          data-fc-target="#payoutAccountModal"
                          data-payout-account-trigger
                          data-action="{{ route('admin.finance.payouts.account', $lp->operatorProfile) }}"
                          data-operator="{{ $lp->operatorProfile?->user?->name ?? __('Operator') }}"
                          data-waybill="{{ $lp->cargoBooking?->tracking_number ?? '-' }}"
                          data-has-account="{{ $maskedAccount ? '1' : '0' }}"
                          data-masked-account="{{ $maskedAccount ?? '' }}"
                        >
                          {{ __('Payout Account') }}
                        </x-ui.button>
                      @endif
                      @if($payoutState === 'READY')
                        <x-ui.button
                          type="button"
                          :variant="$maskedAccount ? 'emerald' : 'secondary'"
                          size="sm"
                          class="sm:min-h-[34px]"
                          :disabled="! $maskedAccount"
                          :title="! $maskedAccount ? __('Configure operator bank account before recording a transfer.') : null"
                          data-fc-toggle="modal"
                          data-fc-target="#recordTransferModal"
                          data-record-transfer-trigger
                          data-action="{{ route('admin.finance.payouts.disburse', $lp) }}"
                          data-operator="{{ $lp->operatorProfile?->user?->name ?? __('Unassigned') }}"
                          data-waybill="{{ $lp->cargoBooking?->tracking_number ?? '-' }}"
                          data-amount="{{ $fmt((float) $lp->payout_amount_idr) }}"
                          data-masked-account="{{ $maskedAccount ?? __('No bank account on file') }}"
                        >
                          {{ __('Record Transfer') }}
                        </x-ui.button>
                      @endif
                    </div>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>

        @if(method_exists($legPayouts, 'hasPages') && $legPayouts->hasPages())
          <footer class="shrink-0 px-4 py-2.5 border-t border-slate-400/15 bg-[#09101E]">
            {{ $legPayouts->links() }}
          </footer>
        @endif
      @endif
    </div>

    <div
      id="finPanel-splits"
      role="tabpanel"
      aria-labelledby="finTab-splits"
      data-fin-panel="splits"
      class="flex flex-col flex-1 min-h-0 {{ $initialTab === 'splits' ? '' : 'hidden' }}"
    >
      @if(($revenueSplits ?? collect())->isEmpty())
        <div class="flex-1 min-h-0 flex items-center justify-center p-6">
          <x-ui.empty-state
            icon="clipboard"
            :title="__('No settled revenue splits yet.')"
            :description="__('No settled revenue splits yet.')"
          />
        </div>
      @else
        <div class="lg:flex-1 lg:min-h-0 overflow-x-auto lg:overflow-y-auto adm-thin-scroll">
          <table class="cockpit-table-card w-full text-left text-xs text-slate-300 [&_th]:px-3 [&_td]:px-3">
            <thead class="lg:sticky lg:top-0 lg:z-10">
              <tr>
                <th>{{ __('Waybill') }}</th>
                <th>{{ __('Gross (:currency)', ['currency' => $activeCurrency]) }}</th>
                <th>{{ __('Operator (:pct%)', ['pct' => $operatorPctLabel]) }}</th>
                <th>{{ __('Platform Fee (:pct%)', ['pct' => $platformPctLabel]) }}</th>
                <th>{{ __('Net Profit') }}</th>
                <th>{{ __('Tax/Port (:pct%)', ['pct' => $portPctLabel]) }}</th>
              </tr>
            </thead>
            <tbody>
              @foreach($revenueSplits as $rs)
                @php
                  $splitTax = (float) ($rs->tax_and_port_dues ?? $rs->tax_port_dues_amount ?? 0);
                  $splitGross = (float) ($rs->gross_amount ?? ((float) $rs->operator_share_amount + (float) $rs->platform_fee_amount + $splitTax));
                  $splitNetProfit = (float) ($rs->net_platform_profit ?? round((float) $rs->platform_fee_amount * 0.75, 2));
                @endphp
                <tr>
                  <td data-label="{{ __('Waybill') }}" class="font-mono text-xs font-semibold text-cyan-glow tabular-nums whitespace-nowrap">
                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Waybill') }}</span>
                    {{ $rs->cargoBooking?->tracking_number ?? '-' }}
                  </td>
                  <td data-label="{{ __('Gross (:currency)', ['currency' => $activeCurrency]) }}" class="font-mono tabular-nums font-semibold text-slate-100 whitespace-nowrap">
                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Gross (:currency)', ['currency' => $activeCurrency]) }}</span>
                    {{ $fmt($splitGross) }}
                  </td>
                  <td data-label="{{ __('Operator (:pct%)', ['pct' => $operatorPctLabel]) }}" class="font-mono tabular-nums text-[#FCD34D] whitespace-nowrap">
                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Operator (:pct%)', ['pct' => $operatorPctLabel]) }}</span>
                    {{ $fmt((float) $rs->operator_share_amount) }}
                  </td>
                  <td data-label="{{ __('Platform Fee (:pct%)', ['pct' => $platformPctLabel]) }}" class="font-mono tabular-nums text-[#6EE7B7] whitespace-nowrap">
                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Platform Fee (:pct%)', ['pct' => $platformPctLabel]) }}</span>
                    {{ $fmt((float) $rs->platform_fee_amount) }}
                  </td>
                  <td data-label="{{ __('Net Profit') }}" class="font-mono tabular-nums text-[#34D399] whitespace-nowrap">
                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Net Profit') }}</span>
                    {{ $fmt($splitNetProfit) }}
                  </td>
                  <td data-label="{{ __('Tax/Port (:pct%)', ['pct' => $portPctLabel]) }}" class="font-mono tabular-nums text-[#A5B4FC] whitespace-nowrap">
                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Tax/Port (:pct%)', ['pct' => $portPctLabel]) }}</span>
                    {{ $fmt($splitTax) }}
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>

        @if(method_exists($revenueSplits, 'hasPages') && $revenueSplits->hasPages())
          <footer class="shrink-0 px-4 py-2.5 border-t border-slate-400/15 bg-[#09101E]">
            {{ $revenueSplits->links() }}
          </footer>
        @endif
      @endif
    </div>
  </section>
</div>

<x-ui.modal id="payoutAccountModal" :data-fc-reopen="$errors->any() && old('_modal') === 'payoutAccountModal' ? '1' : null" :title="__('Update Payout Account')">
  <p id="payoutAccountContext" class="mb-3 text-xs font-mono text-cyan-glow"></p>
  <form id="payoutAccountForm" method="POST" action="{{ old('_modal') === 'payoutAccountModal' && old('_record') ? route('admin.finance.payouts.account', old('_record')) : '#' }}" class="space-y-4">
    @csrf
    @method('PUT')
    <x-ui.input
      id="modal_payout_account"
      :value="old('_modal') === 'payoutAccountModal' ? old('payout_account') : null"
      :error="old('_modal') === 'payoutAccountModal' ? $errors->first('payout_account') : null"
      name="payout_account"
      :label="__('Bank and Account Number')"
      maxlength="120"
      required
    />
    <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-slate-400/15">
      <x-ui.button type="button" variant="secondary" size="sm" data-fc-dismiss="modal">
        {{ __('Cancel') }}
      </x-ui.button>
      <x-ui.button type="submit" variant="primary" size="sm">
        {{ __('Save Account') }}
      </x-ui.button>
    </div>
  </form>
</x-ui.modal>

@php
  $retryTransfer = $errors->any() && old('_modal') === 'recordTransferModal';
  $retryPayout = $retryTransfer ? $legPayouts->firstWhere('id', old('_record')) : null;
@endphp
<x-ui.modal id="recordTransferModal" :data-fc-reopen="$retryTransfer ? '1' : null" :title="__('Record Disbursement Transfer')">
  <p id="recordTransferContext" class="mb-2 text-xs font-mono text-cyan-glow">
    @if($retryPayout)
      {{ $retryPayout->cargoBooking?->tracking_number ?? '-' }} · {{ $retryPayout->operatorProfile?->user?->name ?? __('Unassigned') }} · {{ $fmt((float) $retryPayout->payout_amount_idr) }}
    @endif
  </p>
  <div class="mb-3 rounded-xl border border-slate-400/15 bg-[#09101E] px-3 py-2 text-xs">
    <span class="text-slate-400">{{ __('Destination Bank Account:') }}</span>
    <span id="recordTransferAccount" class="font-mono font-semibold text-slate-100 ml-1">{{ $retryPayout?->operatorProfile?->maskedPayoutAccount() ?? '-' }}</span>
  </div>
  <form id="recordTransferForm" method="POST" action="{{ old('_modal') === 'recordTransferModal' && old('_record') ? route('admin.finance.payouts.disburse', old('_record')) : '#' }}" class="space-y-4">
    @csrf
    <x-ui.input
      id="modal_disbursement_reference"
      :value="old('_modal') === 'recordTransferModal' ? old('disbursement_reference') : null"
      :error="old('_modal') === 'recordTransferModal' ? $errors->first('disbursement_reference') : null"
      name="disbursement_reference"
      :label="__('Transfer Reference')"
      maxlength="120"
      required
    />
    <x-ui.input
      id="modal_disbursement_notes"
      :value="old('_modal') === 'recordTransferModal' ? old('disbursement_notes') : null"
      :error="old('_modal') === 'recordTransferModal' ? $errors->first('disbursement_notes') : null"
      name="disbursement_notes"
      :label="__('Transfer Notes')"
      maxlength="2000"
    />
    <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-slate-400/15">
      <x-ui.button type="button" variant="secondary" size="sm" data-fc-dismiss="modal">
        {{ __('Cancel') }}
      </x-ui.button>
      <x-ui.button type="submit" variant="emerald" size="sm">
        {{ __('Mark Disbursed') }}
      </x-ui.button>
    </div>
  </form>
</x-ui.modal>
@endsection

@push('scripts')
<script>
  (function () {
    const tabs = document.querySelectorAll('[data-fin-tab]');
    const panels = document.querySelectorAll('[data-fin-panel]');
    const exports = document.querySelectorAll('[data-fin-export]');

    function syncTabUrlParam(urlObj, key) {
      if (key === 'escrow') {
        urlObj.searchParams.delete('tab');
      } else {
        urlObj.searchParams.set('tab', key);
      }
    }

    function activateTab(key) {
      tabs.forEach(function (t) {
        const on = t.getAttribute('data-fin-tab') === key;
        t.setAttribute('aria-selected', String(on));
        t.classList.toggle('is-active', on);
      });
      panels.forEach(function (p) {
        p.classList.toggle('hidden', p.getAttribute('data-fin-panel') !== key);
      });
      exports.forEach(function (el) {
        el.classList.toggle('hidden', el.getAttribute('data-fin-export') !== key);
      });
      try {
        const currentUrl = new URL(window.location.href);
        syncTabUrlParam(currentUrl, key);
        if (window.history && typeof window.history.replaceState === 'function') {
          window.history.replaceState(null, '', currentUrl.toString());
        }
        document.querySelectorAll('#finPanel-escrow footer a[href]').forEach(function (link) {
          const linkUrl = new URL(link.getAttribute('href'), window.location.origin);
          syncTabUrlParam(linkUrl, 'escrow');
          link.setAttribute('href', linkUrl.toString());
        });
      } catch (e) {}
    }

    tabs.forEach(function (tab) {
      tab.addEventListener('click', function () {
        activateTab(tab.getAttribute('data-fin-tab'));
      });
    });

    const payoutAccountForm = document.getElementById('payoutAccountForm');
    const payoutAccountContext = document.getElementById('payoutAccountContext');
    const modalPayoutAccountInput = document.getElementById('modal_payout_account');

    const recordTransferForm = document.getElementById('recordTransferForm');
    const recordTransferContext = document.getElementById('recordTransferContext');
    const recordTransferAccount = document.getElementById('recordTransferAccount');
    const modalTransferRefInput = document.getElementById('modal_disbursement_reference');
    const modalTransferNotesInput = document.getElementById('modal_disbursement_notes');

    document.addEventListener('click', function (ev) {
      const accountBtn = ev.target.closest('[data-payout-account-trigger]');
      if (accountBtn && payoutAccountForm) {
        payoutAccountForm.setAttribute('action', accountBtn.dataset.action || '#');
        if (payoutAccountContext) {
          payoutAccountContext.textContent = (accountBtn.dataset.operator || '') + ' · ' + (accountBtn.dataset.waybill || '');
        }
        if (modalPayoutAccountInput) {
          modalPayoutAccountInput.value = '';
          modalPayoutAccountInput.placeholder = accountBtn.dataset.maskedAccount || '';
        }
        return;
      }

      const transferBtn = ev.target.closest('[data-record-transfer-trigger]');
      if (transferBtn && recordTransferForm) {
        recordTransferForm.setAttribute('action', transferBtn.dataset.action || '#');
        if (recordTransferContext) {
          recordTransferContext.textContent = (transferBtn.dataset.waybill || '') + ' · ' + (transferBtn.dataset.operator || '') + ' · ' + (transferBtn.dataset.amount || '');
        }
        if (recordTransferAccount) {
          recordTransferAccount.textContent = transferBtn.dataset.maskedAccount || '-';
        }
        if (modalTransferRefInput) {
          modalTransferRefInput.value = '';
        }
        if (modalTransferNotesInput) {
          modalTransferNotesInput.value = '';
        }
      }
    });
  })();
</script>
@endpush
