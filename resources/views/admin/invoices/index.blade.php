@extends('layouts.dashboard')

@section('title', __('Master Invoices Ledger'))
@section('admin-viewport-lock', '1')

@section('content')
@inject('fx', 'App\Modules\Shared\Services\ExchangeRateService')
@php
  $activeCurrency = $fx->activeCurrency();
  $fmt = fn (float $amount): string => $fx->convertFromIdr($amount, $activeCurrency)['formatted'];
  $activeStatus = strtoupper((string) request('status', ''));
  $isAllActive = ! $activeStatus || $activeStatus === 'ALL';
  $isUnpaidActive = $activeStatus === 'UNPAID';
  $isOverdueActive = $activeStatus === 'OVERDUE';
  $isSettledActive = $activeStatus === 'PAID_SETTLED';
  $isRefundedActive = $activeStatus === 'REFUNDED';
  $isPartialRefundActive = $activeStatus === 'PARTIALLY_REFUNDED';
  $isCancelledActive = $activeStatus === 'CANCELLED';
@endphp

<div class="w-full min-w-0 flex flex-col gap-3 lg:flex-1 lg:min-h-0">
  <span class="sr-only">{{ __('Master Invoices Governance Ledger') }}</span>

  @if(session('info'))
    <x-ui.alert type="info" class="shrink-0">{{ session('info') }}</x-ui.alert>
  @endif

  <section class="adm-table-shell lg:flex-1 lg:min-h-0" aria-label="{{ __('Consolidated Invoices Ledger') }}">
    <header class="shrink-0 px-3.5 sm:px-4 py-2.5 border-b border-slate-400/15 bg-[#09101E] flex flex-col xl:flex-row xl:items-center xl:justify-between gap-2.5 min-w-0">
      <div class="flex flex-wrap items-center gap-1.5 min-w-0" role="group" aria-label="{{ __('Invoice status filter') }}">
        <a
          href="{{ route('admin.invoices.index', ['search' => request('search')]) }}"
          class="adm-tab-pill min-h-[44px] sm:min-h-[34px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $isAllActive ? 'is-active' : '' }}"
          @if($isAllActive) aria-current="page" @endif
        >
          <span>{{ __('All') }}</span>
          @if($isAllActive)
            <span class="inline-flex items-center justify-center rounded-full bg-cyan-glow/20 px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none text-[#F8FAFC]">{{ number_format($invoices->total()) }}</span>
          @endif
        </a>
        <a
          href="{{ route('admin.invoices.index', ['status' => 'UNPAID', 'search' => request('search')]) }}"
          class="adm-tab-pill min-h-[44px] sm:min-h-[34px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $isUnpaidActive ? 'is-active' : '' }}"
          @if($isUnpaidActive) aria-current="page" @endif
        >
          <span>{{ __('Unpaid') }}</span>
          @if($isUnpaidActive)
            <span class="inline-flex items-center justify-center rounded-full bg-cyan-glow/20 px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none text-[#F8FAFC]">{{ number_format($invoices->total()) }}</span>
          @endif
        </a>
        <a
          href="{{ route('admin.invoices.index', ['status' => 'OVERDUE', 'search' => request('search')]) }}"
          class="adm-tab-pill min-h-[44px] sm:min-h-[34px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $isOverdueActive ? 'is-active' : '' }}"
          @if($isOverdueActive) aria-current="page" @endif
        >
          <span>{{ __('Overdue') }}</span>
          @if($isOverdueActive)
            <span class="inline-flex items-center justify-center rounded-full bg-cyan-glow/20 px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none text-[#F8FAFC]">{{ number_format($invoices->total()) }}</span>
          @endif
        </a>
        <a
          href="{{ route('admin.invoices.index', ['status' => 'PAID_SETTLED', 'search' => request('search')]) }}"
          class="adm-tab-pill min-h-[44px] sm:min-h-[34px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $isSettledActive ? 'is-active' : '' }}"
          @if($isSettledActive) aria-current="page" @endif
        >
          <span>{{ __('Settled') }}</span>
          @if($isSettledActive)
            <span class="inline-flex items-center justify-center rounded-full bg-cyan-glow/20 px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none text-[#F8FAFC]">{{ number_format($invoices->total()) }}</span>
          @endif
        </a>
        <a
          href="{{ route('admin.invoices.index', ['status' => 'REFUNDED', 'search' => request('search')]) }}"
          class="adm-tab-pill min-h-[44px] sm:min-h-[34px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $isRefundedActive ? 'is-active' : '' }}"
          @if($isRefundedActive) aria-current="page" @endif
        >
          <span>{{ __('Refunded') }}</span>
          @if($isRefundedActive)
            <span class="inline-flex items-center justify-center rounded-full bg-cyan-glow/20 px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none text-[#F8FAFC]">{{ number_format($invoices->total()) }}</span>
          @endif
        </a>
        <a
          href="{{ route('admin.invoices.index', ['status' => 'PARTIALLY_REFUNDED', 'search' => request('search')]) }}"
          class="adm-tab-pill min-h-[44px] sm:min-h-[34px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $isPartialRefundActive ? 'is-active' : '' }}"
          @if($isPartialRefundActive) aria-current="page" @endif
        >
          <span>{{ __('Partial Refund') }}</span>
          @if($isPartialRefundActive)
            <span class="inline-flex items-center justify-center rounded-full bg-cyan-glow/20 px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none text-[#F8FAFC]">{{ number_format($invoices->total()) }}</span>
          @endif
        </a>
        <a
          href="{{ route('admin.invoices.index', ['status' => 'CANCELLED', 'search' => request('search')]) }}"
          class="adm-tab-pill min-h-[44px] sm:min-h-[34px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $isCancelledActive ? 'is-active' : '' }}"
          @if($isCancelledActive) aria-current="page" @endif
        >
          <span>{{ __('Cancelled') }}</span>
          @if($isCancelledActive)
            <span class="inline-flex items-center justify-center rounded-full bg-cyan-glow/20 px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none text-[#F8FAFC]">{{ number_format($invoices->total()) }}</span>
          @endif
        </a>
      </div>

      <form method="GET" action="{{ route('admin.invoices.index') }}" class="flex flex-wrap sm:flex-nowrap items-center gap-2 min-w-0">
        @if($activeStatus)
          <input type="hidden" name="status" value="{{ $activeStatus }}">
        @endif
        <label for="invoiceSearchInput" class="sr-only">{{ __('Search invoices') }}</label>
        <input
          id="invoiceSearchInput"
          type="text"
          name="search"
          class="fc-input min-h-[44px] sm:min-h-[36px] w-full sm:w-56 text-xs"
          placeholder="{{ __('Invoice #, shipper, or resi...') }}"
          value="{{ request('search') }}"
        >
        <x-ui.button type="submit" variant="primary" size="sm" icon="search" class="sm:min-h-[36px]">{{ __('Filter') }}</x-ui.button>
        @if(request('search'))
          <x-ui.button
            :href="route('admin.invoices.index', ['status' => $activeStatus])"
            variant="secondary"
            size="sm"
            icon="close"
            class="sm:min-h-[36px] sm:min-w-[36px]"
            :aria-label="__('Clear invoice search')"
          />
        @endif
      </form>
    </header>

    @if($invoices->isEmpty())
      <div class="flex-1 min-h-0 flex items-center justify-center p-6">
        <x-ui.empty-state
          icon="file"
          :title="__('No matching invoices')"
          :description="__('No invoices match the current filter criteria.')"
        />
      </div>
    @else
      <div class="lg:flex-1 lg:min-h-0 overflow-x-auto lg:overflow-y-auto adm-thin-scroll">
        <table class="cockpit-table-card w-full text-left text-xs text-slate-300 [&_th]:px-3 [&_td]:px-3">
          <thead class="lg:sticky lg:top-0 lg:z-10">
            <tr>
              <th>{{ __('Invoice Number') }}</th>
              <th>{{ __('Shipper Account') }}</th>
              <th>{{ __('Booking Resi') }}</th>
              <th>{{ __('Total Amount (:currency)', ['currency' => $activeCurrency]) }}</th>
              <th>{{ __('Due Date') }}</th>
              <th>{{ __('Status') }}</th>
              <th class="text-right">{{ __('Reconciliation & Actions') }}</th>
            </tr>
          </thead>
          <tbody>
            @foreach($invoices as $inv)
              @php
                $shipper = $inv->user ?? $inv->booking?->shipper;
                $invTone = match($inv->payment_status) {
                  'PAID_SETTLED' => 'emerald',
                  'REFUNDED' => 'cyan',
                  'PARTIALLY_REFUNDED' => 'indigo',
                  'CANCELLED' => 'crimson',
                  default => 'amber',
                };
              @endphp
              <tr>
                <td data-label="{{ __('Invoice Number') }}">
                  <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Invoice Number') }}</span>
                  <a href="{{ route('admin.invoices.show', $inv->id) }}" class="inline-flex min-h-[44px] sm:min-h-0 items-center font-mono font-bold text-cyan-glow hover:underline tabular-nums whitespace-nowrap">
                    {{ $inv->invoice_number }}
                  </a>
                </td>
                <td data-label="{{ __('Shipper Account') }}" class="min-w-0 max-w-[180px]">
                  <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Shipper Account') }}</span>
                  <div class="font-semibold text-slate-100 truncate">{{ $shipper?->name ?? __('Shipper') }}</div>
                  <div class="text-xs text-slate-400 truncate">{{ $shipper?->email ?? '-' }}</div>
                </td>
                <td data-label="{{ __('Booking Resi') }}">
                  <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Booking Resi') }}</span>
                  @if($inv->booking)
                    <a
                      href="{{ route('admin.shipments.show', $inv->booking->id) }}"
                      class="inline-flex min-h-[44px] sm:min-h-0 items-center rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
                    >
                      <x-ui.badge tone="slate" size="xs" class="font-mono hover:border-cyan-glow/50 hover:text-cyan-glow transition">{{ $inv->booking->tracking_number }}</x-ui.badge>
                    </a>
                  @else
                    <span class="text-slate-400">-</span>
                  @endif
                </td>
                <td data-label="{{ __('Total Amount (:currency)', ['currency' => $activeCurrency]) }}" class="font-mono font-semibold text-slate-100 tabular-nums whitespace-nowrap">
                  <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Total Amount (:currency)', ['currency' => $activeCurrency]) }}</span>
                  {{ $fmt((float) $inv->total_invoice_amount) }}
                </td>
                <td data-label="{{ __('Due Date') }}" class="font-mono text-xs text-slate-300 tabular-nums whitespace-nowrap">
                  <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Due Date') }}</span>
                  {{ $inv->due_date ? \Carbon\Carbon::parse($inv->due_date)->format('d M Y') : '-' }}
                </td>
                <td data-label="{{ __('Status') }}">
                  <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Status') }}</span>
                  <x-ui.badge :tone="$invTone" size="xs" dot>
                    {{ $inv->refundDisbursementState() ? __('refund.status.' . $inv->refundDisbursementState()) : __(str_replace('_', ' ', $inv->payment_status)) }}
                  </x-ui.badge>
                </td>
                <td data-label="{{ __('Reconciliation & Actions') }}" class="text-right">
                  <div class="inline-flex flex-wrap items-center justify-start sm:justify-end gap-2">
                    <x-ui.button :href="route('admin.invoices.show', $inv->id)" variant="secondary" size="sm" class="sm:min-h-[34px]">
                      {{ __('Inspect') }}
                    </x-ui.button>

                    @if(in_array($inv->payment_status, ['UNPAID', 'PENDING', 'OVERDUE', 'PARTIALLY_PAID'], true))
                      <form
                        method="POST"
                        action="{{ route('admin.invoices.markPaid', $inv->id) }}"
                        onsubmit="return confirm({{ json_encode(__('Override & mark this invoice as PAID (wire settlement)?')) }});"
                      >
                        @csrf
                        <x-ui.button type="submit" variant="emerald" size="sm" icon="check" class="sm:min-h-[34px]">
                          {{ __('Mark Paid') }}
                        </x-ui.button>
                      </form>
                    @elseif($inv->payment_status === 'CANCELLED')
                      <span class="text-xs font-semibold text-[#FDA4AF]">{{ __('Cancelled') }}</span>
                    @elseif(!$inv->isRefundedOrPartial())
                      <span class="text-xs font-semibold text-[#6EE7B7]">{{ __('Settled') }}</span>
                    @endif
                  </div>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>

      @if($invoices->hasPages())
        <footer class="shrink-0 px-4 py-2.5 lg:pr-[225px] border-t border-slate-400/15 bg-[#09101E]">
          {{ $invoices->links() }}
        </footer>
      @endif
    @endif
  </section>
</div>
@endsection
