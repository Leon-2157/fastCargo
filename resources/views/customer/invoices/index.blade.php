@extends('layouts.dashboard')

@section('title', 'Invoices & Payments')
@section('align-dashboard-content', '1')
@section('cockpit-viewport', 'lg:h-dvh lg:overflow-hidden')

@php
  $directory = app(\App\Modules\Shared\Services\CountryDirectoryService::class);
  $fx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
  $activeCurrency = $fx->activeCurrency();
  $activeStatus = request('status');
  $filterTabs = [
    ['label' => 'All', 'status' => null, 'href' => route('customer.invoices.index')],
    ['label' => 'Unpaid', 'status' => 'UNPAID', 'href' => route('customer.invoices.index', ['status' => 'UNPAID'])],
    ['label' => 'Settled', 'status' => 'PAID_SETTLED', 'href' => route('customer.invoices.index', ['status' => 'PAID_SETTLED'])],
    ['label' => 'Refunded', 'status' => 'REFUNDED', 'href' => route('customer.invoices.index', ['status' => 'REFUNDED'])],
    ['label' => 'Partial Refund', 'status' => 'PARTIALLY_REFUNDED', 'href' => route('customer.invoices.index', ['status' => 'PARTIALLY_REFUNDED'])],
  ];
@endphp

@section('content')
  <div class="flex min-h-0 flex-1 flex-col gap-3 min-w-0">
    <div class="grid shrink-0 grid-cols-1 gap-3 md:grid-cols-3 min-w-0">
      <x-ui.kpi
        label="Outstanding Unpaid Invoices"
        :value="$fx->convertFromIdr((float) $stats['total_unpaid'], $activeCurrency)['formatted']"
        :trend="$stats['count_unpaid'] . ' pending invoice(s)'"
        trend-tone="amber"
        tone="amber"
        icon="file"
      />
      <x-ui.kpi
        label="Total Settled Freight"
        :value="$fx->convertFromIdr((float) $stats['total_paid'], $activeCurrency)['formatted']"
        :trend="($stats['count_paid'] ?? 0) . ' settled invoice(s)'"
        trend-tone="emerald"
        tone="emerald"
        icon="check"
      />
      <x-ui.kpi
        label="Refunds & Escrow Adjustments"
        :value="$fx->convertFromIdr((float) ($stats['total_refunded'] ?? 0), $activeCurrency)['formatted']"
        :trend="($stats['count_refunded'] ?? 0) > 0 ? ($stats['count_refunded'] . ' refunded invoice(s)') : 'No refunds issued'"
        trend-tone="cyan"
        tone="cyan"
        icon="shield"
      />
    </div>

    <x-ui.card title="Consolidated Invoices Ledger" icon="file" class="flex min-h-0 flex-1 flex-col" padding="p-4 flex flex-1 flex-col min-h-0 overflow-hidden">
      <x-slot:actions>
        <div class="flex flex-wrap items-center gap-1.5" role="navigation" aria-label="Filter invoices by status">
          @foreach($filterTabs as $tab)
            @php
              $isActive = $tab['status'] === null
                ? (! $activeStatus || $activeStatus === 'ALL')
                : $activeStatus === $tab['status'];
            @endphp
            <a
              href="{{ $tab['href'] }}"
              class="min-h-[36px] inline-flex items-center justify-center rounded-lg border px-3 py-1.5 text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $isActive ? 'border-border-strong bg-cyan-glow/15 text-cyan-glow' : 'border-border-subtle bg-surface-2/80 text-ink-secondary hover:text-ink-primary hover:bg-surface-3' }}"
            >
              {{ $tab['label'] }}
            </a>
          @endforeach
        </div>
      </x-slot:actions>

      <div class="min-h-0 flex-1 overflow-y-auto pr-0.5">
        <x-ui.table card-mobile>
          <x-slot:head>
            <tr>
              <th>Invoice Number</th>
              <th>Related Booking</th>
              <th>Due Date</th>
              <th>Total Amount</th>
              <th>Status</th>
              <th class="text-right">Actions</th>
            </tr>
          </x-slot:head>

          @forelse($invoices as $inv)
            @php
              $isOverdue = \Carbon\Carbon::parse($inv->due_date)->isPast() && $inv->payment_status === 'UNPAID';
              $invOrigHub = $inv->booking?->originHub ?? $inv->booking?->route?->originPort;
              $invDestHub = $inv->booking?->destinationHub ?? $inv->booking?->route?->destinationPort;
              $invOrigLabel = $directory->formatHubLabel($invOrigHub) ?: ($invOrigHub?->name ?? '—');
              $invDestLabel = $directory->formatHubLabel($invDestHub) ?: ($invDestHub?->name ?? '—');
            @endphp
            <tr>
              <td>
                <a
                  href="{{ route('customer.invoices.show', $inv->id) }}"
                  class="inline-flex min-h-[40px] sm:min-h-0 items-center font-mono font-semibold text-cyan-glow hover:underline tabular-nums"
                >
                  {{ $inv->invoice_number }}
                </a>
                <div class="text-xs text-ink-muted tabular-nums">{{ $inv->created_at->format('d M Y') }}</div>
              </td>
              <td>
                @if($inv->booking)
                  <a
                    href="{{ route('customer.bookings.show', $inv->booking->id) }}"
                    class="inline-flex min-h-[40px] sm:min-h-0 items-center font-mono text-xs font-semibold text-ink-primary hover:text-cyan-glow hover:underline tabular-nums"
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
              <td>
                <span class="font-mono text-xs tabular-nums {{ $isOverdue ? 'font-semibold text-[#FDA4AF]' : 'text-ink-secondary' }}">
                  {{ \Carbon\Carbon::parse($inv->due_date)->format('d M Y') }}
                </span>
              </td>
              <td>
                <span class="font-mono font-semibold text-ink-primary tabular-nums whitespace-nowrap">
                  {{ $fx->convertFromIdr((float) $inv->total_invoice_amount, $activeCurrency)['formatted'] }}
                </span>
              </td>
              <td>
                @if($inv->payment_status === 'PAID_SETTLED')
                  <x-ui.badge tone="emerald" size="xs" dot>Paid</x-ui.badge>
                @elseif($inv->payment_status === 'REFUNDED')
                  <x-ui.badge tone="cyan" size="xs" dot>Refunded</x-ui.badge>
                @elseif($inv->payment_status === 'PARTIALLY_REFUNDED')
                  <x-ui.badge tone="indigo" size="xs" dot>Partially Refunded</x-ui.badge>
                @elseif($inv->payment_status === 'CANCELLED')
                  <x-ui.badge tone="crimson" size="xs" dot>Cancelled</x-ui.badge>
                @elseif($inv->payment_status === 'UNPAID')
                  <x-ui.badge tone="amber" size="xs" dot>Unpaid</x-ui.badge>
                @else
                  <x-ui.badge tone="slate" size="xs">{{ str_replace('_', ' ', $inv->payment_status) }}</x-ui.badge>
                @endif
              </td>
              <td class="text-right">
                <div class="inline-flex items-center justify-end gap-1.5">
                  <x-ui.button :href="route('customer.invoices.show', $inv->id)" :variant="$inv->payment_status === 'UNPAID' ? 'primary' : 'secondary'" size="sm">
                    {{ $inv->payment_status === 'UNPAID' ? 'Pay' : 'View' }}
                  </x-ui.button>
                  <x-ui.button
                    :href="route('customer.invoices.pdf', $inv->id)"
                    variant="ghost"
                    size="sm"
                    icon="file"
                    aria-label="Download PDF for {{ $inv->invoice_number }}"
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
                  title="No invoices found"
                  description="No invoices found in your record for the selected filter."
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
  </div>
@endsection
