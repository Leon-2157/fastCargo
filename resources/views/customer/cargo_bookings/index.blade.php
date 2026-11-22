@extends('layouts.dashboard')

@section('title', 'My Cargo Bookings')

@section('content')
@php
    $activeStatus = request('status');
    $isAllActive = !$activeStatus || $activeStatus === 'ALL';
@endphp

<div class="space-y-5 min-w-0">
    <x-layout.page-header
        title="My Cargo Bookings"
        subtitle="Manage registered ASEAN consignments, multi-leg corridors, and active shipping status."
        :badge="$counts['total'] . ' Total'"
        badge-tone="cyan"
    >
        <x-slot:actions>
            <x-ui.button :href="route('customer.bookings.create')" variant="primary" size="sm" icon="plus">
                New Cargo Booking
            </x-ui.button>
        </x-slot:actions>
    </x-layout.page-header>

    {{-- Quick Metric Filters --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        <x-ui.kpi
            label="Total Bookings"
            :value="$counts['total']"
            icon="box"
            tone="cyan"
            :href="route('customer.bookings.index')"
            class="{{ $isAllActive ? 'ring-1 ring-cyan-glow/60 border-cyan-glow/50 bg-surface-2/85' : '' }}"
        />
        <x-ui.kpi
            label="Booked / Ready"
            :value="$counts['booked']"
            icon="clipboard"
            tone="indigo"
            :href="route('customer.bookings.index', ['status' => 'BOOKED'])"
            class="{{ $activeStatus === 'BOOKED' ? 'ring-1 ring-indigo-glow/60 border-indigo-glow/50 bg-surface-2/85' : '' }}"
        />
        <x-ui.kpi
            label="In Transit / Sailing"
            :value="$counts['in_transit']"
            icon="ship"
            tone="amber"
            :href="route('customer.bookings.index', ['status' => 'SAILING'])"
            class="{{ $activeStatus === 'SAILING' ? 'ring-1 ring-amber-glow/60 border-amber-glow/50 bg-surface-2/85' : '' }}"
        />
        <x-ui.kpi
            label="Delivered"
            :value="$counts['delivered']"
            icon="check"
            tone="emerald"
            :href="route('customer.bookings.index', ['status' => 'DELIVERED'])"
            class="{{ $activeStatus === 'DELIVERED' ? 'ring-1 ring-emerald-glow/60 border-emerald-glow/50 bg-surface-2/85' : '' }}"
        />
    </div>

    {{-- Consignment Table Card --}}
    <x-ui.card title="All Registered Consignments" icon="route" padding="p-4 sm:p-5">
        <x-slot:actions>
            <form method="GET" action="{{ route('customer.bookings.index') }}" class="flex items-center gap-2 w-full sm:max-w-xs">
                @if ($activeStatus && $activeStatus !== 'ALL')
                    <input type="hidden" name="status" value="{{ $activeStatus }}">
                @endif
                <label for="bookingSearchInput" class="sr-only">Search tracking number</label>
                <input id="bookingSearchInput" type="text" name="search" value="{{ request('search') }}"
                    class="fc-input min-h-[44px] font-mono text-xs"
                    placeholder="Search tracking #...">
                <x-ui.button type="submit" variant="secondary" size="sm" icon="search" aria-label="Search bookings" />
            </form>
        </x-slot:actions>

        @if ($bookings->isEmpty())
            <x-ui.empty-state
                icon="box"
                title="No cargo bookings found"
                description="No cargo bookings found for the selected filter."
            >
                <x-slot:actions>
                    <x-ui.button :href="route('customer.bookings.create')" variant="primary" size="sm" icon="plus">
                        Create First Consignment
                    </x-ui.button>
                </x-slot:actions>
            </x-ui.empty-state>
        @else
            <x-ui.table :card-mobile="true">
                <x-slot:head>
                    <tr>
                        <th>Tracking Resi</th>
                        <th>Corridor (Route)</th>
                        <th>Type</th>
                        <th>Total Load</th>
                        <th>Declared Value</th>
                        <th>Status</th>
                        <th class="text-right">Action</th>
                    </tr>
                </x-slot:head>

                @foreach ($bookings as $booking)
                    @php
                        $originHubId = $booking->route?->origin_port_id ?? $booking->origin_hub_id ?? '-';
                        $destHubId = $booking->route?->destination_port_id ?? $booking->destination_hub_id ?? '-';
                        $originCity = $booking->route?->originPort?->city ?? $booking->originHub?->city ?? 'Origin Hub';
                        $destCity = $booking->route?->destinationPort?->city ?? $booking->destinationHub?->city ?? 'Destination Hub';
                        $corridorMode = $booking->route?->transport_mode ?? ($booking->service_tier === 'EXPRESS' ? 'AIR / EXPRESS' : 'MULTI-LEG');
                        $statusTone = match ($booking->cargo_status) {
                            'BOOKED', 'SAILING', 'IN_TRANSIT' => 'cyan',
                            'GATE_IN' => 'indigo',
                            'CUSTOMS_INSPECTION' => 'amber',
                            'DELIVERED' => 'emerald',
                            'CANCELLED' => 'crimson',
                            default => 'slate',
                        };
                    @endphp
                    <tr>
                        <td>
                            <a href="{{ route('customer.bookings.show', $booking->id) }}"
                                class="inline-flex min-h-[44px] sm:min-h-0 items-center font-mono text-sm font-bold text-cyan-glow hover:underline tabular-nums">
                                {{ $booking->tracking_number }}
                            </a>
                            <div class="text-xs text-ink-muted font-mono">{{ $booking->created_at->format('d M Y, H:i') }}</div>
                        </td>
                        <td>
                            <div class="flex flex-wrap items-center gap-1.5 font-mono text-xs">
                                <x-ui.badge tone="slate" size="xs">{{ $originHubId }}</x-ui.badge>
                                <i class="fas fa-arrow-right text-ink-muted text-[10px]" aria-hidden="true"></i>
                                <x-ui.badge tone="cyan" size="xs">{{ $destHubId }}</x-ui.badge>
                            </div>
                            <div class="mt-0.5 text-xs text-ink-muted">
                                {{ $originCity }} to {{ $destCity }} ({{ $corridorMode }})
                            </div>
                        </td>
                        <td>
                            <x-ui.badge tone="slate" size="xs">
                                {{ str_replace('_', ' ', $booking->booking_type ?? $booking->service_tier ?? 'STANDARD') }}
                            </x-ui.badge>
                        </td>
                        <td>
                            <div class="font-mono tabular-nums font-semibold text-ink-primary">
                                {{ number_format($booking->total_weight_kg, 1) }} kg
                            </div>
                            <div class="font-mono tabular-nums text-xs text-ink-muted">
                                {{ number_format($booking->total_volume_cbm, 3) }} cbm
                            </div>
                        </td>
                        <td class="font-mono tabular-nums font-semibold text-ink-primary whitespace-nowrap">
                            IDR {{ number_format($booking->declared_goods_value, 0, ',', '.') }}
                        </td>
                        <td>
                            <x-ui.badge :tone="$statusTone" size="sm" :dot="true">
                                {{ str_replace('_', ' ', $booking->cargo_status) }}
                            </x-ui.badge>
                        </td>
                        <td class="text-right">
                            <x-ui.button :href="route('customer.bookings.show', $booking->id)" variant="secondary" size="sm">
                                <i class="fas fa-eye text-xs" aria-hidden="true"></i>
                                <span>Inspect</span>
                            </x-ui.button>
                        </td>
                    </tr>
                @endforeach

                @if ($bookings->hasPages())
                    <x-slot:pagination>
                        {{ $bookings->links() }}
                    </x-slot:pagination>
                @endif
            </x-ui.table>
        @endif
    </x-ui.card>
</div>
@endsection
