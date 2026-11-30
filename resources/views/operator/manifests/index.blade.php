@extends('layouts.dashboard')

@section('title', __('Voyage & Haulage Manifests'))
@section('operator-viewport-lock', '1')

@section('content')
@php
    $tz = app(\App\Modules\Shared\Services\UserTimezoneService::class);
    $opUser = auth('operator')->user();
    $activeStatus = strtoupper(trim((string) request('status', '')));
    $isAllActive = $activeStatus === '' || $activeStatus === 'ALL';
    $searchTerm = trim((string) request('search', ''));
    $hasActiveFilter = !$isAllActive || $searchTerm !== '';
    $totalAllCount = (int) ($stats['all'] ?? $manifests->total());

    $buildFilterUrl = function (?string $status = null, ?string $search = null): string {
        $params = [];
        if ($status !== null && $status !== '' && $status !== 'ALL') {
            $params['status'] = $status;
        }
        if ($search !== null && $search !== '') {
            $params['search'] = $search;
        }

        return route('operator.manifests.index', $params);
    };

    $statusFilters = [
        ['key' => 'ALL', 'label' => __('All'), 'count' => $totalAllCount, 'active' => $isAllActive],
        ['key' => 'PREPARING', 'label' => __('Open / Loading'), 'count' => (int) ($stats['preparing'] ?? 0), 'active' => $activeStatus === 'PREPARING'],
        ['key' => 'LOCKED_SEALED', 'label' => __('Sealed & Cleared'), 'count' => (int) ($stats['sealed'] ?? 0), 'active' => $activeStatus === 'LOCKED_SEALED'],
        ['key' => 'SAILING', 'label' => __('Sailing / In Transit'), 'count' => (int) ($stats['sailing'] ?? 0), 'active' => $activeStatus === 'SAILING'],
        ['key' => 'ARRIVED', 'label' => __('Arrived'), 'count' => (int) ($stats['arrived'] ?? 0), 'active' => $activeStatus === 'ARRIVED'],
    ];
@endphp

<div class="w-full min-w-0 flex flex-col lg:flex-1 lg:min-h-0">
    <h1 class="sr-only">{{ __('Voyage & Haulage Manifests') }}</h1>

    <section class="rounded-2xl bg-[#0B0D10] border border-white/[0.08] overflow-hidden min-w-0 flex flex-col lg:flex-1 lg:min-h-0" aria-label="{{ __('Registered Manifest Documents') }}">
        {{-- Toolbar: Status Filter Pills (Left) + Search + New Manifest CTA (Right) --}}
        <header class="shrink-0 px-3.5 sm:px-4 py-2.5 border-b border-white/[0.07] bg-[#0D1015] flex flex-col xl:flex-row xl:items-center xl:justify-between gap-2.5 min-w-0">
            <nav aria-label="{{ __('Filter manifests by status') }}" class="flex flex-wrap items-center gap-1.5 min-w-0">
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
                        href="{{ route('operator.manifests.index') }}"
                        class="min-h-[40px] sm:min-h-[34px] inline-flex items-center gap-1 rounded-full bg-[#13161B] border border-white/[0.12] hover:border-[#1A73FF]/60 px-2.5 py-1 text-xs font-semibold text-[#A1A7B3] hover:text-[#F3F4F6] transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                    >
                        <x-icon name="close" :size="12" />
                        <span>{{ __('Clear filter') }}</span>
                    </a>
                @endif
            </nav>

            <div class="flex flex-wrap items-center gap-2 min-w-0 shrink-0">
                <form method="GET" action="{{ route('operator.manifests.index') }}" class="flex items-center gap-2 flex-1 sm:flex-initial sm:min-w-[260px] min-w-0">
                    @if (!$isAllActive)
                        <input type="hidden" name="status" value="{{ $activeStatus }}">
                    @endif
                    <label for="operatorManifestSearch" class="sr-only">{{ __('Search manifests') }}</label>
                    <input
                        id="operatorManifestSearch"
                        type="search"
                        name="search"
                        value="{{ $searchTerm }}"
                        class="fc-input w-full min-h-[40px] sm:min-h-[34px] rounded-full bg-[#13161B] border border-white/[0.10] pl-3.5 pr-3 font-mono text-xs text-[#F3F4F6] placeholder-[#7C8494] focus:border-[#1A73FF]"
                        placeholder="{{ __('Search manifest, voyage, port...') }}"
                    >
                    <button
                        type="submit"
                        aria-label="{{ __('Search manifests') }}"
                        class="min-h-[40px] sm:min-h-[34px] inline-flex items-center justify-center gap-1.5 rounded-full bg-[#13161B] border border-white/[0.12] hover:border-[#1A73FF]/60 px-3 py-1 text-xs font-semibold text-[#F3F4F6] transition cursor-pointer shrink-0 whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                    >
                        <x-icon name="search" :size="14" />
                        <span>{{ __('Search') }}</span>
                    </button>
                </form>

                <a
                    href="{{ route('operator.manifests.create') }}"
                    class="min-h-[40px] sm:min-h-[34px] shrink-0 inline-flex items-center justify-center gap-1.5 rounded-full bg-[#1A73FF] hover:bg-[#1461DB] px-4 py-1.5 text-xs font-semibold text-white shadow-[0_4px_14px_-4px_rgba(26,115,255,0.55)] transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                >
                    <x-icon name="plus" :size="15" />
                    <span>{{ __('New Voyage Manifest') }}</span>
                </a>
            </div>
        </header>

        @if ($manifests->isEmpty())
            <div class="flex-1 min-h-0 flex items-center justify-center p-6">
                <x-ui.empty-state
                    icon="clipboard"
                    :title="__('No manifests found')"
                    :description="__('Create a new manifest to start allocating consignments.')"
                >
                    <x-slot:actions>
                        <div class="flex flex-wrap items-center justify-center gap-2">
                            @if ($hasActiveFilter)
                                <a
                                    href="{{ route('operator.manifests.index') }}"
                                    class="min-h-[44px] inline-flex items-center justify-center gap-1.5 rounded-full bg-[#13161B] border border-white/[0.12] hover:border-white/[0.24] px-4 py-2 text-xs font-semibold text-[#F3F4F6] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                                >
                                    <span>{{ __('Clear filter') }}</span>
                                </a>
                            @endif
                            <a
                                href="{{ route('operator.manifests.create') }}"
                                class="min-h-[44px] inline-flex items-center justify-center gap-1.5 rounded-full bg-[#1A73FF] hover:bg-[#1461DB] px-4 py-2 text-xs font-semibold text-white transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                            >
                                <x-icon name="plus" :size="15" />
                                <span>{{ __('New Voyage Manifest') }}</span>
                            </a>
                        </div>
                    </x-slot:actions>
                </x-ui.empty-state>
            </div>
        @else
            <div class="lg:flex-1 lg:min-h-0 overflow-x-auto lg:overflow-y-auto op-thin-scroll">
                <table class="fc-table cockpit-table-card w-full text-left text-sm text-ink-secondary">
                    <thead class="lg:sticky lg:top-0 lg:z-10">
                        <tr>
                            <th>{{ __('Manifest Number') }}</th>
                            <th>{{ __('Corridor') }}</th>
                            <th>{{ __('Carrier / Voyage') }}</th>
                            <th>{{ __('ETD') }}</th>
                            <th>{{ __('ETA') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th class="text-right">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($manifests as $manifest)
                            @php
                                $statusTone = match ($manifest->status) {
                                    'PREPARING', 'OPEN', 'SCHEDULED' => 'amber',
                                    'LOCKED_SEALED' => 'indigo',
                                    'SAILING' => 'cyan',
                                    'ARRIVED', 'UNLOADED' => 'emerald',
                                    default => 'slate',
                                };
                                $etdFormatted = $manifest->departure_eta ? $tz->format($manifest->departure_eta, $opUser, 'd M Y, H:i') : '-';
                                $etaFormatted = $manifest->arrival_eta ? $tz->format($manifest->arrival_eta, $opUser, 'd M Y, H:i') : '-';
                            @endphp
                            <tr>
                                <td data-label="{{ __('Manifest Number') }}" class="min-w-0">
                                    <a
                                        href="{{ route('operator.manifests.show', $manifest->id) }}"
                                        class="inline-flex min-h-[44px] sm:min-h-0 items-center font-mono text-sm font-bold text-[#60A5FA] hover:text-[#93C5FD] hover:underline tabular-nums whitespace-nowrap"
                                    >
                                        {{ $manifest->manifest_number }}
                                    </a>
                                    <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-[11px] text-[#7C8494]">
                                        @if ($manifest->transport_mode)
                                            <x-ui.badge tone="slate" size="xs" class="font-mono">{{ __($manifest->transport_mode) }}</x-ui.badge>
                                        @endif
                                        <span>{{ __(':count items', ['count' => $manifest->items_count]) }}</span>
                                    </div>
                                </td>
                                <td data-label="{{ __('Corridor') }}" class="min-w-0">
                                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-[#7C8494] mb-0.5">{{ __('Corridor') }}</span>
                                    <div class="flex flex-wrap items-center gap-1.5 font-mono text-xs">
                                        <x-ui.badge tone="slate" size="xs">{{ $manifest->origin_port_id }}</x-ui.badge>
                                        <span class="text-[#7C8494]" aria-hidden="true">&rarr;</span>
                                        <x-ui.badge tone="cyan" size="xs">{{ $manifest->destination_port_id }}</x-ui.badge>
                                    </div>
                                    <div class="mt-0.5 text-xs text-[#A1A7B3]">
                                        {{ __(':origin to :destination', ['origin' => $manifest->originPort?->city ?? $manifest->origin_port_id, 'destination' => $manifest->destinationPort?->city ?? $manifest->destination_port_id]) }}
                                    </div>
                                </td>
                                <td data-label="{{ __('Carrier / Voyage') }}" class="min-w-0">
                                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-[#7C8494] mb-0.5">{{ __('Carrier / Voyage') }}</span>
                                    <div class="font-semibold text-[#F3F4F6]">{{ $manifest->vessel_or_vehicle_name }}</div>
                                    <div class="mt-1">
                                        <x-ui.badge tone="slate" size="xs" class="font-mono tabular-nums">{{ $manifest->voyage_number }}</x-ui.badge>
                                    </div>
                                </td>
                                <td data-label="{{ __('ETD') }}" class="font-mono text-xs text-[#A1A7B3] tabular-nums whitespace-nowrap">
                                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-[#7C8494] mb-0.5">{{ __('ETD') }}</span>
                                    {{ $etdFormatted }}
                                </td>
                                <td data-label="{{ __('ETA') }}" class="font-mono text-xs text-[#A1A7B3] tabular-nums whitespace-nowrap">
                                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-[#7C8494] mb-0.5">{{ __('ETA') }}</span>
                                    {{ $etaFormatted }}
                                </td>
                                <td data-label="{{ __('Status') }}">
                                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-[#7C8494] mb-0.5">{{ __('Status') }}</span>
                                    <x-ui.badge :tone="$statusTone" size="sm" dot>
                                        {{ __(str_replace('_', ' ', (string) $manifest->status)) }}
                                    </x-ui.badge>
                                </td>
                                <td data-label="{{ __('Actions') }}" class="text-right">
                                    <div class="inline-flex items-center justify-start sm:justify-end">
                                        <a
                                            href="{{ route('operator.manifests.show', $manifest->id) }}"
                                            class="min-h-[44px] sm:min-h-[34px] inline-flex items-center justify-center gap-1.5 rounded-full bg-[#1A73FF] hover:bg-[#1461DB] px-3.5 py-1.5 text-xs font-semibold text-white transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                                        >
                                            <x-icon name="clipboard" :size="14" />
                                            <span>{{ __('Open Terminal') }}</span>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($manifests->hasPages())
                <footer class="shrink-0 px-4 py-2.5 lg:pr-[225px] border-t border-white/[0.07] bg-[#0B0D10]">
                    {{ $manifests->links() }}
                </footer>
            @endif
        @endif
    </section>
</div>
@endsection
