@extends('layouts.dashboard')

@section('title', 'Master Invoices Ledger')

@section('content')
@php $activeStatus = request('status'); @endphp

<div class="space-y-5 min-w-0">
  <x-layout.page-header
    title="Master Invoices Governance Ledger"
    subtitle="Platform-wide billing records, payment reconciliation, and QRIS settlement statuses."
    :badge="$invoices->total() . ' Invoices'"
    badge-tone="cyan"
  />

  @if(session('info'))
    <x-ui.alert type="info">{{ session('info') }}</x-ui.alert>
  @endif

  <x-ui.card title="Consolidated Invoices Ledger" icon="file" padding="p-4 sm:p-5">
    <x-slot:actions>
      <div class="flex flex-wrap items-center gap-2">
        <form method="GET" action="{{ route('admin.invoices.index') }}" class="flex items-center gap-2">
          @if($activeStatus)
            <input type="hidden" name="status" value="{{ $activeStatus }}">
          @endif
          <label for="invoiceSearchInput" class="sr-only">Search invoices</label>
          <input
            id="invoiceSearchInput"
            type="text"
            name="search"
            class="fc-input min-h-[44px] w-48 sm:w-60 text-xs"
            placeholder="Invoice #, shipper, or resi..."
            value="{{ request('search') }}"
          >
          <x-ui.button type="submit" variant="primary" size="sm" icon="search">Filter</x-ui.button>
          @if(request('search'))
            <x-ui.button
              :href="route('admin.invoices.index', ['status' => $activeStatus])"
              variant="secondary"
              size="sm"
              icon="close"
              aria-label="Clear invoice search"
            />
          @endif
        </form>

        <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Invoice status filter">
          <x-ui.button
            :href="route('admin.invoices.index', ['search' => request('search')])"
            :variant="!$activeStatus || $activeStatus === 'ALL' ? 'primary' : 'secondary'"
            size="sm"
          >All</x-ui.button>
          <x-ui.button
            :href="route('admin.invoices.index', ['status' => 'UNPAID', 'search' => request('search')])"
            :variant="$activeStatus === 'UNPAID' ? 'amber' : 'secondary'"
            size="sm"
          >Unpaid</x-ui.button>
          <x-ui.button
            :href="route('admin.invoices.index', ['status' => 'PAID_SETTLED', 'search' => request('search')])"
            :variant="$activeStatus === 'PAID_SETTLED' ? 'emerald' : 'secondary'"
            size="sm"
          >Settled</x-ui.button>
          <x-ui.button
            :href="route('admin.invoices.index', ['status' => 'REFUNDED', 'search' => request('search')])"
            :variant="$activeStatus === 'REFUNDED' ? 'primary' : 'secondary'"
            size="sm"
          >Refunded</x-ui.button>
          <x-ui.button
            :href="route('admin.invoices.index', ['status' => 'PARTIALLY_REFUNDED', 'search' => request('search')])"
            :variant="$activeStatus === 'PARTIALLY_REFUNDED' ? 'primary' : 'secondary'"
            size="sm"
          >Partial Refund</x-ui.button>
        </div>
      </div>
    </x-slot:actions>

    @if($invoices->isEmpty())
      <x-ui.empty-state
        icon="file"
        title="No matching invoices"
        description="No invoices match the current filter criteria."
      />
    @else
      <x-ui.table card-mobile>
        <x-slot:head>
          <tr>
            <th>Invoice Number</th>
            <th>Shipper Account</th>
            <th>Booking Resi</th>
            <th>Total Amount</th>
            <th>Due Date</th>
            <th>Status</th>
            <th class="text-right">Reconciliation &amp; Actions</th>
          </tr>
        </x-slot:head>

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
            <td>
              <a href="{{ route('admin.invoices.show', $inv->id) }}" class="inline-flex min-h-[44px] sm:min-h-0 items-center font-mono font-bold text-cyan-glow hover:underline tabular-nums">
                {{ $inv->invoice_number }}
              </a>
            </td>
            <td class="min-w-0">
              <div class="font-semibold text-ink-primary">{{ $shipper?->name ?? 'Shipper' }}</div>
              <div class="text-xs text-ink-muted">{{ $shipper?->email ?? '—' }}</div>
            </td>
            <td>
              @if($inv->booking)
                <x-ui.badge tone="slate" size="xs" class="font-mono">{{ $inv->booking->tracking_number }}</x-ui.badge>
              @else
                <span class="text-ink-muted">—</span>
              @endif
            </td>
            <td class="font-mono font-semibold text-ink-primary tabular-nums whitespace-nowrap">
              IDR {{ number_format($inv->total_invoice_amount, 0, ',', '.') }}
            </td>
            <td class="font-mono text-xs text-ink-secondary tabular-nums whitespace-nowrap">
              {{ $inv->due_date ? \Carbon\Carbon::parse($inv->due_date)->format('d M Y') : '—' }}
            </td>
            <td>
              <x-ui.badge :tone="$invTone" size="xs" dot>
                {{ str_replace('_', ' ', $inv->payment_status) }}
              </x-ui.badge>
            </td>
            <td class="text-right">
              <div class="inline-flex flex-wrap items-center justify-end gap-2">
                <x-ui.button :href="route('admin.invoices.show', $inv->id)" variant="secondary" size="sm">
                  Inspect
                </x-ui.button>

                @if(in_array($inv->payment_status, ['UNPAID', 'PENDING', 'OVERDUE', 'PARTIALLY_PAID'], true))
                  <form
                    method="POST"
                    action="{{ route('admin.invoices.markPaid', $inv->id) }}"
                    onsubmit="return confirm('Override & mark this invoice as PAID (wire settlement)?');"
                  >
                    @csrf
                    <x-ui.button type="submit" variant="emerald" size="sm" icon="check">
                      Mark Paid
                    </x-ui.button>
                  </form>
                @elseif($inv->payment_status === 'REFUNDED')
                  <span class="text-xs font-semibold text-[#7DD3FC]">Refunded</span>
                @elseif($inv->payment_status === 'PARTIALLY_REFUNDED')
                  <span class="text-xs font-semibold text-[#A5B4FC]">Partial Refund</span>
                @elseif($inv->payment_status === 'CANCELLED')
                  <span class="text-xs font-semibold text-[#FDA4AF]">Cancelled</span>
                @else
                  <span class="text-xs font-semibold text-[#6EE7B7]">Settled</span>
                @endif
              </div>
            </td>
          </tr>
        @endforeach

        @if($invoices->hasPages())
          <x-slot:pagination>
            {{ $invoices->links() }}
          </x-slot:pagination>
        @endif
      </x-ui.table>
    @endif
  </x-ui.card>
</div>
@endsection
