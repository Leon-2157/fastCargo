@extends('layouts.dashboard')

@section('title', __('Consignment Approvals & Operations'))
@section('operator-viewport-lock', '1')

@section('content')
@php
    $tz = app(\App\Modules\Shared\Services\UserTimezoneService::class);
    $opUser = auth('operator')->user();
    $activeStatus = strtoupper(trim((string) request('status', '')));
    $isAllActive = $activeStatus === '' || $activeStatus === 'ALL';
    $searchTerm = trim((string) request('search', ''));
    $hasActiveFilter = !$isAllActive || $searchTerm !== '';
    $totalAllCount = (int) ($stats['all'] ?? $bookings->total());

    $buildFilterUrl = function (?string $status = null, ?string $search = null): string {
        $params = [];
        if ($status !== null && $status !== '' && $status !== 'ALL') {
            $params['status'] = $status;
        }
        if ($search !== null && $search !== '') {
            $params['search'] = $search;
        }

        return route('operator.bookings.index', $params);
    };

    $statusFilters = [
        ['key' => 'ALL', 'label' => __('All'), 'count' => $totalAllCount, 'active' => $isAllActive],
        ['key' => 'DRAFT', 'label' => __('Review (Draft)'), 'count' => (int) ($stats['draft'] ?? 0), 'active' => $activeStatus === 'DRAFT'],
        ['key' => 'BOOKED', 'label' => __('Approved'), 'count' => (int) ($stats['booked'] ?? 0), 'active' => $activeStatus === 'BOOKED'],
        ['key' => 'READY_FOR_PICKUP', 'label' => __('pickup.ready'), 'count' => (int) ($stats['ready_for_pickup'] ?? 0), 'active' => $activeStatus === 'READY_FOR_PICKUP'],
        ['key' => 'PICKED_UP', 'label' => __('pickup.picked_up'), 'count' => (int) ($stats['picked_up'] ?? 0), 'active' => $activeStatus === 'PICKED_UP'],
        ['key' => 'GATE_IN', 'label' => __('Gate-In'), 'count' => (int) ($stats['gate_in'] ?? 0), 'active' => $activeStatus === 'GATE_IN'],
        ['key' => 'SAILING', 'label' => __('Sailing'), 'count' => (int) ($stats['sailing'] ?? 0), 'active' => $activeStatus === 'SAILING'],
        ['key' => 'IN_TRANSIT', 'label' => __('In Transit'), 'count' => (int) ($stats['in_transit'] ?? 0), 'active' => $activeStatus === 'IN_TRANSIT'],
        ['key' => 'ON_HOLD', 'label' => __('On Hold'), 'count' => (int) ($stats['on_hold'] ?? 0), 'active' => $activeStatus === 'ON_HOLD'],
        ['key' => 'DELIVERED', 'label' => __('Delivered'), 'count' => (int) ($stats['delivered'] ?? 0), 'active' => $activeStatus === 'DELIVERED'],
    ];
@endphp

<div class="w-full min-w-0 flex flex-col lg:flex-1 lg:min-h-0">
    <h1 class="sr-only">{{ __('All Terminal Consignments') }}</h1>
    <div class="mb-2">
        <x-ui.button :href="route('operator.bookings.customs.index')" variant="secondary" size="sm">{{ __('Pre-payment document review') }}</x-ui.button>
    </div>

    <section class="rounded-2xl bg-[#0B0D10] border border-white/[0.08] overflow-hidden min-w-0 flex flex-col lg:flex-1 lg:min-h-0" aria-label="{{ __('All Terminal Consignments') }}">
        {{-- Single-Row Toolbar: Status Filter Pills (Left) + Waybill Search (Right) --}}
        <header class="shrink-0 px-3.5 sm:px-4 py-2.5 border-b border-white/[0.07] bg-[#0D1015] flex flex-col xl:flex-row xl:items-center xl:justify-between gap-2.5 min-w-0">
            <nav aria-label="{{ __('Filter consignments by status') }}" class="flex flex-wrap items-center gap-1.5 min-w-0">
                @foreach ($statusFilters as $filter)
                    <a
                        href="{{ $buildFilterUrl($filter['key'], $searchTerm) }}"
                        @if ($filter['active']) aria-current="page" @endif
                        class="min-h-[40px] sm:min-h-[34px] inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF] {{ $filter['active'] ? 'bg-[#1A73FF] border border-[#1A73FF] text-white shadow-[0_4px_14px_-4px_rgba(26,115,255,0.55)]' : 'bg-[#13161B] border border-white/[0.10] text-[#C6CCD6] hover:text-[#F3F4F6] hover:border-white/[0.22]' }}"
                    >
                        <span>{{ $filter['label'] }}</span>
                        <span class="inline-flex items-center justify-center rounded-full px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none {{ $filter['active'] ? 'bg-white/20 text-white' : 'bg-white/[0.07] text-[#A1A7B3]' }}">
                            {{ $filter['count'] }}
                        </span>
                    </a>
                @endforeach

                @if ($hasActiveFilter)
                    <a
                        href="{{ route('operator.bookings.index') }}"
                        class="min-h-[40px] sm:min-h-[34px] inline-flex items-center gap-1 rounded-full bg-[#13161B] border border-white/[0.12] hover:border-[#1A73FF]/60 px-2.5 py-1 text-xs font-semibold text-[#A1A7B3] hover:text-[#F3F4F6] transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                    >
                        <x-icon name="close" :size="12" />
                        <span>{{ __('Clear filter') }}</span>
                    </a>
                @endif
            </nav>

            <form method="GET" action="{{ route('operator.bookings.index') }}" class="flex items-center gap-2 w-full xl:w-auto xl:min-w-[300px] min-w-0 shrink-0">
                @if (!$isAllActive)
                    <input type="hidden" name="status" value="{{ $activeStatus }}">
                @endif
                <label for="operatorBookingSearch" class="sr-only">{{ __('Search tracking number') }}</label>
                <div class="relative flex-1 min-w-0">
                    <input
                        id="operatorBookingSearch"
                        type="search"
                        name="search"
                        value="{{ $searchTerm }}"
                        class="fc-input w-full min-h-[40px] sm:min-h-[36px] rounded-full bg-[#13161B] border border-white/[0.10] pl-3.5 pr-3 font-mono text-xs text-[#F3F4F6] placeholder-[#7C8494] focus:border-[#1A73FF]"
                        placeholder="{{ __('Search tracking #...') }}"
                    >
                </div>
                <button
                    type="submit"
                    aria-label="{{ __('Search consignments') }}"
                    class="min-h-[40px] sm:min-h-[36px] inline-flex items-center justify-center gap-1.5 rounded-full bg-[#1A73FF] hover:bg-[#1461DB] px-3.5 py-1.5 text-xs font-semibold text-white transition cursor-pointer shrink-0 whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                >
                    <x-icon name="search" :size="14" />
                    <span>{{ __('Search') }}</span>
                </button>
                @if ($searchTerm !== '')
                    <a
                        href="{{ $buildFilterUrl($isAllActive ? null : $activeStatus, null) }}"
                        aria-label="{{ __('Clear search') }}"
                        title="{{ __('Clear search') }}"
                        class="min-h-[40px] min-w-[40px] sm:min-h-[36px] sm:min-w-[36px] inline-flex items-center justify-center rounded-full bg-[#13161B] border border-white/[0.12] hover:border-white/[0.24] text-[#A1A7B3] hover:text-[#F3F4F6] transition shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                    >
                        <x-icon name="close" :size="14" />
                    </a>
                @endif
            </form>
        </header>

        @if ($bookings->isEmpty())
            <div class="flex-1 min-h-0 flex items-center justify-center p-6">
                <x-ui.empty-state
                    icon="box"
                    :title="__('No cargo bookings found')"
                    :description="__('No cargo bookings found for the selected filter.')"
                >
                    @if ($hasActiveFilter)
                        <x-ui.button :href="route('operator.bookings.index')" variant="secondary" size="sm">
                            {{ __('Clear filter') }}
                        </x-ui.button>
                    @endif
                </x-ui.empty-state>
            </div>
        @else
            <div class="lg:flex-1 lg:min-h-0 overflow-x-auto lg:overflow-y-auto op-thin-scroll">
                <table class="fc-table cockpit-table-card w-full text-left text-sm text-ink-secondary">
                    <thead class="lg:sticky lg:top-0 lg:z-10">
                        <tr>
                            <th>{{ __('Tracking Resi') }}</th>
                            <th>{{ __('Shipper') }}</th>
                            <th>{{ __('Corridor') }}</th>
                            <th>{{ __('Cargo & Type') }}</th>
                            <th>{{ __('Customs') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th class="text-right">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($bookings as $booking)
                            @php
                                $opOrigHub = $booking->route?->originPort ?? $booking->originHub;
                                $opDestHub = $booking->route?->destinationPort ?? $booking->destinationHub;
                                $opOrigId = $booking->route?->origin_port_id ?? $booking->origin_hub_id ?? '-';
                                $opDestId = $booking->route?->destination_port_id ?? $booking->destination_hub_id ?? '-';
                                $statusTone = match ($booking->cargo_status) {
                                    'DRAFT' => 'amber',
                                    'BOOKED', 'PICKED_UP', 'SAILING', 'IN_TRANSIT' => 'cyan',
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
                                    'GREEN_CHANNEL' => __('GREEN'),
                                    'YELLOW_CHANNEL' => __('YELLOW'),
                                    'RED_CHANNEL' => __('RED (INSPECT)'),
                                    default => __('UNASSIGNED'),
                                };
                                $declaredValue = (float) ($booking->declared_goods_value ?? 0);
                                $latestInvoice = $booking->invoices?->sortByDesc('created_at')->first();
                                $invoiceStatus = $latestInvoice?->payment_status;
                                $invoiceTone = match ($invoiceStatus) {
                                    'PAID_SETTLED' => 'emerald',
                                    'PARTIALLY_REFUNDED' => 'amber',
                                    'REFUNDED', 'CANCELLED' => 'crimson',
                                    default => 'slate',
                                };
                            @endphp
                            <tr>
                                <td data-label="{{ __('Tracking Resi') }}" class="min-w-0">
                                    <a
                                        href="{{ route('operator.bookings.show', $booking->id) }}"
                                        class="inline-flex min-h-[44px] sm:min-h-0 items-center font-mono text-sm font-bold text-[#60A5FA] hover:text-[#93C5FD] hover:underline tabular-nums whitespace-nowrap"
                                    >
                                        {{ $booking->tracking_number }}
                                    </a>
                                    <div class="font-mono text-xs text-[#7C8494] tabular-nums whitespace-nowrap">
                                        {{ $booking->created_at ? $tz->format($booking->created_at, $opUser, 'd M Y, H:i') : '-' }}
                                    </div>
                                    @if ($booking->manifestItems && $booking->manifestItems->isNotEmpty())
                                        <div class="mt-1 flex flex-wrap gap-1">
                                            @foreach ($booking->manifestItems->pluck('manifest')->filter()->unique('id') as $mf)
                                                <a href="{{ route('operator.manifests.show', $mf->id) }}" class="inline-flex items-center rounded-full bg-[#13161B] border border-[#1A73FF]/35 px-2 py-0.5 font-mono text-[10px] font-semibold text-[#60A5FA] hover:border-[#1A73FF]">
                                                    {{ $mf->manifest_number }}
                                                </a>
                                            @endforeach
                                        </div>
                                    @endif
                                </td>

                                <td data-label="{{ __('Shipper') }}" class="min-w-0">
                                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-[#7C8494] mb-0.5">{{ __('Shipper') }}</span>
                                    <div class="font-semibold text-[#F3F4F6] truncate max-w-[165px]">
                                        {{ $booking->shipper?->name ?? __('Shipper') }}
                                    </div>
                                    <div class="text-xs text-[#A1A7B3] truncate max-w-[165px]">
                                        {{ $booking->shipper?->email ?? '-' }}
                                    </div>
                                </td>

                                <td data-label="{{ __('Corridor') }}" class="min-w-0">
                                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-[#7C8494] mb-0.5">{{ __('Corridor') }}</span>
                                    <div class="flex flex-wrap items-center gap-1.5 font-mono text-xs whitespace-nowrap">
                                        <x-ui.badge tone="slate" size="xs">{{ $opOrigId }}</x-ui.badge>
                                        <span class="text-[#7C8494]" aria-hidden="true">&rarr;</span>
                                        <x-ui.badge tone="cyan" size="xs">{{ $opDestId }}</x-ui.badge>
                                    </div>
                                    <div class="mt-0.5 text-xs text-[#A1A7B3]">
                                        {{ __(':origin to :destination', ['origin' => $opOrigHub?->city ?? __('Origin'), 'destination' => $opDestHub?->city ?? __('Destination')]) }}
                                    </div>
                                </td>

                                <td data-label="{{ __('Cargo & Type') }}" class="font-mono tabular-nums min-w-0">
                                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-[#7C8494] mb-0.5">{{ __('Cargo & Type') }}</span>
                                    <div class="font-semibold text-[#F3F4F6] whitespace-nowrap">{{ number_format((float) $booking->total_weight_kg, 1) }} kg &middot; {{ number_format((float) $booking->total_volume_cbm, 3) }} cbm</div>
                                    <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                        <x-ui.badge tone="slate" size="xs">
                                            {{ __(str_replace('_', ' ', (string) $booking->booking_type)) }} ({{ __($booking->service_tier ?? 'STANDARD') }})
                                        </x-ui.badge>
                                    </div>
                                    @if ($declaredValue > 0)
                                        <div class="mt-0.5 text-[11px] text-[#7C8494]">IDR {{ number_format($declaredValue, 0) }}</div>
                                    @endif
                                </td>

                                <td data-label="{{ __('Customs') }}">
                                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-[#7C8494] mb-0.5">{{ __('Customs') }}</span>
                                    <x-ui.badge :tone="$customsTone" size="xs">{{ $customsLabel }}</x-ui.badge>
                                </td>

                                <td data-label="{{ __('Status') }}">
                                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-[#7C8494] mb-0.5">{{ __('Status') }}</span>
                                    <div class="flex flex-col items-start gap-1">
                                        <x-ui.badge :tone="$statusTone" size="sm" dot>
                                            {{ __(str_replace('_', ' ', (string) $booking->cargo_status)) }}
                                        </x-ui.badge>
                                        @if ($invoiceStatus)
                                            <x-ui.badge :tone="$invoiceTone" size="xs" class="font-mono">
                                                {{ __(str_replace('_', ' ', (string) $invoiceStatus)) }}
                                            </x-ui.badge>
                                        @endif
                                    </div>
                                </td>

                                <td data-label="{{ __('Actions') }}" class="text-right">
                                    <div class="inline-flex flex-wrap items-center justify-start sm:justify-end gap-2">
                                        <a
                                            href="{{ route('operator.bookings.show', $booking->id) }}"
                                            class="min-h-[44px] sm:min-h-[34px] inline-flex items-center justify-center gap-1.5 rounded-full bg-[#1A73FF] hover:bg-[#1461DB] px-3.5 py-1.5 text-xs font-semibold text-white transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                                        >
                                            <x-icon name="clipboard" :size="14" />
                                            <span>{{ __('Inspect') }}</span>
                                        </a>
                                        <a
                                            href="{{ route('operator.bookings.label', $booking->id) }}"
                                            class="min-h-[44px] sm:min-h-[34px] inline-flex items-center justify-center gap-1.5 rounded-full bg-[#13161B] border border-white/[0.12] hover:border-[#1A73FF]/60 hover:bg-[#1A1E26] px-3 py-1.5 text-xs font-semibold text-[#F3F4F6] transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                                        >
                                            <x-icon name="file" :size="14" class="text-[#A1A7B3]" />
                                            <span>{{ __('A6 QR Label') }}</span>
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
