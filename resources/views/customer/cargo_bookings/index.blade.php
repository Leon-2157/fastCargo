@extends('layouts.dashboard')

@section('title', 'My Shipments')

@section('content')
@php
    $activeStatus = strtoupper((string) request('status', 'ALL'));
    $pills = [
        ['key' => 'ALL', 'label' => 'All', 'count' => $counts['total']],
        ['key' => 'UNPAID', 'label' => 'Unpaid', 'count' => $counts['unpaid']],
        ['key' => 'ACTIVE_TRANSIT', 'label' => 'Active Transit', 'count' => $counts['in_transit']],
        ['key' => 'CUSTOMS_HOLD', 'label' => 'Customs Hold', 'count' => $counts['customs_hold']],
        ['key' => 'DELIVERED', 'label' => 'Delivered', 'count' => $counts['delivered']],
        ['key' => 'CANCELLED', 'label' => 'Cancelled', 'count' => $counts['cancelled']],
    ];
@endphp

<div class="space-y-5 min-w-0">
    <x-layout.page-header
        title="My Shipments"
        subtitle="Filter ASEAN consignments, inspect multi-leg progress, and jump to payment or live telemetry."
        :badge="$counts['total'] . ' Total'"
        badge-tone="cyan"
    >
        <x-slot:actions>
            <x-ui.button :href="route('customer.bookings.bulk.index')" variant="secondary">Import CSV</x-ui.button>
            <x-ui.button :href="route('customer.bookings.create')" variant="primary" size="sm" icon="plus">
                New Cargo Booking
            </x-ui.button>
        </x-slot:actions>
    </x-layout.page-header>

    <div class="flex flex-wrap items-center gap-2" role="navigation" aria-label="Filter shipments by status">
        @foreach ($pills as $pill)
            @php $isActive = $activeStatus === $pill['key']; @endphp
            <a href="{{ route('customer.bookings.index', array_filter(['status' => $pill['key'] === 'ALL' ? null : $pill['key'], 'search' => request('search')])) }}"
                class="min-h-[44px] inline-flex items-center gap-2 rounded-full border px-3.5 py-2 text-xs font-semibold transition {{ $isActive ? 'border-cyan-glow bg-cyan-glow/15 text-cyan-glow shadow-glow-cyan' : 'border-border-hairline bg-surface-1 text-ink-secondary hover:text-ink-primary' }}">
                <span>{{ $pill['label'] }}</span>
                <span class="rounded-full bg-surface-0/80 px-2 py-0.5 font-mono text-[11px] tabular-nums">{{ $pill['count'] }}</span>
            </a>
        @endforeach
    </div>

    <x-ui.card title="All Registered Consignments" icon="route" padding="p-4 sm:p-5">
        <x-slot:actions>
            <form method="GET" action="{{ route('customer.bookings.index') }}" class="flex items-center gap-2 w-full sm:max-w-xs">
                @if ($activeStatus !== 'ALL')
                    <input type="hidden" name="status" value="{{ $activeStatus }}">
                @endif
                <label for="bookingSearchInput" class="sr-only">Search tracking number</label>
                <input id="bookingSearchInput" type="text" name="search" value="{{ request('search') }}"
                    class="fc-input min-h-[44px] font-mono text-xs" placeholder="Search waybill #...">
                <x-ui.button type="submit" variant="secondary" size="sm" icon="search" aria-label="Search bookings" />
            </form>
        </x-slot:actions>

        @if ($bookings->isEmpty())
            <x-ui.empty-state icon="box" title="No cargo bookings found" description="No consignments match the active filter.">
                <x-slot:actions>
                    <x-ui.button :href="route('customer.bookings.create')" variant="primary" size="sm" icon="plus">Create First Consignment</x-ui.button>
                </x-slot:actions>
            </x-ui.empty-state>
        @else
            <x-ui.table :card-mobile="true">
                <x-slot:head>
                    <tr>
                        <th>Waybill &amp; Date</th>
                        <th>Route</th>
                        <th>Tier / Mode</th>
                        <th>Status &amp; Leg</th>
                        <th>Total</th>
                        <th class="text-right">Quick Actions</th>
                    </tr>
                </x-slot:head>

                @foreach ($bookings as $booking)
                    @php
                        $originHubId = $booking->route?->origin_port_id ?? $booking->origin_hub_id ?? '-';
                        $destHubId = $booking->route?->destination_port_id ?? $booking->destination_hub_id ?? '-';
                        $totalLegs = $booking->shipmentLegs->count();
                        $doneLegs = $booking->shipmentLegs->where('status', 'COMPLETED')->count();
                        $inv = $booking->invoices->first();
                    @endphp
                    <tr>
                        <td>
                            <a href="{{ route('customer.bookings.show', $booking->id) }}" class="inline-flex min-h-[44px] sm:min-h-0 items-center font-mono text-sm font-bold text-cyan-glow hover:underline tabular-nums">
                                {{ $booking->tracking_number }}
                            </a>
                            <div class="text-xs text-ink-muted font-mono">{{ $booking->created_at->format('d M Y, H:i') }}</div>
                        </td>
                        <td>
                            <div class="flex items-center gap-1.5 font-mono text-xs">
                                <x-ui.badge tone="slate" size="xs">{{ $originHubId }}</x-ui.badge>
                                <span aria-hidden="true">&rarr;</span>
                                <x-ui.badge tone="cyan" size="xs">{{ $destHubId }}</x-ui.badge>
                            </div>
                        </td>
                        <td>
                            <x-ui.badge :tone="$booking->service_tier === 'EXPRESS' ? 'indigo' : 'cyan'" size="xs">
                                {{ $booking->service_tier ?: 'REGULAR' }}
                            </x-ui.badge>
                        </td>
                        <td>
                            <x-ui.badge :status="$booking->cargo_status" size="xs" dot>{{ str_replace('_', ' ', $booking->cargo_status) }}</x-ui.badge>
                            @if ($totalLegs > 0)
                                <div class="mt-1 font-mono text-[11px] text-ink-muted tabular-nums">Leg {{ min($totalLegs, $doneLegs + 1) }}/{{ $totalLegs }}</div>
                            @endif
                        </td>
                        <td class="font-mono tabular-nums font-semibold text-ink-primary whitespace-nowrap">
                            IDR {{ number_format((float) ($inv?->total_invoice_amount ?? $booking->declared_goods_value), 0, ',', '.') }}
                        </td>
                        <td class="text-right">
                            <div class="inline-flex items-center justify-end gap-1.5">
                                @if ($inv && $inv->payment_status !== 'PAID_SETTLED' && $booking->cargo_status !== 'CANCELLED')
                                    <x-ui.button :href="route('customer.invoices.show', $inv->id)" variant="primary" size="sm">Pay</x-ui.button>
                                @endif
                                <x-ui.button :href="route('customer.tracking.show', $booking->id)" variant="secondary" size="sm" icon="map">Track</x-ui.button>
                                <x-ui.button :href="route('customer.bookings.show', $booking->id)" variant="secondary" size="sm">Detail</x-ui.button>
                            </div>
                        </td>
                    </tr>
                @endforeach

                @if ($bookings->hasPages())
                    <x-slot:pagination>{{ $bookings->links() }}</x-slot:pagination>
                @endif
            </x-ui.table>
        @endif
    </x-ui.card>
</div>
@endsection
