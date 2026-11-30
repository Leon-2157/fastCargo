@extends('layouts.dashboard')

@section('title', __('Admin Routes & Cargo Map'))
@section('admin-viewport-lock', '1')

@section('content')
  @php
    $cargoLayer = $mapPayload['layers']['cargo'] ?? [];
    $opsLayer = $mapPayload['layers']['ops'] ?? [];
    $cargoItems = collect($cargoLayer['items'] ?? []);
    $opsItems = collect($opsLayer['items'] ?? []);
    $cargoCount = $cargoItems->count();
    $opsCount = $opsItems->count();
  @endphp

  <div class="w-full min-w-0 flex flex-col gap-3 lg:flex-1 lg:min-h-0">
    <span class="sr-only">{{ __('Routes & Cargo Map') }}</span>

    <div class="grid grid-cols-1 lg:grid-cols-[minmax(320px,30%)_minmax(0,1fr)] gap-3 lg:flex-1 lg:min-h-0 min-w-0">
      <section
        class="order-2 lg:order-1 min-h-[380px] lg:min-h-0 lg:h-full adm-panel flex flex-col overflow-hidden min-w-0"
        aria-label="{{ __('World Active Route Corridors') }}"
      >
        <header
          class="shrink-0 px-3 py-2.5 border-b border-slate-400/15 bg-[#09101E] flex items-center gap-1.5 overflow-x-auto adm-thin-scroll"
          role="tablist"
          aria-label="{{ __('Cargo & operator layer list') }}"
        >
          <button
            type="button"
            role="tab"
            id="adminRoutesTabCargo"
            aria-controls="adminRoutesPanelCargo"
            data-admin-routes-tab="cargo"
            aria-selected="true"
            class="adm-tab-pill is-active min-h-[40px] lg:min-h-[36px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
          >
            <span>{{ __('World Cargo') }}</span>
            <span class="inline-flex items-center justify-center rounded-full bg-slate-950/50 px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none text-current">
              {{ $cargoCount }}
            </span>
          </button>

          <button
            type="button"
            role="tab"
            id="adminRoutesTabOps"
            aria-controls="adminRoutesPanelOps"
            data-admin-routes-tab="ops"
            aria-selected="false"
            class="adm-tab-pill min-h-[40px] lg:min-h-[36px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
          >
            <span>{{ __('Country Operators') }}</span>
            <span class="inline-flex items-center justify-center rounded-full bg-slate-950/50 px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none text-current">
              {{ $opsCount }}
            </span>
          </button>
        </header>

        <div class="shrink-0 px-3 py-2 border-b border-slate-400/15 bg-[#070D1A]">
          <label for="adminRoutesSearch" class="sr-only">{{ __('Search waybill, corridor, country...') }}</label>
          <div class="relative">
            <span class="pointer-events-none absolute inset-y-0 left-2.5 flex items-center text-slate-400" aria-hidden="true">
              <x-icon name="search" :size="14" />
            </span>
            <input
              id="adminRoutesSearch"
              type="search"
              autocomplete="off"
              placeholder="{{ __('Search waybill, corridor, country...') }}"
              class="fc-input w-full text-xs min-h-[40px] lg:min-h-[36px] py-1.5 pl-8 pr-3"
            />
          </div>
        </div>

        <div
          id="adminRoutesPanelCargo"
          role="tabpanel"
          aria-labelledby="adminRoutesTabCargo"
          data-admin-routes-panel="cargo"
          class="flex-1 min-h-0 overflow-y-auto divide-y divide-slate-400/10 adm-thin-scroll"
        >
          @forelse ($cargoItems as $item)
            @php
              $originCode = $item['origin']['id'] ?? __('Origin');
              $destCode = $item['destination']['id'] ?? __('Dest');
              $originCity = $item['origin']['city'] ?? '';
              $destCity = $item['destination']['city'] ?? '';
              $searchText = strtolower(trim(
                ($item['title'] ?? '') . ' ' .
                $originCode . ' ' . $originCity . ' ' .
                $destCode . ' ' . $destCity . ' ' .
                ($item['subtitle'] ?? '') . ' ' .
                ($item['meta'] ?? '') . ' ' .
                ($item['transport_mode'] ?? '') . ' ' .
                ($item['status'] ?? '')
              ));
            @endphp
            <article
              data-routes-item="cargo"
              data-search-text="{{ $searchText }}"
              class="px-3 py-2.5 hover:bg-sky-400/[0.06] transition space-y-1.5 min-w-0"
            >
              <div class="flex items-center justify-between gap-2 min-w-0">
                <button
                  type="button"
                  class="font-mono text-[13px] font-bold text-sky-400 hover:text-sky-300 hover:underline cursor-pointer tabular-nums truncate focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 rounded"
                  data-cockpit-focus-map="adminRoutesMap"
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
                  <div class="flex items-center gap-1.5 font-mono text-xs font-semibold text-slate-100">
                    <span>{{ $originCode }}</span>
                    <span class="text-sky-400" aria-hidden="true">&rarr;</span>
                    <span class="text-sky-200">{{ $destCode }}</span>
                  </div>
                  @if (!empty($item['subtitle']) || !empty($item['meta']))
                    <p class="text-[11px] text-slate-400 truncate">{{ $item['subtitle'] ?: $item['meta'] }}</p>
                  @endif
                </div>

                <div class="flex items-center gap-1.5 shrink-0">
                  <button
                    type="button"
                    class="min-h-[38px] lg:min-h-[32px] px-2.5 inline-flex items-center gap-1 rounded-full bg-[#111B33] border border-slate-400/20 hover:border-sky-400/55 hover:bg-sky-400/10 text-[11px] font-semibold text-sky-300 cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
                    data-cockpit-focus-map="adminRoutesMap"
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
                      class="min-h-[38px] lg:min-h-[32px] inline-flex items-center rounded-full bg-sky-500/20 border border-sky-400/45 hover:bg-sky-500/30 hover:border-sky-300 px-3 text-xs font-semibold text-sky-100 transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
                    >
                      {{ __('Track') }}
                    </a>
                  @endif
                </div>
              </div>
            </article>
          @empty
            <div class="p-4">
              <x-ui.empty-state
                icon="route"
                :title="__('No active world cargo shipments')"
                :description="__('No active cross-border shipments currently in transit.')"
              />
            </div>
          @endforelse
        </div>

        <div
          id="adminRoutesPanelOps"
          role="tabpanel"
          aria-labelledby="adminRoutesTabOps"
          data-admin-routes-panel="ops"
          class="hidden flex-1 min-h-0 overflow-y-auto divide-y divide-slate-400/10 adm-thin-scroll"
        >
          @forelse ($opsItems as $item)
            @php
              $isOnDuty = ($item['status'] ?? 'OFF_DUTY') === 'ON_DUTY';
              $searchText = strtolower(trim(
                ($item['title'] ?? '') . ' ' .
                ($item['subtitle'] ?? '') . ' ' .
                ($item['country_code'] ?? '') . ' ' .
                ($item['meta'] ?? '') . ' ' .
                ($item['status'] ?? '')
              ));
            @endphp
            <article
              data-routes-item="ops"
              data-search-text="{{ $searchText }}"
              class="px-3 py-2.5 hover:bg-sky-400/[0.06] transition space-y-1.5 min-w-0"
            >
              <div class="flex items-center justify-between gap-2 min-w-0">
                <button
                  type="button"
                  class="text-left text-[13px] font-semibold text-slate-100 hover:text-sky-300 hover:underline cursor-pointer truncate focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 rounded"
                  data-routes-fly-lng="{{ $item['lng'] ?? '' }}"
                  data-routes-fly-lat="{{ $item['lat'] ?? '' }}"
                >
                  {{ $item['title'] ?? '-' }}
                </button>
                <x-ui.badge :tone="$isOnDuty ? 'emerald' : 'slate'" size="xs" dot>
                  {{ $isOnDuty ? __('ON DUTY') : __('OFF DUTY') }}
                </x-ui.badge>
              </div>

              <div class="flex items-center justify-between gap-2 min-w-0">
                <div class="min-w-0">
                  @if (!empty($item['subtitle']))
                    <p class="font-mono text-[11px] font-semibold text-sky-300 truncate">{{ $item['subtitle'] }}</p>
                  @endif
                  @if (!empty($item['meta']))
                    <p class="text-[11px] text-slate-400 truncate">{{ $item['meta'] }}</p>
                  @endif
                </div>

                <div class="flex items-center gap-1.5 shrink-0">
                  <button
                    type="button"
                    class="min-h-[38px] lg:min-h-[32px] px-2.5 inline-flex items-center gap-1 rounded-full bg-[#111B33] border border-slate-400/20 hover:border-sky-400/55 hover:bg-sky-400/10 text-[11px] font-semibold text-sky-300 cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
                    data-routes-fly-lng="{{ $item['lng'] ?? '' }}"
                    data-routes-fly-lat="{{ $item['lat'] ?? '' }}"
                    title="{{ __('Focus Map') }}"
                  >
                    <x-icon name="crosshair" :size="12" />
                    <span>{{ __('Focus') }}</span>
                  </button>

                  @if (!empty($item['detail_url']))
                    <a
                      href="{{ $item['detail_url'] }}"
                      class="min-h-[38px] lg:min-h-[32px] inline-flex items-center rounded-full bg-sky-500/20 border border-sky-400/45 hover:bg-sky-500/30 hover:border-sky-300 px-3 text-xs font-semibold text-sky-100 transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
                    >
                      {{ __('Inspect') }}
                    </a>
                  @endif
                </div>
              </div>
            </article>
          @empty
            <div class="p-4">
              <x-ui.empty-state
                icon="users"
                :title="__('No Country Operators registered')"
                :description="__('Country Operator accounts will appear here once assigned.')"
              />
            </div>
          @endforelse
        </div>

        <div id="adminRoutesSearchEmpty" class="hidden flex-1 min-h-0 overflow-y-auto p-4 adm-thin-scroll">
          <x-ui.empty-state
            icon="search"
            :title="__('No matching records found')"
            :description="__('Try adjusting your search query.')"
          />
        </div>
      </section>

      <div class="order-1 lg:order-2 min-w-0 h-[420px] sm:h-[520px] lg:h-full lg:min-h-0">
        <x-cockpit-map
          map-id="adminRoutesMap"
          :overlay-controls="true"
          :title="__('World Cross-Border Cargo & Country Operator Operations')"
          :payload="$mapPayload"
          :refresh-url="route('admin.maps.routes.data', [], false)"
          height-class="h-full"
          class="adm-panel h-full"
        />
      </div>
    </div>
  </div>
@endsection

@push('scripts')
<script>
  (() => {
    const tabs = Array.from(document.querySelectorAll('[data-admin-routes-tab]'));
    const panels = Array.from(document.querySelectorAll('[data-admin-routes-panel]'));
    const searchInput = document.getElementById('adminRoutesSearch');
    const searchEmpty = document.getElementById('adminRoutesSearchEmpty');
    const mapRoot = document.querySelector('[data-cockpit-map-root="adminRoutesMap"]');
    let activeTab = 'cargo';

    const syncSearchAndPanels = () => {
      const query = (searchInput?.value || '').trim().toLowerCase();
      let showEmptyState = false;

      panels.forEach((panel) => {
        const panelKey = panel.getAttribute('data-admin-routes-panel');
        const items = Array.from(panel.querySelectorAll('[data-routes-item]'));
        let visibleCount = 0;

        items.forEach((item) => {
          const haystack = item.dataset.searchText || '';
          const matches = query === '' || haystack.includes(query);
          item.classList.toggle('hidden', !matches);
          if (matches) visibleCount += 1;
        });

        const isCurrentTab = panelKey === activeTab;
        const noSearchMatches = isCurrentTab && items.length > 0 && visibleCount === 0 && query !== '';
        if (noSearchMatches) showEmptyState = true;
        panel.classList.toggle('hidden', !isCurrentTab || noSearchMatches);
      });

      searchEmpty?.classList.toggle('hidden', !showEmptyState);
    };

    const setActiveTab = (target, syncMapLayer = true) => {
      if (!target) return;
      activeTab = target;

      tabs.forEach((tab) => {
        const isActive = tab.getAttribute('data-admin-routes-tab') === target;
        tab.setAttribute('aria-selected', String(isActive));
        tab.classList.toggle('is-active', isActive);
      });

      if (syncMapLayer && mapRoot) {
        const layerBtn = mapRoot.querySelector(`[data-layer-switch="${target}"]`);
        if (layerBtn && layerBtn.getAttribute('aria-pressed') !== 'true') {
          layerBtn.click();
        }
      }

      syncSearchAndPanels();
    };

    tabs.forEach((tab, index) => {
      tab.addEventListener('click', () => setActiveTab(tab.getAttribute('data-admin-routes-tab'), true));
      tab.addEventListener('keydown', (ev) => {
        if (ev.key !== 'ArrowLeft' && ev.key !== 'ArrowRight') return;
        ev.preventDefault();
        const nextIndex = ev.key === 'ArrowRight'
          ? (index + 1) % tabs.length
          : (index - 1 + tabs.length) % tabs.length;
        const nextTab = tabs[nextIndex];
        nextTab?.focus();
        setActiveTab(nextTab?.getAttribute('data-admin-routes-tab'), true);
      });
    });

    searchInput?.addEventListener('input', syncSearchAndPanels);

    document.addEventListener('click', (ev) => {
      const flyBtn = ev.target.closest('[data-routes-fly-lng][data-routes-fly-lat]');
      if (!flyBtn) return;

      const rawLng = flyBtn.dataset.routesFlyLng;
      const rawLat = flyBtn.dataset.routesFlyLat;
      if (!rawLng || !rawLat) return;

      const lng = Number(rawLng);
      const lat = Number(rawLat);
      if (!Number.isFinite(lng) || !Number.isFinite(lat)) return;

      if (mapRoot) {
        const opsLayerBtn = mapRoot.querySelector('[data-layer-switch="ops"]');
        if (opsLayerBtn && opsLayerBtn.getAttribute('aria-pressed') !== 'true') {
          opsLayerBtn.click();
        }
      }

      const reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches;
      const mapInstance = window.FastCargoCockpitMaps?.adminRoutesMap?.map;
      if (mapInstance && typeof mapInstance.flyTo === 'function') {
        mapInstance.flyTo({
          center: [lng, lat],
          zoom: Math.max(mapInstance.getZoom(), 6),
          pitch: 0,
          essential: !reducedMotion,
        });
      }

      mapRoot?.scrollIntoView({ behavior: reducedMotion ? 'auto' : 'smooth', block: 'nearest' });
    });
  })();
</script>
@endpush
