@extends('layouts.dashboard')

@section('title', __('Country Routes & Cargo Map'))
@section('operator-viewport-lock', '1')

@section('content')
  @php
    $routesCountryName = app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode);
    $cargoLayer = $mapPayload['layers']['cargo'] ?? [];
    $manifestLayer = $mapPayload['layers']['manifest'] ?? [];
    $cargoItems = collect($cargoLayer['items'] ?? []);
    $manifestItems = collect($manifestLayer['items'] ?? []);
    $cargoCount = $cargoItems->count();
    $manifestCount = $manifestItems->count();
    $liveMovingCount = $cargoItems->where('is_moving', true)->count();
    $unmappedTotal = (int) ($cargoLayer['unmapped_count'] ?? 0) + (int) ($manifestLayer['unmapped_count'] ?? 0);
  @endphp

  <div class="w-full min-w-0 flex flex-col gap-3 lg:flex-1 lg:min-h-0">
    <h1 class="sr-only">{{ __(':country Routes & Cargo Operations', ['country' => $routesCountryName]) }}</h1>

    {{-- 2-Column Full-Height Split: Left Scrollable Corridor Rail | Right 4-KPI Strip + Glassmorphism Map --}}
    <div class="grid grid-cols-1 lg:grid-cols-[minmax(330px,30%)_minmax(0,1fr)] gap-3 lg:flex-1 lg:min-h-0 min-w-0">
      {{-- Left Rail: Tabbed Country Cargo & Manifests List --}}
      <section
        class="order-2 lg:order-1 min-h-[380px] lg:min-h-0 lg:h-full rounded-2xl bg-[#0B0D10] border border-white/[0.08] flex flex-col overflow-hidden min-w-0"
        aria-label="{{ __('Active Route Corridors') }}"
      >
        <header class="shrink-0 px-3 py-2.5 border-b border-white/[0.07] bg-[#0D1015] flex items-center gap-1.5 overflow-x-auto op-thin-scroll" role="tablist" aria-label="{{ __('Corridor layer list') }}">
          <button
            type="button"
            role="tab"
            data-routes-tab="cargo"
            aria-selected="true"
            class="min-h-[34px] inline-flex items-center gap-1.5 rounded-full bg-[#1A73FF] border border-[#1A73FF] px-3 py-1 text-xs font-semibold text-white shadow-[0_4px_14px_-4px_rgba(26,115,255,0.55)] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
          >
            <span>{{ __('Country Cargo') }}</span>
            <span class="inline-flex items-center justify-center rounded-full bg-white/20 px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none text-white">
              {{ $cargoCount }}
            </span>
          </button>

          <button
            type="button"
            role="tab"
            data-routes-tab="manifest"
            aria-selected="false"
            class="min-h-[34px] inline-flex items-center gap-1.5 rounded-full bg-[#13161B] border border-white/[0.10] px-3 py-1 text-xs font-semibold text-[#C6CCD6] hover:text-white hover:border-white/[0.22] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
          >
            <span>{{ __('Manifest') }}</span>
            <span class="inline-flex items-center justify-center rounded-full bg-white/[0.07] px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none text-[#A1A7B3]">
              {{ $manifestCount }}
            </span>
          </button>
        </header>

        <div class="shrink-0 px-3 py-2 border-b border-white/[0.07] bg-[#0B0D10] flex items-center gap-2">
          <div class="relative flex-1 min-w-0">
            <input
              id="routesRailSearch"
              type="search"
              aria-label="{{ __('Search waybill, manifest, or hub') }}"
              placeholder="{{ __('Search waybill, manifest, or hub...') }}"
              class="fc-input min-h-[36px] w-full rounded-xl border border-white/[0.10] bg-[#13161B] px-3 text-xs text-[#F3F4F6] placeholder-[#7C8494] focus:border-[#1A73FF]"
            >
          </div>
          <select
            id="routesRailMode"
            aria-label="{{ __('Filter by transport mode') }}"
            class="fc-select min-h-[36px] w-24 shrink-0 rounded-xl border border-white/[0.10] bg-[#13161B] px-2 text-xs text-[#F3F4F6]"
          >
            <option value="ALL">{{ __('ALL') }}</option>
            <option value="SEA">{{ __('SEA') }}</option>
            <option value="AIR">{{ __('AIR') }}</option>
            <option value="TRUCK">{{ __('TRUCK') }}</option>
          </select>
        </div>

        <div data-routes-panel="cargo" class="flex-1 min-h-0 overflow-y-auto divide-y divide-white/[0.06] op-thin-scroll">
          @forelse ($cargoItems as $item)
            @php
              $originCode = $item['origin']['id'] ?? __('Origin');
              $destCode = $item['destination']['id'] ?? __('Dest');
              $itemMode = strtoupper((string) ($item['transport_mode'] ?? 'SEA'));
              if ($itemMode === 'LAND') {
                  $itemMode = 'TRUCK';
              }
              $searchHaystack = strtolower(trim(($item['title'] ?? '').' '.$originCode.' '.$destCode.' '.($item['status'] ?? '').' '.($item['subtitle'] ?? '')));
            @endphp
            <article data-routes-item data-mode="{{ $itemMode }}" data-search="{{ $searchHaystack }}" class="px-3 py-2.5 hover:bg-white/[0.035] transition space-y-1.5 min-w-0">
              <div class="flex items-center justify-between gap-2 min-w-0">
                <button
                  type="button"
                  class="font-mono text-[13px] font-bold text-[#60A5FA] hover:text-[#93C5FD] hover:underline cursor-pointer tabular-nums truncate"
                  data-cockpit-focus-map="countryRoutesMap"
                  data-cockpit-layer="cargo"
                  data-cockpit-item-id="{{ $item['id'] }}"
                >
                  {{ $item['title'] ?? '-' }}
                </button>
                <div class="flex items-center gap-1 shrink-0">
                  @if (!empty($item['transport_mode']))
                    <x-ui.badge tone="slate" size="xs">{{ __($item['transport_mode']) }}</x-ui.badge>
                  @endif
                  <x-ui.badge :status="$item['status'] ?? 'BOOKED'" size="xs" dot>
                    {{ __(str_replace('_', ' ', (string) ($item['status'] ?? 'BOOKED'))) }}
                  </x-ui.badge>
                </div>
              </div>

              <div class="flex items-center justify-between gap-2 min-w-0">
                <div class="min-w-0">
                  <div class="flex items-center gap-1.5 font-mono text-xs font-semibold text-[#E5E7EB]">
                    <span>{{ $originCode }}</span>
                    <span class="text-[#60A5FA]" aria-hidden="true">&rarr;</span>
                    <span class="text-[#93C5FD]">{{ $destCode }}</span>
                  </div>
                  @if (!empty($item['subtitle']) || !empty($item['meta']))
                    <p class="text-[11px] text-[#A1A7B3] truncate">{{ $item['subtitle'] ?: $item['meta'] }}</p>
                  @endif
                </div>

                <div class="flex items-center gap-1.5 shrink-0">
                  <button
                    type="button"
                    class="h-8 px-2.5 inline-flex items-center gap-1 rounded-full bg-[#13161B] border border-white/[0.12] hover:border-[#1A73FF]/60 hover:bg-[#1A1E26] text-[11px] font-semibold text-[#60A5FA] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                    data-cockpit-focus-map="countryRoutesMap"
                    data-cockpit-layer="cargo"
                    data-cockpit-item-id="{{ $item['id'] }}"
                    title="{{ __('Focus Map') }}"
                  >
                    <x-icon name="crosshair" :size="12" />
                    <span>{{ __('Focus') }}</span>
                  </button>

                  @if (!empty($item['detail_url']))
                    <a
                      href="{{ $item['detail_url'] }}"
                      class="h-8 inline-flex items-center rounded-full bg-[#1A73FF] hover:bg-[#1461DB] px-3 text-xs font-semibold text-white transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                    >
                      {{ __('Manage') }}
                    </a>
                  @endif
                </div>
              </div>
            </article>
          @empty
            <div class="p-4">
              <x-ui.empty-state
                icon="route"
                :title="__('No active corridors mapped')"
                :description="__('No active shipments involving :country at the moment.', ['country' => $routesCountryName])"
              />
            </div>
          @endforelse
          @if ($cargoItems->isNotEmpty())
            <div data-routes-filter-empty="cargo" class="hidden p-4">
              <x-ui.empty-state
                icon="route"
                :title="__('No matching corridors')"
                :description="__('Adjust your search or transport mode filter to see remaining cargo routes.')"
              />
            </div>
          @endif
        </div>

        <div data-routes-panel="manifest" class="hidden flex-1 min-h-0 overflow-y-auto divide-y divide-white/[0.06] op-thin-scroll">
          @forelse ($manifestItems as $item)
            @php
              $originCode = $item['origin']['id'] ?? __('Origin');
              $destCode = $item['destination']['id'] ?? __('Dest');
              $itemMode = strtoupper((string) ($item['transport_mode'] ?? 'SEA'));
              if ($itemMode === 'LAND') {
                  $itemMode = 'TRUCK';
              }
              $searchHaystack = strtolower(trim(($item['title'] ?? '').' '.$originCode.' '.$destCode.' '.($item['status'] ?? '').' '.($item['subtitle'] ?? '')));
            @endphp
            <article data-routes-item data-mode="{{ $itemMode }}" data-search="{{ $searchHaystack }}" class="px-3 py-2.5 hover:bg-white/[0.035] transition space-y-1.5 min-w-0">
              <div class="flex items-center justify-between gap-2 min-w-0">
                <button
                  type="button"
                  class="font-mono text-[13px] font-bold text-[#60A5FA] hover:text-[#93C5FD] hover:underline cursor-pointer tabular-nums truncate"
                  data-cockpit-focus-map="countryRoutesMap"
                  data-cockpit-layer="manifest"
                  data-cockpit-item-id="{{ $item['id'] }}"
                >
                  {{ $item['title'] ?? '-' }}
                </button>
                <x-ui.badge :status="$item['status'] ?? 'PREPARING'" size="xs" dot>
                  {{ __(str_replace('_', ' ', (string) ($item['status'] ?? 'PREPARING'))) }}
                </x-ui.badge>
              </div>

              <div class="flex items-center justify-between gap-2 min-w-0">
                <div class="min-w-0">
                  <div class="flex items-center gap-1.5 font-mono text-xs font-semibold text-[#E5E7EB]">
                    <span>{{ $originCode }}</span>
                    <span class="text-[#60A5FA]" aria-hidden="true">&rarr;</span>
                    <span class="text-[#93C5FD]">{{ $destCode }}</span>
                  </div>
                  @if (!empty($item['subtitle']) || !empty($item['meta']))
                    <p class="text-[11px] text-[#A1A7B3] truncate">{{ $item['subtitle'] ?: $item['meta'] }}</p>
                  @endif
                </div>

                <div class="flex items-center gap-1.5 shrink-0">
                  <button
                    type="button"
                    class="h-8 px-2.5 inline-flex items-center gap-1 rounded-full bg-[#13161B] border border-white/[0.12] hover:border-[#1A73FF]/60 hover:bg-[#1A1E26] text-[11px] font-semibold text-[#60A5FA] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                    data-cockpit-focus-map="countryRoutesMap"
                    data-cockpit-layer="manifest"
                    data-cockpit-item-id="{{ $item['id'] }}"
                    title="{{ __('Focus Map') }}"
                  >
                    <x-icon name="crosshair" :size="12" />
                    <span>{{ __('Focus') }}</span>
                  </button>

                  @if (!empty($item['detail_url']))
                    <a
                      href="{{ $item['detail_url'] }}"
                      class="h-8 inline-flex items-center rounded-full bg-[#1A73FF] hover:bg-[#1461DB] px-3 text-xs font-semibold text-white transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                    >
                      {{ __('Manage') }}
                    </a>
                  @endif
                </div>
              </div>
            </article>
          @empty
            <div class="p-4">
              <x-ui.empty-state
                icon="ship"
                :title="__('No active voyage manifests')"
                :description="__('Create a new voyage manifest to prepare corridor departure for :country.', ['country' => $routesCountryName])"
              />
            </div>
          @endforelse
          @if ($manifestItems->isNotEmpty())
            <div data-routes-filter-empty="manifest" class="hidden p-4">
              <x-ui.empty-state
                icon="ship"
                :title="__('No matching manifests')"
                :description="__('Adjust your search or transport mode filter to see remaining manifests.')"
              />
            </div>
          @endif
        </div>
      </section>

      {{-- Right Column: 4 Compact KPIs Directly Above Full-Height Glassmorphism Map --}}
      <div class="order-1 lg:order-2 flex flex-col gap-3 min-w-0 lg:h-full lg:min-h-0">
        <section class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 shrink-0 items-stretch min-w-0" aria-label="{{ __('Country Routes & Cargo Operations') }}">
          <a
            href="{{ route('operator.bookings.index') }}"
            class="rounded-2xl bg-[#0B0D10] border border-[#1A73FF]/40 hover:border-[#1A73FF]/75 hover:bg-[#11151C] px-3 py-2 2xl:px-3.5 2xl:py-2.5 flex flex-col justify-between gap-1.5 min-w-0 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
          >
            <div class="flex items-start justify-between gap-1.5 min-w-0">
              <span class="text-xs 2xl:text-[13px] font-semibold text-[#D5DBE4] leading-tight break-words">{{ __('Country Cargo') }}</span>
              <span class="inline-flex h-7 w-7 2xl:h-8 2xl:w-8 shrink-0 items-center justify-center rounded-xl border border-[#1A73FF]/35 bg-[#1A73FF]/14 text-[#60A5FA]">
                <x-icon name="route" :size="15" />
              </span>
            </div>
            <span class="font-mono tabular-nums text-2xl 2xl:text-[32px] font-bold tracking-tight text-[#F3F4F6] leading-none">{{ $cargoCount }}</span>
          </a>

          <a
            href="{{ route('operator.manifests.index') }}"
            class="rounded-2xl bg-[#0B0D10] border border-[#1A73FF]/35 hover:border-[#1A73FF]/70 hover:bg-[#11151C] px-3 py-2 2xl:px-3.5 2xl:py-2.5 flex flex-col justify-between gap-1.5 min-w-0 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
          >
            <div class="flex items-start justify-between gap-1.5 min-w-0">
              <span class="text-xs 2xl:text-[13px] font-semibold text-[#D5DBE4] leading-tight break-words">{{ __('Active Manifests') }}</span>
              <span class="inline-flex h-7 w-7 2xl:h-8 2xl:w-8 shrink-0 items-center justify-center rounded-xl border border-[#1A73FF]/35 bg-[#1A73FF]/14 text-[#60A5FA]">
                <x-icon name="clipboard" :size="15" />
              </span>
            </div>
            <span class="font-mono tabular-nums text-2xl 2xl:text-[32px] font-bold tracking-tight text-[#F3F4F6] leading-none">{{ $manifestCount }}</span>
          </a>

          <div class="rounded-2xl bg-[#0B0D10] border border-[#22C55E]/35 px-3 py-2 2xl:px-3.5 2xl:py-2.5 flex flex-col justify-between gap-1.5 min-w-0">
            <div class="flex items-start justify-between gap-1.5 min-w-0">
              <span class="text-xs 2xl:text-[13px] font-semibold text-[#D5DBE4] leading-tight break-words">{{ __('Active Transit') }}</span>
              <span class="inline-flex h-7 w-7 2xl:h-8 2xl:w-8 shrink-0 items-center justify-center rounded-xl border border-[#22C55E]/35 bg-[#22C55E]/14 text-[#4ADE80]">
                <x-icon name="ship" :size="15" />
              </span>
            </div>
            <span class="font-mono tabular-nums text-2xl 2xl:text-[32px] font-bold tracking-tight text-[#F3F4F6] leading-none">{{ $liveMovingCount }}</span>
          </div>

          <div class="rounded-2xl bg-[#0B0D10] border {{ $unmappedTotal > 0 ? 'border-[#F59E0B]/40' : 'border-white/[0.10]' }} px-3 py-2 2xl:px-3.5 2xl:py-2.5 flex flex-col justify-between gap-1.5 min-w-0">
            <div class="flex items-start justify-between gap-1.5 min-w-0">
              <span class="text-xs 2xl:text-[13px] font-semibold text-[#D5DBE4] leading-tight break-words">{{ __('Unmapped Cargo') }}</span>
              <span class="inline-flex h-7 w-7 2xl:h-8 2xl:w-8 shrink-0 items-center justify-center rounded-xl border {{ $unmappedTotal > 0 ? 'border-[#F59E0B]/35 bg-[#F59E0B]/14 text-[#FBBF24]' : 'border-white/[0.10] bg-white/[0.04] text-[#A1A7B3]' }}">
                <x-icon name="map" :size="15" />
              </span>
            </div>
            <span class="font-mono tabular-nums text-2xl 2xl:text-[32px] font-bold tracking-tight text-[#F3F4F6] leading-none">{{ $unmappedTotal }}</span>
          </div>
        </section>

        <div class="min-w-0 h-[420px] sm:h-[500px] lg:flex-1 lg:min-h-0">
          <x-cockpit-map
            map-id="countryRoutesMap"
            :overlay-controls="true"
            :title="__(':country Corridors & Manifests Map', ['country' => $routesCountryName])"
            :payload="$mapPayload"
            :refresh-url="route('operator.maps.routes.data', [], false)"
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
    const activeClass = 'min-h-[34px] inline-flex items-center gap-1.5 rounded-full bg-[#1A73FF] border border-[#1A73FF] px-3 py-1 text-xs font-semibold text-white shadow-[0_4px_14px_-4px_rgba(26,115,255,0.55)] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]';
    const inactiveClass = 'min-h-[34px] inline-flex items-center gap-1.5 rounded-full bg-[#13161B] border border-white/[0.10] px-3 py-1 text-xs font-semibold text-[#C6CCD6] hover:text-white hover:border-white/[0.22] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]';

    const tabs = document.querySelectorAll('[data-routes-tab]');
    const panels = document.querySelectorAll('[data-routes-panel]');
    const searchInput = document.getElementById('routesRailSearch');
    const modeSelect = document.getElementById('routesRailMode');
    let activeRailTab = 'cargo';

    const activateRailTab = (target, syncMap = false) => {
      if (!target || (target !== 'cargo' && target !== 'manifest')) return;
      activeRailTab = target;
      tabs.forEach((item) => {
        const active = item.getAttribute('data-routes-tab') === target;
        item.setAttribute('aria-selected', String(active));
        item.className = active ? activeClass : inactiveClass;
      });
      panels.forEach((panel) => {
        panel.classList.toggle('hidden', panel.getAttribute('data-routes-panel') !== target);
      });
      if (syncMap) {
        window.FastCargoCockpitMaps?.countryRoutesMap?.switchLayer?.(target);
      }
      applyFilters();
    };

    const applyFilters = () => {
      const q = (searchInput?.value || '').trim().toLowerCase();
      const mode = (modeSelect?.value || 'ALL').toUpperCase();
      panels.forEach((panel) => {
        const key = panel.getAttribute('data-routes-panel');
        const items = panel.querySelectorAll('[data-routes-item]');
        let visible = 0;
        items.forEach((el) => {
          const matchesQuery = !q || (el.dataset.search || '').includes(q);
          const matchesMode = mode === 'ALL' || (el.dataset.mode || '').toUpperCase() === mode;
          const show = matchesQuery && matchesMode;
          el.classList.toggle('hidden', !show);
          if (show) visible += 1;
        });
        const emptyEl = panel.querySelector(`[data-routes-filter-empty="${key}"]`);
        if (emptyEl) {
          emptyEl.classList.toggle('hidden', visible > 0 || items.length === 0);
        }
      });
    };

    tabs.forEach((tab) => {
      tab.addEventListener('click', () => {
        activateRailTab(tab.getAttribute('data-routes-tab'), true);
      });
    });

    searchInput?.addEventListener('input', applyFilters);
    modeSelect?.addEventListener('change', applyFilters);

    document.addEventListener('fastcargo:cockpit-updated', (ev) => {
      if (ev.detail?.mapId !== 'countryRoutesMap') return;
      const layer = ev.detail?.layer;
      if (layer && layer !== activeRailTab) {
        activateRailTab(layer, false);
      }
    });
  })();
</script>
@endpush
