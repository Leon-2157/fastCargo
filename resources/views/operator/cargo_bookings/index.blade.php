@extends('layouts.dashboard')

@section('title', 'Consignment Approvals & Operations')

@section('content')
@php
    $activeStatus = request('status');
    $isAllActive = !$activeStatus || $activeStatus === 'ALL';
@endphp

<div class="space-y-5 min-w-0">
    <x-layout.page-header
        title="Consignment Approvals & Cargo Inspection"
        subtitle="Review shipper bookings, assign customs inspection channels, and dispatch freight."
        :badge="$bookings->total() . ' Total'"
        badge-tone="cyan"
    />

    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
        <x-ui.kpi
            label="Total"
            :value="$bookings->total()"
            tone="cyan"
            :href="route('operator.bookings.index')"
            class="{{ $isAllActive ? 'ring-1 ring-cyan-glow/60 border-cyan-glow/50 bg-surface-2/85' : '' }}"
        />
        <x-ui.kpi
            label="Review (Draft)"
            :value="$stats['draft']"
            tone="amber"
            :href="route('operator.bookings.index', ['status' => 'DRAFT'])"
            class="{{ $activeStatus === 'DRAFT' ? 'ring-1 ring-amber-glow/60 border-amber-glow/50 bg-surface-2/85' : '' }}"
        />
        <x-ui.kpi
            label="Approved"
            :value="$stats['booked']"
            tone="indigo"
            :href="route('operator.bookings.index', ['status' => 'BOOKED'])"
            class="{{ $activeStatus === 'BOOKED' ? 'ring-1 ring-indigo-glow/60 border-indigo-glow/50 bg-surface-2/85' : '' }}"
        />
        <x-ui.kpi
            label="Gate-In"
            :value="$stats['gate_in']"
            tone="slate"
            :href="route('operator.bookings.index', ['status' => 'GATE_IN'])"
            class="{{ $activeStatus === 'GATE_IN' ? 'ring-1 ring-border-strong bg-surface-2/85' : '' }}"
        />
        <x-ui.kpi
            label="Sailing"
            :value="$stats['sailing']"
            tone="cyan"
            :href="route('operator.bookings.index', ['status' => 'SAILING'])"
            class="{{ $activeStatus === 'SAILING' ? 'ring-1 ring-cyan-glow/60 border-cyan-glow/50 bg-surface-2/85' : '' }}"
        />
        <x-ui.kpi
            label="Delivered"
            :value="$stats['delivered']"
            tone="emerald"
            :href="route('operator.bookings.index', ['status' => 'DELIVERED'])"
            class="{{ $activeStatus === 'DELIVERED' ? 'ring-1 ring-emerald-glow/60 border-emerald-glow/50 bg-surface-2/85' : '' }}"
        />
    </div>

    <x-ui.card title="All Terminal Consignments" icon="clipboard" padding="p-4 sm:p-5">
        <x-slot:actions>
            <form method="GET" action="{{ route('operator.bookings.index') }}" class="flex items-center gap-2 w-full sm:max-w-xs">
                @if ($activeStatus && $activeStatus !== 'ALL')
                    <input type="hidden" name="status" value="{{ $activeStatus }}">
                @endif
                <label for="operatorBookingSearch" class="sr-only">Search tracking number</label>
                <input
                    id="operatorBookingSearch"
                    type="text"
                    name="search"
                    value="{{ request('search') }}"
                    class="fc-input min-h-[44px] font-mono text-xs"
                    placeholder="Search tracking #..."
                >
                <x-ui.button type="submit" variant="secondary" size="sm" icon="search" aria-label="Search consignments" />
            </form>
        </x-slot:actions>

        @if ($bookings->isEmpty())
            <x-ui.empty-state
                icon="box"
                title="No cargo bookings found"
                description="No cargo bookings found for the selected filter."
            />
        @else
            <x-ui.table :card-mobile="true">
                <x-slot:head>
                    <tr>
                        <th>Tracking Resi</th>
                        <th>Shipper Entity</th>
                        <th>Corridor (Route)</th>
                        <th>Type</th>
                        <th>Gross Metric</th>
                        <th>Customs Channel</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </x-slot:head>

                @foreach ($bookings as $booking)
                    @php
                        $opOrigHub = $booking->route?->originPort ?? $booking->originHub;
                        $opDestHub = $booking->route?->destinationPort ?? $booking->destinationHub;
                        $opOrigId = $booking->route?->origin_port_id ?? $booking->origin_hub_id ?? '—';
                        $opDestId = $booking->route?->destination_port_id ?? $booking->destination_hub_id ?? '—';
                        $statusTone = match ($booking->cargo_status) {
                            'DRAFT' => 'amber',
                            'BOOKED', 'SAILING', 'IN_TRANSIT' => 'cyan',
                            'GATE_IN' => 'indigo',
                            'DELIVERED' => 'emerald',
                            'FAILED', 'CANCELLED', 'CLAIM_HOLD' => 'crimson',
                            default => 'slate',
                        };
                        $customsTone = match ($booking->customs_channel) {
                            'GREEN_CHANNEL' => 'emerald',
                            'YELLOW_CHANNEL' => 'amber',
                            'RED_CHANNEL' => 'crimson',
                            default => 'slate',
                        };
                        $customsLabel = match ($booking->customs_channel) {
                            'GREEN_CHANNEL' => 'GREEN',
                            'YELLOW_CHANNEL' => 'YELLOW',
                            'RED_CHANNEL' => 'RED (INSPECT)',
                            default => 'UNASSIGNED',
                        };
                    @endphp
                    <tr>
                        <td>
                            <a href="{{ route('operator.bookings.show', $booking->id) }}"
                                class="inline-flex min-h-[44px] sm:min-h-0 items-center font-mono text-sm font-bold text-cyan-glow hover:underline tabular-nums">
                                {{ $booking->tracking_number }}
                            </a>
                            <div class="font-mono text-xs text-ink-muted tabular-nums">{{ $booking->created_at->format('d M Y, H:i') }}</div>
                        </td>
                        <td>
                            <div class="font-semibold text-ink-primary">{{ $booking->shipper?->name ?? 'Shipper' }}</div>
                            <div class="text-xs text-ink-muted">{{ $booking->shipper?->email ?? '—' }}</div>
                        </td>
                        <td>
                            <div class="flex flex-wrap items-center gap-1.5 font-mono text-xs">
                                <x-ui.badge tone="slate" size="xs">{{ $opOrigId }}</x-ui.badge>
                                <span class="text-ink-muted" aria-hidden="true">&rarr;</span>
                                <x-ui.badge tone="cyan" size="xs">{{ $opDestId }}</x-ui.badge>
                            </div>
                            <div class="mt-0.5 text-xs text-ink-muted">
                                {{ $opOrigHub?->city ?? 'Origin' }} to {{ $opDestHub?->city ?? 'Destination' }}
                            </div>
                        </td>
                        <td>
                            <x-ui.badge tone="slate" size="xs">
                                {{ str_replace('_', ' ', $booking->booking_type) }} ({{ $booking->service_tier ?? 'STANDARD' }})
                            </x-ui.badge>
                        </td>
                        <td class="font-mono tabular-nums">
                            <div class="font-semibold text-ink-primary">{{ number_format($booking->total_weight_kg, 1) }} kg</div>
                            <div class="text-xs text-ink-muted">{{ number_format($booking->total_volume_cbm, 3) }} cbm</div>
                        </td>
                        <td>
                            <x-ui.badge :tone="$customsTone" size="xs">{{ $customsLabel }}</x-ui.badge>
                        </td>
                        <td>
                            <x-ui.badge :tone="$statusTone" size="sm" dot>
                                {{ str_replace('_', ' ', $booking->cargo_status) }}
                            </x-ui.badge>
                        </td>
                        <td class="text-right">
                            <x-ui.button :href="route('operator.bookings.show', $booking->id)" variant="secondary" size="sm" icon="clipboard">
                                Review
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
