@extends('layouts.dashboard')

@section('title', 'Invoices & Payments')

@php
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
  <x-layout.page-header
    title="Invoices & Payments"
    subtitle="Consolidated freight billing ledger, escrow status, and downloadable tax receipts."
  />

  <div class="grid grid-cols-1 md:grid-cols-3 gap-4 min-w-0">
    <x-ui.kpi
      label="Outstanding Unpaid Invoices"
      :value="'IDR ' . number_format($stats['total_unpaid'], 0, ',', '.')"
      :trend="$stats['count_unpaid'] . ' pending invoice(s)'"
      trend-tone="amber"
      tone="amber"
      icon="file"
    />
    <x-ui.kpi
      label="Total Settled Freight"
      :value="'IDR ' . number_format($stats['total_paid'], 0, ',', '.')"
      trend="Paid via Direct QRIS / Wire"
      trend-tone="emerald"
      tone="emerald"
      icon="check"
    />
    <x-ui.kpi
      label="Tax & Port Dues Coverage"
      value="100% Compliant"
      trend="ASEAN single-window customs aligned"
      trend-tone="cyan"
      tone="cyan"
      icon="shield"
    />
  </div>

  <x-ui.card title="Consolidated Invoices Ledger" icon="file" padding="p-4">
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
            class="min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-xl border px-3 py-2 text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $isActive ? 'border-border-strong bg-cyan-glow/15 text-cyan-glow' : 'border-border-subtle bg-surface-2/80 text-ink-secondary hover:text-ink-primary hover:bg-surface-3' }}"
          >
            {{ $tab['label'] }}
          </a>
        @endforeach
      </div>
    </x-slot:actions>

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
        @endphp
        <tr>
          <td>
            <a
              href="{{ route('customer.invoices.show', $inv->id) }}"
              class="inline-flex min-h-[44px] sm:min-h-0 items-center font-mono font-semibold text-cyan-glow hover:underline tabular-nums"
            >
              {{ $inv->invoice_number }}
            </a>
            <div class="text-xs text-ink-muted tabular-nums">{{ $inv->created_at->format('d M Y') }}</div>
          </td>
          <td>
            @if($inv->booking)
              @php
                $invOriginId = $inv->booking->route?->origin_port_id ?? $inv->booking->origin_hub_id ?? '-';
                $invDestId = $inv->booking->route?->destination_port_id ?? $inv->booking->destination_hub_id ?? '-';
              @endphp
              <a
                href="{{ route('customer.bookings.show', $inv->booking->id) }}"
                class="inline-flex min-h-[44px] sm:min-h-0 items-center font-mono text-xs font-semibold text-ink-primary hover:text-cyan-glow hover:underline tabular-nums"
              >
                {{ $inv->booking->tracking_number }}
              </a>
              <div class="font-mono text-xs text-ink-muted">
                {{ $invOriginId }} &rarr; {{ $invDestId }}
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
            <span class="font-mono font-semibold text-ink-primary tabular-nums">
              IDR {{ number_format($inv->total_invoice_amount, 0, ',', '.') }}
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
              <x-ui.badge tone="slate" size="xs">{{ $inv->payment_status }}</x-ui.badge>
            @endif
          </td>
          <td class="text-right">
            <div class="inline-flex items-center justify-end gap-1.5">
              <x-ui.button :href="route('customer.invoices.show', $inv->id)" variant="secondary" size="sm">
                View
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

      @if($invoices->hasPages())
        <x-slot:pagination>
          {{ $invoices->links() }}
        </x-slot:pagination>
      @endif
    </x-ui.table>
  </x-ui.card>
@endsection
