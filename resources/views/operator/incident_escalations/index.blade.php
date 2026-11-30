@extends('layouts.dashboard')

@section('title', __('Field Incidents & Escalations'))
@section('operator-viewport-lock', '1')

@section('content')
<div class="w-full min-w-0 flex flex-col lg:flex-1 lg:min-h-0">
    <h1 class="sr-only">{{ __('Field Incidents & Operational Escalations') }}</h1>

    <section class="rounded-2xl bg-[#0B0D10] border border-white/[0.08] overflow-hidden min-w-0 flex flex-col lg:flex-1 lg:min-h-0" aria-label="{{ __('Escalated Incident Tickets') }}">
        {{-- Single-Row Toolbar: Status Filter Pills (Left) + Incident Search (Right) --}}
        <header class="shrink-0 px-3.5 sm:px-4 py-2.5 border-b border-white/[0.07] bg-[#0D1015] flex flex-col lg:flex-row lg:items-center lg:justify-between gap-2.5 min-w-0">
            <nav aria-label="{{ __('Filter incidents by status') }}" class="flex flex-wrap items-center gap-1.5 min-w-0">
                @foreach (['all' => __('All'), 'pending' => __('Pending Review'), 'approved' => __('Approved'), 'rejected' => __('Rejected')] as $key => $label)
                    <a href="{{ route('operator.incidents.index', array_filter(['status' => $key, 'q' => $term])) }}"
                        data-incident-filter="{{ $key }}" @if ($activeBucket === $key) aria-current="page" @endif
                        @class([
                            'min-h-11 inline-flex items-center gap-1.5 rounded-full border px-3 text-xs font-semibold focus-visible:ring-2',
                            'border-[#1A73FF] bg-[#1A73FF] text-white' => $activeBucket === $key,
                            'border-white/10 bg-[#13161B] text-ink-primary' => $activeBucket !== $key,
                        ])>
                        {{ $label }} <span class="font-mono tabular-nums">{{ $bucketCounts[$key] }}</span>
                    </a>
                @endforeach
            </nav>
            <div class="flex flex-wrap items-center gap-2">
                <form method="GET" action="{{ route('operator.incidents.index') }}" class="flex items-center gap-2 min-w-0">
                    <input type="hidden" name="status" value="{{ $activeBucket }}">
                    <label for="incidentQueueSearch" class="sr-only">{{ __('Search incident tickets') }}</label>
                    <input id="incidentQueueSearch" type="search" name="q" value="{{ $term }}"
                        placeholder="{{ __('Search ticket or tracking number') }}" class="fc-input min-w-0">
                    <x-ui.button type="submit" variant="secondary">{{ __('Search') }}</x-ui.button>
                </form>
                <x-ui.button :href="route('operator.incidents.create')">{{ __('File Incident') }}</x-ui.button>
            </div>
        </header>

        @if ($incidents->isEmpty())
            <div class="flex-1 min-h-0 flex items-center justify-center p-6">
                <x-ui.empty-state
                    icon="shield"
                    :title="__('No incidents match this search')"
                />
            </div>
        @else
            <div class="lg:flex-1 lg:min-h-0 overflow-x-auto lg:overflow-y-auto op-thin-scroll">
                <table class="fc-table cockpit-table-card w-full text-left text-xs text-ink-secondary [&_th]:px-2.5 [&_td]:px-2.5">
                    <thead class="lg:sticky lg:top-0 lg:z-10">
                        <tr>
                            <th>{{ __('Ticket #') }} &middot; {{ __('Waybill') }}</th>
                            <th>{{ __('Incident Category') }}</th>
                            <th>{{ __('Requested Cost') }}</th>
                            <th>{{ __('Reported By') }}</th>
                            <th>{{ __('Approval Status') }}</th>
                            <th>{{ __('Date') }}</th>
                            <th class="text-right">{{ __('Action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($incidents as $inc)
                            @php
                                $approvalTone = match ($inc->approval_status) {
                                    'PENDING_REVIEW' => 'amber',
                                    'APPROVED_BY_ADMIN' => 'emerald',
                                    'APPROVED_REFUND' => 'cyan',
                                    'APPROVED_PARTIAL_DEMURRAGE' => 'indigo',
                                    'REJECTED' => 'crimson',
                                    default => 'slate',
                                };
                                $categoryTone = match ($inc->incident_type) {
                                    'DAMAGE_CLAIM', 'SEAL_TAMPER_ALERT', 'CUSTOMS_SEIZURE' => 'crimson',
                                    'WEATHER_HOLD', 'SLA_BREACH', 'CAPACITY_OVERLOAD' => 'amber',
                                    'FIELD_COST' => 'indigo',
                                    default => 'crimson',
                                };
                                $filterBucket = match (true) {
                                    $inc->approval_status === 'PENDING_REVIEW' => 'pending',
                                    in_array($inc->approval_status, ['APPROVED_BY_ADMIN', 'APPROVED_REFUND', 'APPROVED_PARTIAL_DEMURRAGE'], true) => 'approved',
                                    $inc->approval_status === 'REJECTED' => 'rejected',
                                    default => 'other',
                                };
                                $searchText = strtolower(trim(implode(' ', [
                                    $inc->incident_ticket_no,
                                    $inc->cargoBooking?->tracking_number ?? '',
                                    $inc->incident_type,
                                    $inc->reporter?->user?->name ?? '',
                                    $inc->approval_status,
                                ])));
                            @endphp
                            <tr data-incident-row data-incident-bucket="{{ $filterBucket }}" data-incident-search="{{ $searchText }}">
                                <td data-label="{{ __('Ticket #') }} &middot; {{ __('Waybill') }}" class="min-w-0">
                                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-[#A1A7B3] mb-0.5">{{ __('Ticket #') }}</span>
                                    <a
                                        href="{{ route('operator.incidents.show', $inc->id) }}"
                                        class="inline-flex min-h-[44px] sm:min-h-0 items-center font-mono text-xs font-bold text-[#60A5FA] hover:text-[#93C5FD] hover:underline tabular-nums whitespace-nowrap"
                                    >
                                        {{ $inc->incident_ticket_no }}
                                    </a>
                                    @if ($inc->cargoBooking)
                                        <div class="mt-0.5">
                                            <a
                                                href="{{ route('operator.bookings.show', $inc->cargoBooking->id) }}"
                                                class="font-mono text-[11px] font-semibold text-[#A1A7B3] hover:text-[#F3F4F6] hover:underline tabular-nums whitespace-nowrap"
                                            >
                                                {{ $inc->cargoBooking->tracking_number }}
                                            </a>
                                        </div>
                                    @endif
                                </td>

                                <td data-label="{{ __('Incident Category') }}">
                                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-[#A1A7B3] mb-0.5">{{ __('Incident Category') }}</span>
                                    <x-ui.badge :tone="$categoryTone" size="xs" dot>{{ __(str_replace('_', ' ', (string) $inc->incident_type)) }}</x-ui.badge>
                                </td>

                                <td data-label="{{ __('Requested Cost') }}" class="font-mono tabular-nums whitespace-nowrap">
                                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-[#A1A7B3] mb-0.5">{{ __('Requested Cost') }}</span>
                                    @if ($inc->requested_amount > 0)
                                        <span class="font-semibold text-[#F3F4F6]">IDR {{ number_format($inc->requested_amount, 0, ',', '.') }}</span>
                                    @else
                                        <span class="text-[#A1A7B3]">-</span>
                                    @endif
                                </td>

                                <td data-label="{{ __('Reported By') }}" class="text-xs text-[#A1A7B3] max-w-[130px]">
                                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-[#A1A7B3] mb-0.5">{{ __('Reported By') }}</span>
                                    <span class="block truncate">{{ $inc->reporter?->user?->name ?? __('Operator') }}</span>
                                </td>

                                <td data-label="{{ __('Approval Status') }}">
                                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-[#A1A7B3] mb-0.5">{{ __('Approval Status') }}</span>
                                    <x-ui.badge :tone="$approvalTone" size="sm" dot>
                                        {{ __(str_replace('_', ' ', (string) $inc->approval_status)) }}
                                    </x-ui.badge>
                                </td>

                                <td data-label="{{ __('Date') }}" class="font-mono text-xs text-[#A1A7B3] tabular-nums whitespace-nowrap">
                                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-[#A1A7B3] mb-0.5">{{ __('Date') }}</span>
                                    {{ $inc->created_at?->format('d M Y, H:i') ?? '-' }}
                                </td>

                                <td data-label="{{ __('Action') }}" class="text-right">
                                    <div class="inline-flex items-center justify-start sm:justify-end">
                                        <a
                                            href="{{ route('operator.incidents.show', $inc->id) }}"
                                            class="min-h-[44px] sm:min-h-[34px] inline-flex items-center justify-center gap-1.5 rounded-full bg-[#13161B] border border-white/[0.12] hover:border-[#1A73FF]/60 hover:bg-[#1A1E26] px-3.5 py-1.5 text-xs font-semibold text-[#F3F4F6] transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                                        >
                                            <x-icon name="clipboard" :size="14" class="text-[#60A5FA]" />
                                            <span>{{ __('Inspect') }}</span>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach

                        <tr id="incidentFilterEmptyRow" class="hidden">
                            <td colspan="7" class="py-8 text-center text-xs text-[#A1A7B3]">
                                {{ __('No incidents match the current filter.') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            @if ($incidents->hasPages())
                <footer class="shrink-0 px-4 py-2.5 lg:pr-[225px] border-t border-white/[0.07] bg-[#0B0D10]">
                    {{ $incidents->links() }}
                </footer>
            @endif
        @endif
    </section>
</div>
@endsection
