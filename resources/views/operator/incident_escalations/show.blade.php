@extends('layouts.dashboard')

@section('title', __('Incident Ticket: :ticket', ['ticket' => $incident->incident_ticket_no]))

@section('content')
@php
    $approvalTone = match ($incident->approval_status) {
        'PENDING_REVIEW' => 'amber',
        'APPROVED_BY_ADMIN' => 'emerald',
        'APPROVED_REFUND' => 'cyan',
        'APPROVED_PARTIAL_DEMURRAGE' => 'indigo',
        'REJECTED' => 'crimson',
        default => 'slate',
    };
    $approvalLabel = match ($incident->approval_status) {
        'PENDING_REVIEW' => __('Pending Admin Adjudication'),
        'APPROVED_BY_ADMIN' => __('Approved by Admin'),
        'APPROVED_REFUND' => __('Refund Approved'),
        'APPROVED_PARTIAL_DEMURRAGE' => __('Partial Demurrage Approved'),
        'REJECTED' => __('Escalation Rejected'),
        default => __(str_replace('_', ' ', (string) $incident->approval_status)),
    };
    $categoryTone = match ($incident->incident_type) {
        'DAMAGE_CLAIM', 'SEAL_TAMPER_ALERT', 'CUSTOMS_SEIZURE' => 'crimson',
        'WEATHER_HOLD', 'SLA_BREACH', 'CAPACITY_OVERLOAD' => 'amber',
        'FIELD_COST' => 'indigo',
        default => 'crimson',
    };
    $booking = $incident->cargoBooking;
    $incidentPhotos = $booking
        ? $booking->inspectionPhotos->filter(fn ($photo): bool => $photo->stage === 'INCIDENT' && str_contains((string) $photo->caption, $incident->incident_ticket_no))->values()
        : collect();
    $trackingTimeline = $booking
        ? $booking->trackingEvents
        : collect();
@endphp

<div class="w-full min-w-0 space-y-5">
    {{-- Compact Single-Row Breadcrumb Sub-Header --}}
    <header class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] px-4 py-3 sm:px-5 flex flex-wrap items-center justify-between gap-3 min-w-0">
        <div class="flex flex-wrap items-center gap-2 min-w-0">
            <a
                href="{{ route('operator.incidents.index') }}"
                class="inline-flex min-h-[44px] sm:min-h-[36px] items-center gap-1.5 text-xs font-medium text-[#A1A7B3] hover:text-[#F3F4F6] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF] rounded-lg px-1.5 -ml-1.5"
            >
                <span aria-hidden="true">&larr;</span>
                <span>{{ __('Incidents') }}</span>
            </a>
            <span class="text-[#7C8494]" aria-hidden="true">/</span>
            <h1 class="font-mono text-sm sm:text-base font-bold tracking-tight text-[#F3F4F6] tabular-nums truncate">
                {{ $incident->incident_ticket_no }}
            </h1>
            <span class="hidden sm:inline text-xs text-[#A1A7B3] truncate">
                &middot; {{ __('Filed on :date', ['date' => $incident->created_at?->format('d M Y, H:i T') ?? '-']) }}
            </span>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <x-ui.badge :tone="$approvalTone" size="md" dot>
                {{ __(str_replace('_', ' ', (string) $incident->approval_status)) }}
            </x-ui.badge>

            @if ($booking)
                <a
                    href="{{ route('operator.bookings.show', $booking->id) }}"
                    class="min-h-[44px] sm:min-h-[36px] inline-flex items-center justify-center gap-1.5 rounded-full bg-[#1A73FF] hover:bg-[#1461DB] px-3.5 py-1.5 text-xs font-semibold text-white transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                >
                    <x-icon name="clipboard" :size="14" />
                    <span>{{ __('Inspect Consignment') }}</span>
                </a>
            @endif
        </div>
    </header>
    <x-ui.card :title="__('Operational handling')">
        <p class="text-sm">{{ __($incident->handling_status) }} · {{ __($incident->severity ?? 'Unknown') }}</p>
        <p class="text-xs text-ink-muted">{{ __('Detected') }} {{ ($incident->detected_at ?? $incident->created_at)?->format('d M Y H:i T') }}</p>
        @if ($incident->resolved_at)
            <p class="text-xs text-ink-muted">{{ __('Resolved') }} {{ $incident->resolved_at->format('d M Y H:i T') }}</p>
        @elseif ($booking && \App\Modules\Shared\Models\OpsCargoBooking::forOperatorCountry(auth('operator')->user()->operatorProfile)->whereKey($booking->id)->exists())
            <form class="mt-2" method="POST" action="{{ route('operator.incidents.handling', $incident->id) }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="handling_status" value="{{ $incident->handling_status === 'OPEN' ? 'INVESTIGATING' : 'RESOLVED' }}">
                <x-ui.button type="submit">{{ $incident->handling_status === 'OPEN' ? __('Start investigation') : __('Resolve exception') }}</x-ui.button>
                @error('handling_status')<p role="alert" class="text-sm text-red-400">{{ $message }}</p>@enderror
            </form>
        @endif
    </x-ui.card>


    {{-- Pattern C: 2-Column Obsidian Bento Detail & Evidence Timeline --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start min-w-0">
        <div class="lg:col-span-8 space-y-5 min-w-0">
            {{-- Escalation Report & Governance Notes --}}
            <section class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] p-5 sm:p-6 space-y-5 min-w-0">
                <div class="flex items-center gap-3 border-b border-white/[0.07] pb-4 min-w-0">
                    <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-[#EF4444]/35 bg-[#EF4444]/14 text-[#F87171]">
                        <x-icon name="alert" :size="18" />
                    </span>
                    <div class="min-w-0">
                        <h2 class="font-display text-base font-semibold text-[#F3F4F6] leading-snug">
                            {{ __('Escalation Report & Governance Notes') }}
                        </h2>
                        <p class="mt-0.5 text-xs text-[#A1A7B3]">
                            {{ $approvalLabel }}
                        </p>
                    </div>
                </div>

                <dl class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                    <div class="rounded-xl border border-white/[0.08] bg-[#13161B] p-3.5">
                        <dt class="text-[#A1A7B3]">{{ __('Incident Category') }}</dt>
                        <dd class="mt-1.5">
                            <x-ui.badge :tone="$categoryTone" size="xs" dot>{{ __(str_replace('_', ' ', (string) $incident->incident_type)) }}</x-ui.badge>
                        </dd>
                    </div>
                    <div class="rounded-xl border border-white/[0.08] bg-[#13161B] p-3.5">
                        <dt class="text-[#A1A7B3]">{{ __('Requested Cost') }}</dt>
                        <dd class="mt-1.5 font-mono tabular-nums font-bold text-[#F3F4F6]">
                            {{ $incident->requested_amount > 0 ? 'IDR ' . number_format($incident->requested_amount, 0, ',', '.') : __('No cost impact') }}
                        </dd>
                    </div>
                    <div class="rounded-xl border border-white/[0.08] bg-[#13161B] p-3.5">
                        <dt class="text-[#A1A7B3]">{{ __('Reported By') }}</dt>
                        <dd class="mt-1.5 font-semibold text-[#F3F4F6]">
                            {{ $incident->reporter?->user?->name ?? __('Field Officer') }}
                        </dd>
                    </div>
                </dl>

                <div class="rounded-xl border border-white/[0.08] bg-[#13161B] p-4 space-y-2">
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-[#A1A7B3]">
                        {{ __('Official Incident Rationale / Admin Notes') }}
                    </h3>
                    <p class="text-sm text-[#F3F4F6] leading-relaxed whitespace-pre-line break-words">
                        {{ $incident->admin_notes ?: ($incident->reported_by_role === 'OPERATOR' ? $incident->claim_description : null) ?: __('No additional notes recorded.') }}
                    </p>
                </div>

                @if ($incident->reported_by_role === 'CUSTOMER' && filled($incident->claim_description))
                    <div class="rounded-xl border border-[#F59E0B]/30 bg-[#13161B] p-4 space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="text-xs font-semibold uppercase tracking-wider text-[#FBBF24]">
                                {{ __('Customer Claim') }}
                            </h3>
                            @if ($incident->claim_category)
                                <x-ui.badge tone="amber" size="xs">{{ __(str_replace('_', ' ', (string) $incident->claim_category)) }}</x-ui.badge>
                            @endif
                        </div>
                        <p class="text-sm text-[#F3F4F6] leading-relaxed whitespace-pre-line break-words">
                            {{ $incident->claim_description }}
                        </p>
                    </div>
                @endif
            </section>

            {{-- Evidence & Audit Timeline --}}
            <section class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] p-5 sm:p-6 space-y-4 min-w-0">
                <div class="flex items-center justify-between gap-3 border-b border-white/[0.07] pb-3.5 min-w-0">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-[#1A73FF]/35 bg-[#1A73FF]/12 text-[#60A5FA]">
                            <x-icon name="route" :size="16" />
                        </span>
                        <h2 class="font-display text-base font-semibold text-[#F3F4F6]">
                            {{ __('Evidence & Audit Timeline') }}
                        </h2>
                    </div>
                    @if ($incident->sla_response_minutes !== null)
                        <span class="inline-flex items-center rounded-full bg-[#13161B] border border-white/[0.10] px-2.5 py-1 font-mono text-[11px] font-semibold tabular-nums text-[#A1A7B3]">
                            {{ __('SLA Response') }}: {{ __(':minutes min', ['minutes' => $incident->sla_response_minutes]) }}
                        </span>
                    @endif
                </div>

                <ol class="space-y-2.5">
                    <li class="rounded-xl bg-[#13161B] border border-white/[0.08] p-3.5 flex items-start justify-between gap-3">
                        <div class="flex items-start gap-2.5 min-w-0">
                            <span class="mt-1.5 h-2 w-2 rounded-full bg-[#1A73FF] shrink-0" aria-hidden="true"></span>
                            <div class="min-w-0">
                                <p class="text-xs font-semibold text-[#F3F4F6]">{{ __('Ticket Filed') }}</p>
                                <p class="mt-0.5 text-xs text-[#A1A7B3] font-mono tabular-nums">
                                    {{ $incident->incident_ticket_no }} &middot; {{ __(str_replace('_', ' ', (string) $incident->incident_type)) }}
                                </p>
                            </div>
                        </div>
                        <span class="font-mono text-[11px] text-[#A1A7B3] tabular-nums shrink-0">
                            {{ $incident->created_at?->format('d M Y, H:i') ?? '-' }}
                        </span>
                    </li>

                    @foreach ($trackingTimeline as $event)
                        <li class="rounded-xl bg-[#13161B] border border-white/[0.08] p-3.5 flex items-start justify-between gap-3">
                            <div class="flex items-start gap-2.5 min-w-0">
                                <span class="mt-1.5 h-2 w-2 rounded-full bg-[#F59E0B] shrink-0" aria-hidden="true"></span>
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold text-[#F3F4F6] break-words">{{ $event->event_name }}</p>
                                    @if ($metadata = $event->displayMetadata(staff: true))
                                        <p class="mt-0.5 text-[11px] text-[#A1A7B3]">{{ $metadata }}</p>
                                    @endif
                                    <p class="mt-0.5 font-mono text-[11px] text-[#A1A7B3]">
                                        {{ __(str_replace('_', ' ', (string) $event->current_status)) }}
                                    </p>
                                </div>
                            </div>
                            <span class="font-mono text-[11px] text-[#A1A7B3] tabular-nums shrink-0">
                                {{ app(\App\Modules\Shared\Services\UserTimezoneService::class)->format($event->effectiveTimestamp(), format: 'd M Y, H:i T') }}
                            </span>
                        </li>
                    @endforeach

                    <li class="rounded-xl bg-[#13161B] border border-white/[0.08] p-3.5 flex items-start justify-between gap-3">
                        <div class="flex items-start gap-2.5 min-w-0">
                            <span class="mt-1.5 h-2 w-2 rounded-full {{ $incident->approval_status === 'REJECTED' ? 'bg-[#EF4444]' : ($incident->approval_status === 'PENDING_REVIEW' ? 'bg-[#F59E0B]' : 'bg-[#22C55E]') }} shrink-0" aria-hidden="true"></span>
                            <div class="min-w-0">
                                <p class="text-xs font-semibold text-[#F3F4F6]">{{ __('Governance Status') }}</p>
                                <p class="mt-0.5 text-xs text-[#A1A7B3]">{{ $approvalLabel }}</p>
                            </div>
                        </div>
                        <span class="font-mono text-[11px] text-[#A1A7B3] tabular-nums shrink-0">
                            {{ $incident->updated_at?->format('d M Y, H:i') ?? '-' }}
                        </span>
                    </li>
                </ol>
            </section>

            @if ($booking)
                <x-ui.photo-gallery :photos="$incidentPhotos" role="operator" />
            @endif
        </div>

        <aside class="lg:col-span-4 space-y-4 min-w-0">
            <section class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] p-5 space-y-4 min-w-0">
                <div class="flex items-center gap-2.5 border-b border-white/[0.07] pb-3 min-w-0">
                    <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-[#1A73FF]/35 bg-[#1A73FF]/12 text-[#60A5FA]">
                        <x-icon name="box" :size="16" />
                    </span>
                    <h2 class="font-display text-sm font-semibold text-[#F3F4F6]">
                        {{ __('Linked Consignment') }}
                    </h2>
                </div>

                @if ($booking)
                    <dl class="space-y-3 text-xs">
                        <div class="rounded-xl bg-[#13161B] border border-white/[0.08] p-3">
                            <dt class="text-[#A1A7B3]">{{ __('Tracking Number') }}</dt>
                            <dd class="mt-1 font-mono font-bold text-[#60A5FA] tabular-nums">{{ $booking->tracking_number }}</dd>
                        </div>
                        <div class="rounded-xl bg-[#13161B] border border-white/[0.08] p-3">
                            <dt class="text-[#A1A7B3]">{{ __('Corridor') }}</dt>
                            <dd class="mt-1 font-mono font-semibold text-[#F3F4F6]">
                                {{ $booking->route?->origin_port_id ?? $booking->origin_hub_id ?? '-' }} &rarr; {{ $booking->route?->destination_port_id ?? $booking->destination_hub_id ?? '-' }}
                            </dd>
                        </div>
                        <div class="rounded-xl bg-[#13161B] border border-white/[0.08] p-3">
                            <dt class="text-[#A1A7B3]">{{ __('Cargo Status') }}</dt>
                            <dd class="mt-1.5">
                                <x-ui.badge :status="$booking->cargo_status" size="xs" dot>{{ __(str_replace('_', ' ', (string) $booking->cargo_status)) }}</x-ui.badge>
                            </dd>
                        </div>
                        <div class="rounded-xl bg-[#13161B] border border-white/[0.08] p-3">
                            <dt class="text-[#A1A7B3]">{{ __('Service Tier') }}</dt>
                            <dd class="mt-1 font-mono font-semibold text-[#F3F4F6]">{{ __($booking->service_tier ?? 'STANDARD') }}</dd>
                        </div>
                    </dl>

                    <a
                        href="{{ route('operator.bookings.show', $booking->id) }}"
                        class="w-full min-h-[44px] inline-flex items-center justify-center gap-2 rounded-full bg-[#1A73FF] hover:bg-[#1461DB] px-4 py-2 text-xs font-semibold text-white transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                    >
                        <x-icon name="clipboard" :size="15" />
                        <span>{{ __('Inspect Consignment') }}</span>
                    </a>
                @else
                    <p class="text-xs text-[#A1A7B3]">{{ __('No linked consignment found.') }}</p>
                @endif
            </section>

            <section class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] p-5 space-y-3 min-w-0">
                <div class="flex items-center gap-2.5 border-b border-white/[0.07] pb-3 min-w-0">
                    <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-white/[0.12] bg-[#13161B] text-[#A1A7B3]">
                        <x-icon name="shield" :size="16" />
                    </span>
                    <h2 class="font-display text-sm font-semibold text-[#F3F4F6]">
                        {{ __('Governance Status') }}
                    </h2>
                </div>

                <p class="text-xs text-[#A1A7B3] leading-relaxed">
                    {{ in_array($incident->approval_status, ['PENDING', 'PENDING_REVIEW'], true) ? __('Awaiting Admin Governance review against the active Escrow Ledger.') : $approvalLabel }}
                </p>

                <a
                    href="{{ route('operator.incidents.index') }}"
                    class="w-full min-h-[44px] inline-flex items-center justify-center gap-2 rounded-full bg-[#13161B] border border-white/[0.12] hover:border-[#1A73FF]/60 hover:bg-[#1A1E26] px-4 py-2 text-xs font-semibold text-[#F3F4F6] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                >
                    <span aria-hidden="true">&larr;</span>
                    <span>{{ __('Back to Incident Queue') }}</span>
                </a>
            </section>
        </aside>
    </div>
</div>
@endsection
