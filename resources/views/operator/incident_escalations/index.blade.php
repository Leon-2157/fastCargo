@extends('layouts.dashboard')

@section('title', 'Field Incidents & Escalations')

@section('content')
<div class="space-y-5 min-w-0">
    <x-layout.page-header
        title="Field Incidents & Operational Escalations"
        subtitle="Record damage claims, weather holds, port delays, and request emergency supervisor funds."
        :badge="$incidents->total() . ' Tickets'"
        badge-tone="crimson"
    />

    <x-ui.card title="Escalated Incident Tickets" icon="alert" padding="p-4 sm:p-5">
        @if ($incidents->isEmpty())
            <x-ui.empty-state
                icon="shield"
                title="No active operational incidents recorded"
                description="All terminal operations are running within nominal parameters."
            />
        @else
            <x-ui.table :card-mobile="true">
                <x-slot:head>
                    <tr>
                        <th>Ticket #</th>
                        <th>Booking Resi</th>
                        <th>Incident Category</th>
                        <th>Requested Cost</th>
                        <th>Reported By</th>
                        <th>Approval Status</th>
                        <th>Date</th>
                        <th class="text-right">Action</th>
                    </tr>
                </x-slot:head>

                @foreach ($incidents as $inc)
                    @php
                        $approvalTone = match ($inc->approval_status) {
                            'PENDING_REVIEW' => 'amber',
                            'APPROVED_BY_ADMIN' => 'emerald',
                            'REJECTED' => 'crimson',
                            default => 'slate',
                        };
                    @endphp
                    <tr>
                        <td>
                            <a href="{{ route('operator.incidents.show', $inc->id) }}"
                                class="inline-flex min-h-[44px] sm:min-h-0 items-center font-mono text-sm font-bold text-cyan-glow hover:underline tabular-nums">
                                {{ $inc->incident_ticket_no }}
                            </a>
                        </td>
                        <td>
                            @if ($inc->cargoBooking)
                                <a href="{{ route('operator.bookings.show', $inc->cargoBooking->id) }}"
                                    class="inline-flex min-h-[44px] sm:min-h-0 items-center font-mono text-xs font-semibold text-ink-primary hover:text-cyan-glow hover:underline tabular-nums">
                                    {{ $inc->cargoBooking->tracking_number }}
                                </a>
                            @else
                                <span class="text-ink-muted">—</span>
                            @endif
                        </td>
                        <td>
                            <x-ui.badge tone="crimson" size="xs">{{ str_replace('_', ' ', $inc->incident_type) }}</x-ui.badge>
                        </td>
                        <td class="font-mono tabular-nums whitespace-nowrap">
                            @if ($inc->requested_amount > 0)
                                <span class="font-semibold text-ink-primary">IDR {{ number_format($inc->requested_amount, 0, ',', '.') }}</span>
                            @else
                                <span class="text-ink-muted">—</span>
                            @endif
                        </td>
                        <td class="text-xs text-ink-secondary">{{ $inc->reporter?->user?->name ?? 'Operator' }}</td>
                        <td>
                            <x-ui.badge :tone="$approvalTone" size="sm" dot>
                                {{ str_replace('_', ' ', $inc->approval_status) }}
                            </x-ui.badge>
                        </td>
                        <td class="font-mono text-xs text-ink-muted tabular-nums whitespace-nowrap">
                            {{ $inc->created_at->format('d M Y, H:i') }}
                        </td>
                        <td class="text-right">
                            <x-ui.button :href="route('operator.incidents.show', $inc->id)" variant="secondary" size="sm">
                                Inspect
                            </x-ui.button>
                        </td>
                    </tr>
                @endforeach

                @if ($incidents->hasPages())
                    <x-slot:pagination>
                        {{ $incidents->links() }}
                    </x-slot:pagination>
                @endif
            </x-ui.table>
        @endif
    </x-ui.card>
</div>
@endsection
