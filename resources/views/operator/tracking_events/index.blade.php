@extends('layouts.dashboard')

@section('title', 'Milestone & Tracking Dispatch')

@section('content')
<div class="space-y-5 min-w-0">
    <x-layout.page-header
        title="Milestone Events & Tracking Dispatch"
        subtitle="Log real-time port, customs, and transit milestones and trigger automated WhatsApp notifications."
        :badge="$bookings->total() . ' Active'"
        badge-tone="cyan"
    />

    @if ($errors->any())
        <x-ui.alert type="danger">
            <strong>Validation failed:</strong> {{ $errors->first() }}
        </x-ui.alert>
    @endif

    <x-ui.card :title="'Active Consignments Queue (' . $bookings->total() . ')'" icon="radar" padding="p-4 sm:p-5">
        @if ($bookings->isEmpty())
            <x-ui.empty-state
                icon="route"
                title="No active consignments pending milestones"
                description="Active paid consignments in transit will appear here for milestone dispatch."
            />
        @else
            <x-ui.table :card-mobile="true">
                <x-slot:head>
                    <tr>
                        <th>Tracking #</th>
                        <th>Corridor</th>
                        <th>Status</th>
                        <th>Latest Milestone</th>
                        <th>Log New Milestone</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </x-slot:head>

                @foreach ($bookings as $booking)
                    @php
                        $latestEvent = $booking->trackingEvents->first();
                        $trkOrigHub = $booking->route?->originPort ?? $booking->originHub;
                        $trkOrigId = $booking->route?->origin_port_id ?? $booking->origin_hub_id ?? 'ORIG';
                        $trkDestId = $booking->route?->destination_port_id ?? $booking->destination_hub_id ?? 'DEST';
                        $defaultLat = $latestEvent?->latitude ?? $trkOrigHub?->latitude ?? -6.1050;
                        $defaultLng = $latestEvent?->longitude ?? $trkOrigHub?->longitude ?? 106.8847;
                    @endphp
                    <tr>
                        <td>
                            <a href="{{ route('operator.bookings.show', $booking->id, false) }}"
                                class="inline-flex min-h-[44px] sm:min-h-0 items-center font-mono text-sm font-bold text-cyan-glow hover:underline tabular-nums">
                                {{ $booking->tracking_number }}
                            </a>
                        </td>
                        <td>
                            <div class="flex flex-wrap items-center gap-1.5 font-mono text-xs">
                                <x-ui.badge tone="slate" size="xs">{{ $trkOrigId }}</x-ui.badge>
                                <span class="text-ink-muted" aria-hidden="true">&rarr;</span>
                                <x-ui.badge tone="cyan" size="xs">{{ $trkDestId }}</x-ui.badge>
                            </div>
                        </td>
                        <td>
                            <x-ui.badge :status="$booking->cargo_status" size="xs" dot>
                                {{ str_replace('_', ' ', $booking->cargo_status) }}
                            </x-ui.badge>
                        </td>
                        <td class="text-xs min-w-[160px]">
                            @if ($latestEvent)
                                <div class="font-semibold text-ink-primary">{{ $latestEvent->event_name }}</div>
                                <div class="font-mono text-ink-muted tabular-nums">{{ optional($latestEvent->event_timestamp)->format('d M Y, H:i') }}</div>
                            @else
                                <span class="text-ink-muted">No milestones recorded yet</span>
                            @endif
                        </td>
                        <td class="min-w-[280px]">
                            <form method="POST" action="{{ route('operator.tracking.event', $booking->id, false) }}"
                                class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                                @csrf
                                <input
                                    type="text"
                                    name="event_name"
                                    class="fc-input min-h-[44px] text-xs sm:flex-1"
                                    placeholder="e.g. Cleared Customs"
                                    aria-label="Milestone description for {{ $booking->tracking_number }}"
                                    required
                                >
                                <select
                                    name="current_status"
                                    class="fc-select min-h-[44px] text-xs sm:w-44"
                                    aria-label="Status for {{ $booking->tracking_number }}"
                                >
                                    <option value="GATE_IN">GATE IN</option>
                                    <option value="CUSTOMS_INSPECTION">CUSTOMS INSPECTION</option>
                                    <option value="CUSTOMS_CLEARED">CUSTOMS CLEARED</option>
                                    <option value="SAILING" selected>SAILING</option>
                                    <option value="ARRIVED">ARRIVED</option>
                                    <option value="WEATHER_HOLD">WEATHER HOLD</option>
                                    <option value="OUT_FOR_DELIVERY">OUT FOR DELIVERY</option>
                                </select>
                                <input type="hidden" name="latitude" value="{{ $defaultLat }}">
                                <input type="hidden" name="longitude" value="{{ $defaultLng }}">
                                <x-ui.button type="submit" variant="primary" size="sm" icon="plus">
                                    Log
                                </x-ui.button>
                            </form>
                        </td>
                        <td class="text-right whitespace-nowrap">
                            <x-ui.button :href="route('operator.epod.form', $booking->id, false)" variant="emerald" size="sm" icon="check">
                                ePOD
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
