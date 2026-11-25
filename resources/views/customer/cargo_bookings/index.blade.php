@extends('layouts.dashboard')

@section('title', 'My Shipments')
@section('align-dashboard-content', '1')
@section('cockpit-viewport', 'lg:h-dvh lg:overflow-hidden')

@section('content')
@php
    $directory = app(\App\Modules\Shared\Services\CountryDirectoryService::class);
    $fx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
    $activeCurrency = $fx->activeCurrency();
    $activeStatus = strtoupper((string) request('status', 'ALL'));
    $pills = [
        ['key' => 'ALL', 'label' => 'All', 'count' => $counts['total']],
        ['key' => 'UNPAID', 'label' => 'Unpaid', 'count' => $counts['unpaid']],
        ['key' => 'ACTIVE_TRANSIT', 'label' => 'Active Transit', 'count' => $counts['in_transit']],
        ['key' => 'HOLD', 'label' => __('dashboard.on_hold'), 'count' => $counts['on_hold']],
        ['key' => 'DELIVERED', 'label' => 'Delivered', 'count' => $counts['delivered']],
        ['key' => 'CANCELLED', 'label' => 'Cancelled', 'count' => $counts['cancelled']],
    ];
@endphp

<div class="flex min-h-0 flex-1 flex-col gap-3 min-w-0">
    <div class="flex shrink-0 flex-wrap items-center justify-between gap-2.5">
        <div class="flex flex-wrap items-center gap-2" role="navigation" aria-label="Filter shipments by status">
            @foreach ($pills as $pill)
                @php $isActive = $activeStatus === $pill['key']; @endphp
                <a href="{{ route('customer.bookings.index', array_filter(['status' => $pill['key'] === 'ALL' ? null : $pill['key'], 'search' => request('search')])) }}"
                    class="min-h-[40px] inline-flex items-center gap-2 rounded-full border px-3.5 py-1.5 text-xs font-semibold transition {{ $isActive ? 'border-cyan-glow bg-cyan-glow/15 text-cyan-glow shadow-glow-cyan' : 'border-border-hairline bg-surface-1 text-ink-secondary hover:text-ink-primary' }}">
                    <span>{{ $pill['label'] }}</span>
                    <span class="rounded-full bg-surface-0/80 px-2 py-0.5 font-mono text-[11px] tabular-nums">{{ $pill['count'] }}</span>
                </a>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <x-ui.button :href="route('customer.bookings.bulk.index')" variant="secondary" size="sm">Import CSV</x-ui.button>
            <x-ui.button :href="route('customer.bookings.create')" variant="primary" size="sm" icon="plus">
                New Cargo Booking
            </x-ui.button>
        </div>
    </div>

    <x-ui.card title="All Registered Consignments" icon="route" class="flex min-h-0 flex-1 flex-col" padding="p-4 flex flex-1 flex-col min-h-0 overflow-hidden">
        <x-slot:actions>
            <form method="GET" action="{{ route('customer.bookings.index') }}" class="flex items-center gap-2 w-full sm:max-w-xs">
                @if ($activeStatus !== 'ALL')
                    <input type="hidden" name="status" value="{{ $activeStatus }}">
                @endif
                <label for="bookingSearchInput" class="sr-only">Search tracking number</label>
                <input id="bookingSearchInput" type="text" name="search" value="{{ request('search') }}"
                    class="fc-input min-h-[38px] py-1.5 font-mono text-xs" placeholder="Search waybill #...">
                <x-ui.button type="submit" variant="secondary" size="sm" icon="search" aria-label="Search bookings" />
            </form>
        </x-slot:actions>

        @if ($bookings->isEmpty())
            <div class="my-auto py-6">
                <x-ui.empty-state icon="box" title="No cargo bookings found" description="No consignments match the active filter.">
                    <x-slot:actions>
                        <x-ui.button :href="route('customer.bookings.create')" variant="primary" size="sm" icon="plus">Create First Consignment</x-ui.button>
                    </x-slot:actions>
                </x-ui.empty-state>
            </div>
        @else
            <div class="min-h-0 flex-1 overflow-y-auto pr-0.5">
                <x-ui.table :card-mobile="true">
                    <x-slot:head>
                        <tr>
                            <th>Waybill &amp; Date</th>
                            <th>Route</th>
                            <th>Tier</th>
                            <th>Status &amp; Leg</th>
                            <th>Total</th>
                            <th class="text-right">Quick Actions</th>
                        </tr>
                    </x-slot:head>

                    @foreach ($bookings as $booking)
                        @php
                            $originHub = $booking->originHub ?? $booking->route?->originPort;
                            $destHub = $booking->destinationHub ?? $booking->route?->destinationPort;
                            $originLabel = $directory->formatHubLabel($originHub) ?: ($originHub?->name ?? '—');
                            $destLabel = $directory->formatHubLabel($destHub) ?: ($destHub?->name ?? '—');
                            $totalLegs = $booking->shipmentLegs->count();
                            $doneLegs = $booking->shipmentLegs->where('status', 'COMPLETED')->count();
                            $inv = $booking->invoices->first();
                            $isPaid = $inv && $inv->payment_status === 'PAID_SETTLED';
                            $canTrack = $isPaid && $booking->cargo_status !== 'CANCELLED';
                            $amountIdr = (float) ($inv?->total_invoice_amount ?? $booking->declared_goods_value);
                        @endphp
                        <tr>
                            <td>
                                <a href="{{ route('customer.bookings.show', $booking->id) }}" class="inline-flex min-h-[40px] sm:min-h-0 items-center font-mono text-sm font-bold text-cyan-glow hover:underline tabular-nums">
                                    {{ $booking->tracking_number }}
                                </a>
                                <div class="text-xs text-ink-muted font-mono">{{ $booking->created_at->format('d M Y, H:i') }}</div>
                            </td>
                            <td class="text-xs font-medium text-ink-primary">
                                <span>{{ $originLabel }}</span>
                                <span class="mx-1 text-cyan-glow" aria-hidden="true">&rarr;</span>
                                <span>{{ $destLabel }}</span>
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
                                {{ $fx->convertFromIdr($amountIdr, $activeCurrency)['formatted'] }}
                            </td>
                            <td class="text-right">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    @if ($inv && ! $isPaid && $booking->cargo_status !== 'CANCELLED')
                                        <x-ui.button :href="route('customer.invoices.show', $inv->id)" variant="primary" size="sm">Pay</x-ui.button>
                                    @endif
                                    @if ($canTrack)
                                        <x-ui.button :href="route('customer.tracking.show', $booking->id)" variant="secondary" size="sm" icon="map">Track</x-ui.button>
                                    @endif
                                    <x-ui.button :href="route('customer.bookings.show', $booking->id)" variant="secondary" size="sm">Detail</x-ui.button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </x-ui.table>
            </div>

            @if ($bookings->hasPages())
                <div class="shrink-0 border-t border-border-subtle pt-3">
                    {{ $bookings->links() }}
                </div>
            @endif
        @endif
    </x-ui.card>
</div>
@endsection
