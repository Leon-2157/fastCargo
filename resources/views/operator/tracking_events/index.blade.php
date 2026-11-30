@extends('layouts.dashboard')

@section('title', __('Milestone & Tracking Dispatch'))
@section('operator-viewport-lock', '1')

@section('content')
@php
    $activity = app(\App\Modules\Customer\Services\CustomerDashboardActivity::class);
    $tz = app(\App\Modules\Shared\Services\UserTimezoneService::class);
    $operatorUser = auth('operator')->user();
    $firstBooking = $bookings->first();
@endphp

<div class="w-full min-w-0 flex flex-col gap-3 lg:flex-1 lg:min-h-0">
    <h1 class="sr-only">{{ __('Milestone Events & Tracking Dispatch') }}</h1>

    <form method="GET" action="{{ route('operator.tracking.index') }}" class="flex flex-wrap items-end gap-2">
        <x-ui.input type="search" name="q" :label="__('Search tracking number')" :value="$term" />
        <x-ui.button type="submit" variant="secondary">{{ __('Search') }}</x-ui.button>
    </form>

    {{-- Compact Single-Row Quick Milestone Event Log Bar (#bookingSelect preserved) --}}
    @if ($bookings->isNotEmpty() && $firstBooking)
        <section class="shrink-0 rounded-2xl bg-[#0B0D10] border border-white/[0.08] px-4 py-3 min-w-0" aria-label="{{ __('Quick Milestone Event Log') }}">
            <form
                id="quickMilestoneLogForm"
                method="POST"
                action="{{ route('operator.tracking.event', $firstBooking->id, false) }}"
                class="grid grid-cols-1 md:grid-cols-12 gap-2.5 items-end"
            >
                @csrf

                <div class="md:col-span-4 space-y-1 min-w-0">
                    <label for="bookingSelect" class="fc-label block text-[11px]">
                        {{ __('Quick Milestone Event Log') }} &middot; {{ __('Select Consignment') }}
                    </label>
                    <select
                        id="bookingSelect"
                        class="fc-select w-full min-h-[40px] sm:min-h-[38px] font-mono text-xs"
                        required
                    >
                        @foreach ($bookings as $optBooking)
                            @php
                                $optOrigId = $optBooking->route?->origin_port_id ?? $optBooking->origin_hub_id ?? 'ORIG';
                                $optDestId = $optBooking->route?->destination_port_id ?? $optBooking->destination_hub_id ?? 'DEST';
                            @endphp
                            <option
                                value="{{ $optBooking->id }}"
                                data-action="{{ route('operator.tracking.event', $optBooking->id, false) }}"
                                data-status="{{ __(str_replace('_', ' ', $optBooking->cargo_status)) }}"
                            >
                                {{ $optBooking->tracking_number }} ({{ $optOrigId }} -> {{ $optDestId }} | {{ __(str_replace('_', ' ', (string) $optBooking->cargo_status)) }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="md:col-span-3 space-y-1 min-w-0">
                    <label for="quickEventName" class="fc-label block text-[11px]">
                        {{ __('Milestone Event Name') }}
                    </label>
                    <input
                        id="quickEventName"
                        type="text"
                        name="event_name"
                        class="fc-input w-full min-h-[40px] sm:min-h-[38px] text-xs"
                        placeholder="{{ __('e.g. Cleared Customs') }}"
                        required
                    >
                </div>

                <div class="md:col-span-3 space-y-1 min-w-0">
                    <label for="quickEventStatus" class="fc-label block text-[11px]">
                        {{ __('Milestone Status') }}
                    </label>
                    <input id="quickEventStatus" class="fc-input w-full text-xs"
                        value="{{ __(str_replace('_', ' ', $firstBooking->cargo_status)) }}" readonly>
                </div>

                <div class="md:col-span-2 min-w-0">
                    <button
                        type="submit"
                        class="w-full min-h-[40px] sm:min-h-[38px] inline-flex items-center justify-center gap-1.5 rounded-full bg-[#1A73FF] hover:bg-[#1461DB] px-4 py-1.5 text-xs font-semibold text-white shadow-[0_4px_14px_-4px_rgba(26,115,255,0.55)] transition cursor-pointer whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                    >
                        <x-icon name="plus" :size="14" />
                        <span>{{ __('Log Milestone') }}</span>
                    </button>
                </div>
            </form>
        </section>
    @endif

    {{-- Full-Height Internal-Scroll Consignments Milestone Queue --}}
    <section class="rounded-2xl bg-[#0B0D10] border border-white/[0.08] overflow-hidden min-w-0 flex flex-col lg:flex-1 lg:min-h-0" aria-label="{{ __('Active Consignments Queue (:count)', ['count' => $bookings->total()]) }}">
        @if ($bookings->isEmpty())
            <div class="flex-1 min-h-0 flex items-center justify-center p-6">
                <x-ui.empty-state
                    icon="route"
                    :title="__('No active consignments pending milestones')"
                    :description="__('Active paid consignments in transit will appear here for milestone dispatch.')"
                />
            </div>
        @else
            <div class="lg:flex-1 lg:min-h-0 overflow-x-auto lg:overflow-y-auto op-thin-scroll">
                <table class="fc-table cockpit-table-card w-full text-left text-xs text-ink-secondary [&_th]:px-2.5 [&_td]:px-2.5">
                    <thead class="lg:sticky lg:top-0 lg:z-10">
                        <tr>
                            <th>{{ __('Tracking #') }}</th>
                            <th>{{ __('Corridor') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th>{{ __('Latest Milestone') }}</th>
                            <th>{{ __('Log New Milestone') }}</th>
                            <th class="text-right">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($bookings as $booking)
                            @php
                                $latestEvent = $booking->trackingEvents->first();
                                $trkOrigId = $booking->route?->origin_port_id ?? $booking->origin_hub_id ?? 'ORIG';
                                $trkDestId = $booking->route?->destination_port_id ?? $booking->destination_hub_id ?? 'DEST';
                            @endphp
                            <tr>
                                <td data-label="{{ __('Tracking #') }}" class="min-w-0">
                                    <a
                                        href="{{ route('operator.bookings.show', $booking->id, false) }}"
                                        class="inline-flex min-h-[44px] sm:min-h-0 items-center font-mono text-sm font-bold text-[#60A5FA] hover:text-[#93C5FD] hover:underline tabular-nums whitespace-nowrap"
                                    >
                                        {{ $booking->tracking_number }}
                                    </a>
                                </td>

                                <td data-label="{{ __('Corridor') }}" class="min-w-0">
                                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-[#7C8494] mb-0.5">{{ __('Corridor') }}</span>
                                    <div class="flex flex-wrap items-center gap-1.5 font-mono text-xs whitespace-nowrap">
                                        <x-ui.badge tone="slate" size="xs">{{ $trkOrigId }}</x-ui.badge>
                                        <span class="text-[#7C8494]" aria-hidden="true">&rarr;</span>
                                        <x-ui.badge tone="cyan" size="xs">{{ $trkDestId }}</x-ui.badge>
                                    </div>
                                </td>

                                <td data-label="{{ __('Status') }}">
                                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-[#7C8494] mb-0.5">{{ __('Status') }}</span>
                                    <x-ui.badge :status="$booking->cargo_status" size="xs" dot>
                                        {{ __(str_replace('_', ' ', $booking->cargo_status)) }}
                                    </x-ui.badge>
                                </td>

                                <td data-label="{{ __('Latest Milestone') }}" class="text-xs min-w-[150px]">
                                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-[#7C8494] mb-0.5">{{ __('Latest Milestone') }}</span>
                                    @if ($latestEvent)
                                        <div class="font-semibold text-[#F3F4F6]">{{ $activity->localizeNotificationText((string) $latestEvent->event_name) }}</div>
                                        <div class="font-mono text-[#A1A7B3] tabular-nums">{{ $tz->format($latestEvent->effectiveTimestamp(), $operatorUser, 'd M Y, H:i T') }}</div>
                                    @else
                                        <span class="text-[#7C8494]">{{ __('No milestones recorded yet') }}</span>
                                    @endif
                                </td>

                                <td data-label="{{ __('Log New Milestone') }}" class="min-w-[310px]">
                                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-[#7C8494] mb-1">{{ __('Log New Milestone') }}</span>
                                    <form
                                        method="POST"
                                        action="{{ route('operator.tracking.event', $booking->id, false) }}"
                                        class="flex flex-col sm:flex-row items-stretch sm:items-center gap-1.5"
                                    >
                                        @csrf
                                        <input
                                            type="text"
                                            name="event_name"
                                            class="fc-input min-h-[40px] sm:min-h-[34px] text-xs sm:min-w-[140px] sm:flex-1"
                                            placeholder="{{ __('e.g. Cleared Customs') }}"
                                            aria-label="{{ __('Milestone description for :tracking', ['tracking' => $booking->tracking_number]) }}"
                                            required
                                        >
                                        <button
                                            type="submit"
                                            class="min-h-[40px] sm:min-h-[34px] inline-flex items-center justify-center gap-1 rounded-full bg-[#1A73FF] hover:bg-[#1461DB] px-3.5 py-1.5 text-xs font-semibold text-white transition cursor-pointer whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                                        >
                                            <x-icon name="plus" :size="13" />
                                            <span>{{ __('Log') }}</span>
                                        </button>
                                    </form>
                                </td>

                                <td data-label="{{ __('Actions') }}" class="text-right whitespace-nowrap">
                                    <div class="inline-flex flex-wrap items-center justify-start sm:justify-end gap-1.5">
                                        <a
                                            href="{{ route('operator.bookings.show', $booking->id, false) }}"
                                            class="min-h-[40px] sm:min-h-[34px] inline-flex items-center justify-center gap-1 rounded-full bg-[#13161B] border border-white/[0.12] hover:border-[#1A73FF]/60 hover:bg-[#1A1E26] px-3 py-1.5 text-xs font-semibold text-[#F3F4F6] transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                                        >
                                            <x-icon name="clipboard" :size="13" class="text-[#A1A7B3]" />
                                            <span>{{ __('Inspect') }}</span>
                                        </a>
                                        <a
                                            href="{{ route('operator.epod.form', $booking->id, false) }}"
                                            class="min-h-[40px] sm:min-h-[34px] inline-flex items-center justify-center gap-1 rounded-full bg-[#22C55E] hover:bg-[#34D399] px-3 py-1.5 text-xs font-bold text-[#041E0F] transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#22C55E]"
                                        >
                                            <x-icon name="check" :size="13" />
                                            <span>{{ __('ePOD') }}</span>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($bookings->hasPages())
                <footer class="shrink-0 px-4 py-2.5 lg:pr-[225px] border-t border-white/[0.07] bg-[#0B0D10]">
                    {{ $bookings->links() }}
                </footer>
            @endif
        @endif
    </section>
</div>
@endsection

@push('scripts')
<script>
  (function () {
    const select = document.getElementById('bookingSelect');
    const form = document.getElementById('quickMilestoneLogForm');
    const statusInput = document.getElementById('quickEventStatus');
    if (!select || !form) return;

    const syncSelectedBooking = () => {
      const opt = select.options[select.selectedIndex];
      if (!opt) return;
      if (opt.dataset.action) form.action = opt.dataset.action;
      if (statusInput) statusInput.value = opt.dataset.status || '';
    };

    select.addEventListener('change', syncSelectedBooking);
    syncSelectedBooking();
  })();
</script>
@endpush
