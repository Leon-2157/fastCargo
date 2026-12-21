@extends('layouts.dashboard')

@section('title', __('Country Hub Network Management'))
@section('operator-viewport-lock', '1')

@section('content')
  @php
    $countryName = app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode);
    $activeHubCount = $hubs->where('approval_status', 'APPROVED')->where('is_active', true)->count();
    $pendingHubCount = $hubs->where('approval_status', 'PENDING')->count();
    $openProposeTab = $errors->any() || old('id') !== null;
    $hubFilterMeta = $hubs->mapWithKeys(fn ($hub): array => [
        strtoupper((string) $hub->id) => [
            'approval' => strtoupper((string) $hub->approval_status),
            'active' => (bool) $hub->is_active,
            'tier' => strtoupper((string) $hub->hub_tier),
            'text' => strtolower(trim($hub->id.' '.$hub->name.' '.$hub->city.' '.$hub->hub_tier)),
        ],
    ]);
  @endphp

  <div class="w-full min-w-0 flex flex-col gap-3 lg:flex-1 lg:min-h-0">
    <h1 class="sr-only">{{ __(':country Hub Network', ['country' => $countryName]) }}</h1>

    {{-- 2-Column Full-Height Split: Left Tabbed Directory / Propose Hub | Right 4-KPI Strip + Glassmorphism Hubs Map --}}
    <div class="grid grid-cols-1 lg:grid-cols-[minmax(360px,38%)_minmax(0,1fr)] gap-3 lg:flex-1 lg:min-h-0 min-w-0">
      {{-- Left Rail: Tabbed Hub Directory & Propose New Hub --}}
      <section
        class="order-2 lg:order-1 min-h-[420px] lg:min-h-0 lg:h-full rounded-2xl bg-[#0B0D10] border border-white/[0.08] flex flex-col overflow-hidden min-w-0"
        aria-label="{{ __(':country Hub Directory (:count)', ['country' => $countryName, 'count' => $hubs->count()]) }}"
      >
        <header class="shrink-0 px-3 py-2.5 border-b border-white/[0.07] bg-[#0D1015] flex items-center justify-between gap-2 overflow-x-auto op-thin-scroll" role="tablist">
          <div class="flex items-center gap-1.5 min-w-0">
            <button
              type="button"
              role="tab"
              data-hubs-tab="directory"
              aria-selected="{{ $openProposeTab ? 'false' : 'true' }}"
              class="min-h-[34px] inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF] {{ $openProposeTab ? 'bg-[#13161B] border-white/[0.10] text-[#C6CCD6] hover:text-white hover:border-white/[0.22]' : 'bg-[#1A73FF] border-[#1A73FF] text-white shadow-[0_4px_14px_-4px_rgba(26,115,255,0.55)]' }}"
            >
              <span>{{ __('Hub Directory') }}</span>
              <span class="inline-flex items-center justify-center rounded-full px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none {{ $openProposeTab ? 'bg-white/[0.07] text-[#A1A7B3]' : 'bg-white/20 text-white' }}">
                {{ $hubs->count() }}
              </span>
            </button>

            <button
              type="button"
              role="tab"
              data-hubs-tab="propose"
              aria-selected="{{ $openProposeTab ? 'true' : 'false' }}"
              class="min-h-[34px] inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF] {{ $openProposeTab ? 'bg-[#1A73FF] border-[#1A73FF] text-white shadow-[0_4px_14px_-4px_rgba(26,115,255,0.55)]' : 'bg-[#13161B] border-white/[0.10] text-[#C6CCD6] hover:text-white hover:border-white/[0.22]' }}"
            >
              <x-icon name="plus" :size="13" />
              <span>{{ __('Propose New Hub') }}</span>
            </button>
          </div>

          <span class="shrink-0 inline-flex items-center rounded-full bg-[#13161B] border border-white/[0.10] px-2.5 py-0.5 font-mono text-[11px] font-semibold text-[#A1A7B3]">
            {{ $countryCode }}
          </span>
        </header>

        {{-- Tab 1: Scrollable Hub Directory --}}
        <div data-hubs-panel="directory" class="{{ $openProposeTab ? 'hidden' : '' }} flex-1 min-h-0 flex flex-col">
          <div class="shrink-0 px-3 py-2 border-b border-white/[0.07] bg-[#0B0D10] space-y-2">
            <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="{{ __('Filter hub directory') }}">
              @foreach ([
                  'ALL' => __('All'),
                  'ACTIVE' => __('Active'),
                  'GATEWAY' => __('Gateways'),
                  'PENDING' => __('Pending'),
              ] as $fKey => $fLabel)
                <button
                  type="button"
                  data-hubs-filter-pill="{{ $fKey }}"
                  aria-pressed="{{ $fKey === 'ALL' ? 'true' : 'false' }}"
                  class="min-h-[28px] rounded-full border px-2.5 py-0.5 text-[11px] font-semibold cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF] {{ $fKey === 'ALL' ? 'border-[#1A73FF] bg-[#1A73FF] text-white' : 'border-white/[0.10] bg-[#13161B] text-[#C6CCD6] hover:text-white hover:border-white/[0.22]' }}"
                >
                  {{ $fLabel }}
                </button>
              @endforeach
            </div>
            <input
              id="hubsDirSearch"
              type="search"
              aria-label="{{ __('Search hubs by code, name, or city') }}"
              placeholder="{{ __('Search hub code, name, or city...') }}"
              class="fc-input min-h-[36px] w-full rounded-xl border border-white/[0.10] bg-[#13161B] px-3 text-xs text-[#F3F4F6] placeholder-[#7C8494] focus:border-[#1A73FF]"
            >
          </div>
          @include('operator.maps.partials.hub-directory-table')
          <div id="hubsDirFilterEmpty" class="hidden p-4">
            <x-ui.empty-state
              icon="globe"
              :title="__('No hubs match this filter')"
              :description="__('Try selecting another status filter or clearing your search query.')"
            />
          </div>
        </div>

        {{-- Tab 2: Scrollable Propose New Hub Form & Coordinate Picker --}}
        <div data-hubs-panel="propose" class="{{ $openProposeTab ? '' : 'hidden' }} flex-1 min-h-0 overflow-y-auto op-thin-scroll">
          @if ($errors->any())
            <div id="hubProposalErrors" class="px-3.5 pt-3.5" tabindex="-1">
              <x-ui.alert type="danger" :title="__('Please fix the highlighted fields:')">
                <ul class="list-disc pl-4 space-y-0.5 text-xs">
                  @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                  @endforeach
                </ul>
              </x-ui.alert>
            </div>
          @endif
          @include('operator.maps.partials.propose-hub-card')
        </div>
      </section>

      {{-- Right Column: 4 Compact KPIs Directly Above Full-Height Glassmorphism Hubs Map --}}
      <div class="order-1 lg:order-2 flex flex-col gap-3 min-w-0 lg:h-full lg:min-h-0">
        <section class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 shrink-0 items-stretch min-w-0" aria-label="{{ __('Hub network counters') }}">
          <button
            type="button"
            data-hubs-jump="directory"
            data-hubs-filter="ALL"
            class="text-left rounded-2xl bg-[#0B0D10] border border-[#1A73FF]/40 hover:border-[#1A73FF]/75 hover:bg-[#11151C] px-3 py-2 2xl:px-3.5 2xl:py-2.5 flex flex-col justify-between gap-1.5 min-w-0 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
          >
            <div class="flex items-start justify-between gap-1.5 min-w-0 w-full">
              <span class="text-xs 2xl:text-[13px] font-semibold text-[#D5DBE4] leading-tight break-words">{{ __('Registered Hubs') }}</span>
              <span class="inline-flex h-7 w-7 2xl:h-8 2xl:w-8 shrink-0 items-center justify-center rounded-xl border border-[#1A73FF]/35 bg-[#1A73FF]/14 text-[#60A5FA]">
                <x-icon name="globe" :size="15" />
              </span>
            </div>
            <span class="font-mono tabular-nums text-2xl 2xl:text-[32px] font-bold tracking-tight text-[#F3F4F6] leading-none">{{ $hubs->count() }}</span>
          </button>

          <button
            type="button"
            data-hubs-jump="directory"
            data-hubs-filter="ACTIVE"
            class="text-left rounded-2xl bg-[#0B0D10] border border-[#22C55E]/35 hover:border-[#22C55E]/70 hover:bg-[#11151C] px-3 py-2 2xl:px-3.5 2xl:py-2.5 flex flex-col justify-between gap-1.5 min-w-0 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
          >
            <div class="flex items-start justify-between gap-1.5 min-w-0 w-full">
              <span class="text-xs 2xl:text-[13px] font-semibold text-[#D5DBE4] leading-tight break-words">{{ __('Active Hubs') }}</span>
              <span class="inline-flex h-7 w-7 2xl:h-8 2xl:w-8 shrink-0 items-center justify-center rounded-xl border border-[#22C55E]/35 bg-[#22C55E]/14 text-[#4ADE80]">
                <x-icon name="check" :size="15" />
              </span>
            </div>
            <span class="font-mono tabular-nums text-2xl 2xl:text-[32px] font-bold tracking-tight text-[#F3F4F6] leading-none">{{ $activeHubCount }}</span>
          </button>

          <button
            type="button"
            data-hubs-jump="directory"
            data-hubs-filter="GATEWAY"
            class="text-left rounded-2xl bg-[#0B0D10] border border-[#1A73FF]/35 hover:border-[#1A73FF]/70 hover:bg-[#11151C] px-3 py-2 2xl:px-3.5 2xl:py-2.5 flex flex-col justify-between gap-1.5 min-w-0 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
          >
            <div class="flex items-start justify-between gap-1.5 min-w-0 w-full">
              <span class="text-xs 2xl:text-[13px] font-semibold text-[#D5DBE4] leading-tight break-words">{{ __('Active Gateways') }}</span>
              <span class="inline-flex h-7 w-7 2xl:h-8 2xl:w-8 shrink-0 items-center justify-center rounded-xl border border-[#1A73FF]/35 bg-[#1A73FF]/14 text-[#60A5FA]">
                <x-icon name="ship" :size="15" />
              </span>
            </div>
            <span class="font-mono tabular-nums text-2xl 2xl:text-[32px] font-bold tracking-tight text-[#F3F4F6] leading-none">{{ $gateways->count() }}</span>
          </button>

          <button
            type="button"
            data-hubs-jump="directory"
            data-hubs-filter="PENDING"
            class="text-left rounded-2xl bg-[#0B0D10] border {{ $pendingHubCount > 0 ? 'border-[#F59E0B]/40 hover:border-[#F59E0B]/75' : 'border-white/[0.10] hover:border-white/[0.22]' }} hover:bg-[#11151C] px-3 py-2 2xl:px-3.5 2xl:py-2.5 flex flex-col justify-between gap-1.5 min-w-0 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
          >
            <div class="flex items-start justify-between gap-1.5 min-w-0 w-full">
              <span class="text-xs 2xl:text-[13px] font-semibold text-[#D5DBE4] leading-tight break-words">{{ __('Pending Proposals') }}</span>
              <span class="inline-flex h-7 w-7 2xl:h-8 2xl:w-8 shrink-0 items-center justify-center rounded-xl border {{ $pendingHubCount > 0 ? 'border-[#F59E0B]/35 bg-[#F59E0B]/14 text-[#FBBF24]' : 'border-white/[0.10] bg-white/[0.04] text-[#A1A7B3]' }}">
                <x-icon name="plus" :size="15" />
              </span>
            </div>
            <span class="font-mono tabular-nums text-2xl 2xl:text-[32px] font-bold tracking-tight text-[#F3F4F6] leading-none">{{ $pendingHubCount }}</span>
          </button>
        </section>

        <div class="min-w-0 h-[420px] sm:h-[500px] lg:flex-1 lg:min-h-0">
          <x-cockpit-map
            map-id="countryHubsMap"
            :overlay-controls="true"
            :title="__(':country Hub Coverage & Service Radius', ['country' => $countryName])"
            :payload="$mapPayload"
            :refresh-url="route('operator.maps.hubs.data', [], false)"
            height-class="h-full"
            class="rounded-2xl bg-[#0B0D10] border border-white/[0.08] h-full"
          />
        </div>
      </div>
    </div>
  </div>
@endsection

@push('scripts')
<script>
  (() => {
    const activeTabClass = 'min-h-[34px] inline-flex items-center gap-1.5 rounded-full border border-[#1A73FF] bg-[#1A73FF] px-3 py-1 text-xs font-semibold text-white shadow-[0_4px_14px_-4px_rgba(26,115,255,0.55)] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]';
    const inactiveTabClass = 'min-h-[34px] inline-flex items-center gap-1.5 rounded-full border border-white/[0.10] bg-[#13161B] px-3 py-1 text-xs font-semibold text-[#C6CCD6] hover:text-white hover:border-white/[0.22] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]';

    const tabs = document.querySelectorAll('[data-hubs-tab]');
    const panels = document.querySelectorAll('[data-hubs-panel]');

    const activate = (key) => {
      tabs.forEach((tab) => {
        const on = tab.getAttribute('data-hubs-tab') === key;
        tab.setAttribute('aria-selected', String(on));
        tab.className = on ? activeTabClass : inactiveTabClass;
      });
      panels.forEach((panel) => {
        panel.classList.toggle('hidden', panel.getAttribute('data-hubs-panel') !== key);
      });
      if (key === 'propose') {
        requestAnimationFrame(() => window.dispatchEvent(new Event('resize')));
        setTimeout(() => window.dispatchEvent(new Event('resize')), 140);
      }
    };

    const activeFilterClass = 'min-h-[28px] rounded-full border border-[#1A73FF] bg-[#1A73FF] px-2.5 py-0.5 text-[11px] font-semibold text-white cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]';
    const inactiveFilterClass = 'min-h-[28px] rounded-full border border-white/[0.10] bg-[#13161B] px-2.5 py-0.5 text-[11px] font-semibold text-[#C6CCD6] hover:text-white hover:border-white/[0.22] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]';
    const hubMeta = @js($hubFilterMeta);
    const filterPills = document.querySelectorAll('[data-hubs-filter-pill]');
    const dirSearch = document.getElementById('hubsDirSearch');
    const dirEmpty = document.getElementById('hubsDirFilterEmpty');
    const dirPanel = document.getElementById('hub-directory-panel');
    let activeDirFilter = 'ALL';

    const applyDirectoryFilter = (filterKey = activeDirFilter) => {
      activeDirFilter = filterKey || 'ALL';
      filterPills.forEach((pill) => {
        const on = pill.getAttribute('data-hubs-filter-pill') === activeDirFilter;
        pill.setAttribute('aria-pressed', String(on));
        pill.className = on ? activeFilterClass : inactiveFilterClass;
      });
      if (!dirPanel) return;
      const q = (dirSearch?.value || '').trim().toLowerCase();
      const rows = Array.from(dirPanel.querySelectorAll('article'));
      let visible = 0;
      rows.forEach((row) => {
        const hubId = (row.dataset.hubId || row.querySelector('.font-mono')?.textContent || '').trim().toUpperCase();
        const meta = hubMeta[hubId] || null;
        const text = meta ? meta.text : row.textContent.toLowerCase();
        let matchesFilter = true;
        if (meta) {
          if (activeDirFilter === 'ACTIVE') matchesFilter = meta.approval === 'APPROVED' && meta.active;
          else if (activeDirFilter === 'GATEWAY') matchesFilter = meta.approval === 'APPROVED' && meta.active && meta.tier === 'GATEWAY';
          else if (activeDirFilter === 'PENDING') matchesFilter = meta.approval === 'PENDING';
        } else if (activeDirFilter === 'PENDING') {
          matchesFilter = row.textContent.toUpperCase().includes('PENDING');
        }
        const matchesQuery = !q || text.includes(q);
        const show = matchesFilter && matchesQuery;
        row.classList.toggle('hidden', !show);
        if (show) visible += 1;
      });
      if (dirEmpty) {
        dirEmpty.classList.toggle('hidden', visible > 0);
      }
      dirPanel.classList.toggle('hidden', visible === 0 && rows.length > 0);
    };

    filterPills.forEach((pill) => {
      pill.addEventListener('click', () => applyDirectoryFilter(pill.getAttribute('data-hubs-filter-pill')));
    });
    dirSearch?.addEventListener('input', () => applyDirectoryFilter(activeDirFilter));

    tabs.forEach((tab) => {
      tab.addEventListener('click', () => activate(tab.getAttribute('data-hubs-tab')));
    });

    const proposalErrors = document.getElementById('hubProposalErrors');
    if (proposalErrors) {
      activate('propose');
      requestAnimationFrame(() => proposalErrors.focus());
    }

    document.querySelectorAll('[data-hubs-jump]').forEach((btn) => {
      btn.addEventListener('click', () => {
        activate(btn.getAttribute('data-hubs-jump'));
        const filter = btn.getAttribute('data-hubs-filter');
        if (filter) applyDirectoryFilter(filter);
      });
    });
  })();
</script>
@endpush
