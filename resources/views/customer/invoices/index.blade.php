@extends('layouts.dashboard')

@section('title', __('Invoices & Payments'))
@section('align-dashboard-content', '1')
@section('cockpit-viewport', 'lg:h-dvh lg:overflow-hidden')

@php
  $directory = app(\App\Modules\Shared\Services\CountryDirectoryService::class);
  $fx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
  $tz = app(\App\Modules\Shared\Services\UserTimezoneService::class);
  $activeCurrency = $fx->activeCurrency();
  $customerViewer = auth('customer')->user();
  $activeStatus = strtoupper((string) request('status', ''));
  $searchQuery = trim((string) request('search', ''));
  $creditBalanceIdr = (float) ($creditBalanceIdr ?? ($customerViewer?->credit_balance_idr ?? 0));
  $creditLedgers = $creditLedgers ?? collect();
  $filterTabs = [
    ['label' => __('All'), 'status' => null, 'href' => route('customer.invoices.index', array_filter(['search' => $searchQuery !== '' ? $searchQuery : null]))],
    ['label' => __('Unpaid'), 'status' => 'UNPAID', 'href' => route('customer.invoices.index', array_filter(['status' => 'UNPAID', 'search' => $searchQuery !== '' ? $searchQuery : null]))],
    ['label' => __('Settled'), 'status' => 'PAID_SETTLED', 'href' => route('customer.invoices.index', array_filter(['status' => 'PAID_SETTLED', 'search' => $searchQuery !== '' ? $searchQuery : null]))],
    ['label' => __('Refunded'), 'status' => 'REFUNDED', 'href' => route('customer.invoices.index', array_filter(['status' => 'REFUNDED', 'search' => $searchQuery !== '' ? $searchQuery : null]))],
    ['label' => __('Partial Refund'), 'status' => 'PARTIALLY_REFUNDED', 'href' => route('customer.invoices.index', array_filter(['status' => 'PARTIALLY_REFUNDED', 'search' => $searchQuery !== '' ? $searchQuery : null]))],
    ['label' => __('Cancelled'), 'status' => 'CANCELLED', 'href' => route('customer.invoices.index', array_filter(['status' => 'CANCELLED', 'search' => $searchQuery !== '' ? $searchQuery : null]))],
  ];
@endphp

@section('content')
  <div class="flex min-h-0 flex-1 flex-col gap-3 min-w-0">
    @php
      $invoiceKpis = [
        [
          'label' => __('Outstanding Unpaid Invoices'),
          'value' => $fx->convertFromIdr((float) $stats['total_unpaid'], $activeCurrency)['formatted'],
          'meta' => $stats['count_unpaid'] . ' ' . __('pending invoice(s)'),
          'icon' => 'file',
          'badgeClass' => 'bg-amber-50 text-amber-800 border-amber-200',
          'metaClass' => $stats['count_unpaid'] > 0 ? 'text-amber-800' : 'text-ink-muted',
          'href' => route('customer.invoices.index', array_filter(['status' => 'UNPAID', 'search' => $searchQuery !== '' ? $searchQuery : null])),
          'active' => $activeStatus === 'UNPAID',
        ],
        [
          'label' => __('Total Settled Freight'),
          'value' => $fx->convertFromIdr((float) $stats['total_paid'], $activeCurrency)['formatted'],
          'meta' => ($stats['count_paid'] ?? 0) . ' ' . __('settled invoice(s)'),
          'icon' => 'check',
          'badgeClass' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
          'metaClass' => 'text-emerald-700',
          'href' => route('customer.invoices.index', array_filter(['status' => 'PAID_SETTLED', 'search' => $searchQuery !== '' ? $searchQuery : null])),
          'active' => $activeStatus === 'PAID_SETTLED',
        ],
        [
          'label' => __('Refunds & Escrow Adjustments'),
          'value' => $fx->convertFromIdr((float) ($stats['total_refunded'] ?? 0), $activeCurrency)['formatted'],
          'meta' => ($stats['count_refunded'] ?? 0) > 0 ? ($stats['count_refunded'] . ' ' . __('refunded invoice(s)')) : __('No refunds issued'),
          'icon' => 'shield',
          'badgeClass' => 'bg-blue-50 text-blue-700 border-blue-200',
          'metaClass' => 'text-ink-muted',
          'href' => route('customer.invoices.index', array_filter(['status' => 'REFUNDED', 'search' => $searchQuery !== '' ? $searchQuery : null])),
          'active' => $activeStatus === 'REFUNDED',
        ],
      ];
    @endphp
    <div class="grid shrink-0 grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4 min-w-0">
      @foreach ($invoiceKpis as $kpi)
        <a
          href="{{ $kpi['href'] }}"
          class="fc-glass-panel flex min-w-0 flex-col justify-between gap-2.5 px-4 py-3.5 transition hover:border-blue-300 hover:shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 {{ $kpi['active'] ? 'border-blue-500 ring-1 ring-blue-500/30' : '' }}"
        >
          <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-semibold text-ink-secondary">{{ $kpi['label'] }}</span>
            <span class="inline-flex size-8 shrink-0 items-center justify-center rounded-lg border {{ $kpi['badgeClass'] }}">
              <x-icon :name="$kpi['icon']" :size="16" />
            </span>
          </div>
          <strong class="font-display text-xl sm:text-2xl font-bold tracking-tight text-ink-primary tabular-nums break-words">{{ $kpi['value'] }}</strong>
          <span class="text-xs font-medium {{ $kpi['metaClass'] }}">{{ $kpi['meta'] }}</span>
        </a>
      @endforeach

      <a
        href="#credit-wallet"
        onclick="document.getElementById('creditWalletDetails')?.setAttribute('open', 'open')"
        class="fc-glass-panel flex min-w-0 flex-col justify-between gap-2.5 px-4 py-3.5 transition hover:border-emerald-300 hover:shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
      >
        <div class="flex items-center justify-between gap-2">
          <span class="text-xs font-semibold text-ink-secondary">{{ __('Credit Wallet') }}</span>
          <span class="inline-flex size-8 shrink-0 items-center justify-center rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-700">
            <x-icon name="shield" :size="16" />
          </span>
        </div>
        <strong class="font-display text-xl sm:text-2xl font-bold tracking-tight text-emerald-700 tabular-nums break-words">
          {{ $fx->convertFromIdr($creditBalanceIdr, $activeCurrency)['formatted'] }}
        </strong>
        <span class="text-xs font-medium text-ink-muted">
          {{ $creditLedgers->count() > 0 ? __(':count recent ledger entry(ies)', ['count' => $creditLedgers->count()]) : __('Available for checkout') }}
        </span>
      </a>
    </div>

    <x-ui.card :title="__('Consolidated Invoices Ledger')" icon="file" class="flex min-h-0 flex-1 flex-col" padding="p-4 flex flex-1 flex-col min-h-0 overflow-hidden gap-3">
      <x-slot:actions>
        <form method="GET" action="{{ route('customer.invoices.index') }}" class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
          @if($activeStatus !== '' && $activeStatus !== 'ALL')
            <input type="hidden" name="status" value="{{ $activeStatus }}">
          @endif
          <label for="invoiceSearchInput" class="sr-only">{{ __('Search invoices') }}</label>
          <input
            id="invoiceSearchInput"
            type="search"
            name="search"
            value="{{ $searchQuery }}"
            placeholder="{{ __('Search invoice or tracking #...') }}"
            class="fc-input min-h-[38px] w-full sm:w-56 py-1.5 font-mono text-xs"
          >
          <x-ui.button type="submit" variant="secondary" size="sm" icon="search" :aria-label="__('Search invoices')">
            {{ __('Search') }}
          </x-ui.button>
          @if($searchQuery !== '' || ($activeStatus !== '' && $activeStatus !== 'ALL'))
            <x-ui.button
              :href="route('customer.invoices.index', $searchQuery !== '' && $activeStatus !== '' && $activeStatus !== 'ALL' ? ['status' => $activeStatus] : [])"
              variant="ghost"
              size="sm"
              icon="close"
              :aria-label="__('Clear invoice search')"
            >
              {{ __('Clear') }}
            </x-ui.button>
          @endif
        </form>
      </x-slot:actions>

      <div class="flex shrink-0 flex-wrap items-center gap-1.5 min-w-0 max-w-full" role="navigation" aria-label="{{ __('Filter invoices by status') }}">
        @foreach($filterTabs as $tab)
          @php
            $isActive = $tab['status'] === null
              ? (! $activeStatus || $activeStatus === 'ALL')
              : $activeStatus === $tab['status'];
          @endphp
          <a
            href="{{ $tab['href'] }}"
            class="min-h-[36px] inline-flex items-center justify-center rounded-full border px-3.5 py-1.5 text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 {{ $isActive ? 'border-[#0F294A] bg-[#0F294A] text-white shadow-sm' : 'border-[#CBD5E1] bg-white text-[#334155] hover:border-blue-300 hover:bg-slate-50 hover:text-[#0F172A]' }}"
          >
            {{ $tab['label'] }}
          </a>
        @endforeach
      </div>

      <div class="min-h-0 flex-1 overflow-y-auto pr-0.5">
        <x-ui.table card-mobile>
          <x-slot:head>
            <tr>
              <th>{{ __('Invoice Number') }}</th>
              <th>{{ __('Related Booking') }}</th>
              <th>{{ __('Due Date') }}</th>
              <th>{{ __('Total Amount') }}</th>
              <th>{{ __('Status') }}</th>
              <th class="text-right">{{ __('Actions') }}</th>
            </tr>
          </x-slot:head>

          @forelse($invoices as $inv)
            @php
              $isOverdue = \Carbon\Carbon::parse($inv->due_date)->isPast() && $inv->payment_status === 'UNPAID';
              $invOrigHub = $inv->booking?->originHub ?? $inv->booking?->route?->originPort;
              $invDestHub = $inv->booking?->destinationHub ?? $inv->booking?->route?->destinationPort;
              $invOrigLabel = $directory->formatHubLabel($invOrigHub) ?: ($invOrigHub?->name ?? '-');
              $invDestLabel = $directory->formatHubLabel($invDestHub) ?: ($invDestHub?->name ?? '-');
              $invCreditUsed = (float) ($inv->credit_used_idr ?? 0);
              $invPromoDiscount = (float) ($inv->promo_discount_idr ?? 0);
            @endphp
            <tr>
              <td data-label="{{ __('Invoice Number') }}">
                <a
                  href="{{ route('customer.invoices.show', $inv->id) }}"
                  class="inline-flex min-h-[40px] sm:min-h-0 items-center font-mono font-semibold text-blue-700 hover:text-blue-800 hover:underline tabular-nums"
                >
                  {{ $inv->invoice_number }}
                </a>
                <div class="text-xs text-ink-muted tabular-nums">{{ $tz->format($inv->created_at, $customerViewer, 'd M Y') }}</div>
              </td>
              <td data-label="{{ __('Related Booking') }}">
                @if($inv->booking)
                  <a
                    href="{{ route('customer.bookings.show', $inv->booking->id) }}"
                    class="inline-flex min-h-[40px] sm:min-h-0 items-center font-mono text-xs font-semibold text-ink-primary hover:text-blue-700 hover:underline tabular-nums"
                  >
                    {{ $inv->booking->tracking_number }}
                  </a>
                  <div class="text-xs text-ink-muted">
                    {{ $invOrigLabel }} &rarr; {{ $invDestLabel }}
                  </div>
                @else
                  <span class="text-ink-muted">-</span>
                @endif
              </td>
              <td data-label="{{ __('Due Date') }}">
                <span class="font-mono text-xs tabular-nums {{ $isOverdue ? 'font-semibold text-rose-700' : 'text-ink-secondary' }}">
                  {{ \Carbon\Carbon::parse($inv->due_date)->format('d M Y') }}
                </span>
              </td>
              <td data-label="{{ __('Total Amount') }}">
                <span class="font-mono font-semibold text-ink-primary tabular-nums whitespace-nowrap">
                  {{ $fx->convertFromIdr((float) $inv->total_invoice_amount, $activeCurrency)['formatted'] }}
                </span>
                @if($invCreditUsed > 0)
                  <div class="font-mono text-[11px] font-medium text-emerald-700 tabular-nums">
                    + {{ $fx->convertFromIdr($invCreditUsed, $activeCurrency)['formatted'] }} ({{ __('Credit Wallet') }})
                  </div>
                @endif
                @if($invPromoDiscount > 0)
                  <div class="font-mono text-[11px] text-blue-700 tabular-nums">
                    - {{ $fx->convertFromIdr($invPromoDiscount, $activeCurrency)['formatted'] }}@if($inv->promo_code) ({{ $inv->promo_code }})@endif
                  </div>
                @endif
              </td>
              <td data-label="{{ __('Status') }}">
                @if($inv->payment_status === 'PAID_SETTLED')
                  <x-ui.badge tone="emerald" size="xs" dot>{{ __('Paid') }}</x-ui.badge>
                @elseif($inv->isRefundedOrPartial())
                  <x-ui.badge :tone="$inv->refundDisbursementState() === 'pending' ? 'amber' : 'cyan'" size="xs" dot>
                    {{ __('refund.status.' . $inv->refundDisbursementState()) }}
                  </x-ui.badge>
                @elseif($inv->payment_status === 'CANCELLED')
                  <x-ui.badge tone="crimson" size="xs" dot>{{ __('Cancelled') }}</x-ui.badge>
                @elseif($inv->payment_status === 'UNPAID')
                  <x-ui.badge tone="amber" size="xs" dot>{{ __('Unpaid') }}</x-ui.badge>
                @else
                  <x-ui.badge tone="slate" size="xs">{{ __(str_replace('_', ' ', (string) $inv->payment_status)) }}</x-ui.badge>
                @endif
              </td>
              <td data-label="{{ __('Actions') }}" class="text-right">
                <div class="inline-flex items-center justify-end gap-1.5">
                  <x-ui.button :href="route('customer.invoices.show', $inv->id)" :variant="$inv->payment_status === 'UNPAID' ? 'primary' : 'secondary'" size="sm">
                    {{ $inv->payment_status === 'UNPAID' ? __('Pay') : __('View') }}
                  </x-ui.button>
                  <x-ui.button
                    :href="route('customer.invoices.pdf', $inv->id)"
                    variant="ghost"
                    size="sm"
                    icon="file"
                    :aria-label="__('Download PDF for') . ' ' . $inv->invoice_number"
                  >
                    PDF
                  </x-ui.button>
                </div>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="6" class="py-6">
                <x-ui.empty-state
                  icon="file"
                  :title="__('No invoices found')"
                  :description="__('No invoices found in your record for the selected filter.')"
                />
              </td>
            </tr>
          @endforelse
        </x-ui.table>
      </div>

      @if($invoices->hasPages())
        <div class="shrink-0 border-t border-border-subtle pt-3">
          {{ $invoices->links() }}
        </div>
      @endif
    </x-ui.card>

    <section id="credit-wallet" class="shrink-0 scroll-mt-20">
      <details id="creditWalletDetails" class="fc-glass-panel px-4 py-3" @if(request()->boolean('wallet')) open @endif>
        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 text-sm font-semibold text-ink-primary">
          <span class="inline-flex items-center gap-2">
            <x-icon name="shield" :size="16" class="text-emerald-700" />
            <span>{{ __('Credit Wallet Ledger History') }}</span>
            <x-ui.badge tone="emerald" size="xs">{{ $fx->convertFromIdr($creditBalanceIdr, $activeCurrency)['formatted'] }}</x-ui.badge>
          </span>
          <span class="text-xs font-medium text-blue-700">{{ __('Toggle History') }} ({{ $creditLedgers->count() }})</span>
        </summary>

        <div class="mt-3 max-h-56 overflow-y-auto">
          @if($creditLedgers->isEmpty())
            <p class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-xs text-ink-muted">
              {{ __('No credit wallet transactions recorded yet.') }}
            </p>
          @else
            <x-ui.table dense card-mobile>
              <x-slot:head>
                <tr>
                  <th>{{ __('Date') }}</th>
                  <th>{{ __('Type') }}</th>
                  <th>{{ __('Description') }}</th>
                  <th class="text-right">{{ __('Amount') }}</th>
                  <th class="text-right">{{ __('Balance After') }}</th>
                </tr>
              </x-slot:head>
              @foreach($creditLedgers as $entry)
                @php
                  $entryAmt = (float) $entry->amount_idr;
                  $isPositive = $entryAmt >= 0;
                @endphp
                <tr>
                  <td data-label="{{ __('Date') }}" class="font-mono text-xs text-ink-muted tabular-nums whitespace-nowrap">
                    {{ $tz->format($entry->created_at, $customerViewer, 'd M Y, H:i') }}
                  </td>
                  <td data-label="{{ __('Type') }}">
                    <x-ui.badge :tone="$isPositive ? 'emerald' : 'amber'" size="xs">{{ __(str_replace('_', ' ', (string) $entry->entry_type)) }}</x-ui.badge>
                  </td>
                  <td data-label="{{ __('Description') }}" class="text-xs text-ink-secondary">{{ __((string) $entry->description) }}</td>
                  <td data-label="{{ __('Amount') }}" class="text-right font-mono text-xs font-semibold tabular-nums whitespace-nowrap {{ $isPositive ? 'text-emerald-700' : 'text-rose-700' }}">
                    {{ $isPositive ? '+' : '-' }} {{ $fx->convertFromIdr(abs($entryAmt), $activeCurrency)['formatted'] }}
                  </td>
                  <td data-label="{{ __('Balance After') }}" class="text-right font-mono text-xs text-ink-primary tabular-nums whitespace-nowrap">
                    {{ $fx->convertFromIdr((float) $entry->balance_after_idr, $activeCurrency)['formatted'] }}
                  </td>
                </tr>
              @endforeach
            </x-ui.table>
          @endif
        </div>
      </details>
    </section>
  </div>
@endsection
