@extends('layouts.dashboard')

@section('title', 'Incident Ticket: ' . $incident->incident_ticket_no)

@section('content')
@php
    $approvalTone = match ($incident->approval_status) {
        'PENDING_REVIEW' => 'amber',
        'APPROVED_BY_ADMIN' => 'emerald',
        'REJECTED' => 'crimson',
        default => 'slate',
    };
    $booking = $incident->cargoBooking;
@endphp

<div class="space-y-5 min-w-0">
    <x-layout.page-header
        :title="'Incident Ticket: ' . $incident->incident_ticket_no"
        :subtitle="'Filed on ' . $incident->created_at->format('d M Y, H:i T')"
        :badge="str_replace('_', ' ', $incident->approval_status)"
        :badge-tone="$approvalTone"
    >
        <x-slot:breadcrumbs>
            <a href="{{ route('operator.incidents.index') }}" class="inline-flex min-h-[44px] sm:min-h-0 items-center hover:text-cyan-glow transition">Incidents</a>
            <span aria-hidden="true">/</span>
            <span class="font-mono text-ink-primary">{{ $incident->incident_ticket_no }}</span>
        </x-slot:breadcrumbs>
        <x-slot:actions>
            <x-ui.button :href="route('operator.incidents.index')" variant="secondary" size="sm">
                Back to Incidents
            </x-ui.button>
            @if ($booking)
                <x-ui.button :href="route('operator.bookings.show', $booking->id)" variant="primary" size="sm" icon="clipboard">
                    Inspect Consignment
                </x-ui.button>
            @endif
        </x-slot:actions>
    </x-layout.page-header>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start min-w-0">
        <div class="lg:col-span-8 min-w-0">
            <x-ui.card title="Escalation Report & Governance Notes" icon="alert">
                <dl class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs mb-5">
                    <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
                        <dt class="text-ink-muted">Incident Category</dt>
                        <dd class="mt-1"><x-ui.badge tone="crimson" size="xs">{{ str_replace('_', ' ', $incident->incident_type) }}</x-ui.badge></dd>
                    </div>
                    <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
                        <dt class="text-ink-muted">Requested Cost</dt>
                        <dd class="mt-1 font-mono tabular-nums font-bold text-ink-primary">
                            {{ $incident->requested_amount > 0 ? 'IDR ' . number_format($incident->requested_amount, 0, ',', '.') : 'No cost impact' }}
                        </dd>
                    </div>
                    <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
                        <dt class="text-ink-muted">Reported By</dt>
                        <dd class="mt-1 font-semibold text-ink-primary">{{ $incident->reporter?->user?->name ?? 'Field Officer' }}</dd>
                    </div>
                </dl>

                <div class="rounded-xl border border-border-hairline bg-surface-0/80 p-4 space-y-2">
                    <h4 class="text-xs font-semibold uppercase tracking-wider text-ink-muted">Official Incident Rationale / Admin Notes</h4>
                    <p class="text-sm text-ink-primary leading-relaxed whitespace-pre-line">{{ $incident->admin_notes ?: 'No additional notes recorded.' }}</p>
                </div>
            </x-ui.card>
        </div>

        <div class="lg:col-span-4 min-w-0">
            <x-ui.card title="Linked Consignment" icon="box">
                @if ($booking)
                    <dl class="space-y-3 text-xs">
                        <div>
                            <dt class="text-ink-muted">Tracking Number</dt>
                            <dd class="mt-0.5 font-mono font-bold text-cyan-glow tabular-nums">{{ $booking->tracking_number }}</dd>
                        </div>
                        <div>
                            <dt class="text-ink-muted">Corridor</dt>
                            <dd class="mt-0.5 font-mono font-semibold text-ink-primary">
                                {{ $booking->route?->origin_port_id ?? $booking->origin_hub_id ?? '-' }} &rarr; {{ $booking->route?->destination_port_id ?? $booking->destination_hub_id ?? '-' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-ink-muted">Cargo Status</dt>
                            <dd class="mt-1"><x-ui.badge :status="$booking->cargo_status" size="xs" dot>{{ str_replace('_', ' ', $booking->cargo_status) }}</x-ui.badge></dd>
                        </div>
                    </dl>
                @else
                    <p class="text-xs text-ink-muted">No linked consignment found.</p>
                @endif
            </x-ui.card>
        </div>
    </div>
</div>
@endsection
