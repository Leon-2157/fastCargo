@extends('layouts.dashboard')

@section('title', __('Network Hierarchy & Hub Approvals'))
@section('admin-viewport-lock', '1')

@php
  $countryDirectory = app(\App\Modules\Shared\Services\CountryDirectoryService::class);

  $countryCodes = $countryCodes ?? collect($countryOperators)->pluck('country_code')
    ->merge(collect($allHubs)->pluck('country_code'))
    ->map(fn ($c) => strtoupper((string) $c))
    ->filter()
    ->unique()
    ->sort()
    ->values();

  $approvedByCountry = $approvedByCountry ?? collect($allHubs)
    ->where('approval_status', 'APPROVED')
    ->groupBy(fn ($p) => strtoupper((string) $p->country_code));

  $countryOpsMarkersByCode = collect($mapPayload['layers']['country_ops']['items'] ?? [])
    ->keyBy(fn ($item) => strtoupper((string) ($item['country_code'] ?? '')));

  $requestedTab = request()->query('tab');
  $defaultNetworkTab = old('_rejected_hub')
    ? 'pending'
    : (in_array($requestedTab, ['pending', 'operators', 'hubs'], true)
      ? $requestedTab
      : ($selectedCountry
        ? ($pendingHubs->isNotEmpty() ? 'pending' : 'hubs')
        : ($pendingHubs->isNotEmpty() ? 'pending' : 'operators')));
@endphp

@section('content')
  <div class="w-full min-w-0 flex flex-col gap-3 lg:flex-1 lg:min-h-0">
    {{-- 2-Column Full-Height Split, Zero KPI Strip Above Map --}}
    <div class="grid grid-cols-1 lg:grid-cols-[minmax(360px,38%)_minmax(0,1fr)] gap-3 lg:flex-1 lg:min-h-0 min-w-0">
      {{-- Left Rail: Tabbed Hub Proposals, Country Operators & Hub Directory --}}
      <section
        class="order-2 lg:order-1 min-h-[420px] lg:min-h-0 lg:h-full adm-panel flex flex-col overflow-hidden min-w-0"
        aria-label="{{ __('Country & operator directory') }}"
      >
        <header class="shrink-0 px-3 py-2.5 border-b border-slate-400/15 bg-[#09101E] space-y-2">
          <div class="flex items-center gap-1.5 overflow-x-auto adm-thin-scroll" role="tablist" aria-label="{{ __('Network rail tabs') }}">
            <button
              type="button"
              role="tab"
              id="networkTabPending"
              aria-controls="networkPanelPending"
              data-network-tab="pending"
              aria-selected="{{ $defaultNetworkTab === 'pending' ? 'true' : 'false' }}"
              class="adm-tab-pill min-h-[40px] sm:min-h-[36px] shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 {{ $defaultNetworkTab === 'pending' ? 'is-active' : '' }}"
            >
              <span>{{ __('Hub Proposals') }}</span>
              <span
                class="inline-flex items-center justify-center rounded-full px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none {{ $defaultNetworkTab === 'pending' ? 'bg-sky-400/20 text-sky-200' : 'bg-slate-400/15 text-slate-300' }}"
                data-network-tab-count="pending"
              >
                {{ $pendingHubs->count() }}
              </span>
            </button>

            <button
              type="button"
              role="tab"
              id="networkTabOperators"
              aria-controls="networkPanelOperators"
              data-network-tab="operators"
              aria-selected="{{ $defaultNetworkTab === 'operators' ? 'true' : 'false' }}"
              class="adm-tab-pill min-h-[40px] sm:min-h-[36px] shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 {{ $defaultNetworkTab === 'operators' ? 'is-active' : '' }}"
            >
              <span>{{ __('Country Operators') }}</span>
              <span
                class="inline-flex items-center justify-center rounded-full px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none {{ $defaultNetworkTab === 'operators' ? 'bg-sky-400/20 text-sky-200' : 'bg-slate-400/15 text-slate-300' }}"
                data-network-tab-count="operators"
              >
                {{ $countryOperators->count() }}
              </span>
            </button>

            <button
              type="button"
              role="tab"
              id="networkTabHubs"
              aria-controls="networkPanelHubs"
              data-network-tab="hubs"
              aria-selected="{{ $defaultNetworkTab === 'hubs' ? 'true' : 'false' }}"
              class="adm-tab-pill min-h-[40px] sm:min-h-[36px] shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 {{ $defaultNetworkTab === 'hubs' ? 'is-active' : '' }}"
            >
              <span>{{ __('Hub Directory') }}</span>
              <span
                class="inline-flex items-center justify-center rounded-full px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none {{ $defaultNetworkTab === 'hubs' ? 'bg-sky-400/20 text-sky-200' : 'bg-slate-400/15 text-slate-300' }}"
                data-network-tab-count="hubs"
              >
                {{ $allHubs->count() }}
              </span>
            </button>
          </div>

          <form method="GET" action="{{ route('admin.maps.network') }}" class="flex items-center gap-2 min-w-0">
            <label for="networkCountryFilter" class="sr-only">{{ __('Filter network by country') }}</label>
            <select
              id="networkCountryFilter"
              name="country"
              class="fc-select min-h-[40px] sm:min-h-[36px] flex-1 min-w-0 text-xs py-1 px-2.5"
              aria-label="{{ __('Filter network by country') }}"
              onchange="this.form.submit()"
            >
              <option value="">{{ __('All Countries (:count)', ['count' => $countryCodes->count()]) }}</option>
              @foreach($countryCodes as $cc)
                <option value="{{ $cc }}" @selected($selectedCountry === $cc)>{{ $countryDirectory->countryName($cc) }}</option>
              @endforeach
            </select>
            @if($selectedCountry)
              <a
                href="{{ route('admin.maps.network') }}"
                class="min-h-[40px] sm:min-h-[36px] inline-flex items-center justify-center rounded-xl border border-slate-400/20 bg-[#111B33] px-3 text-xs font-semibold text-slate-200 hover:border-sky-400/45 hover:text-white transition whitespace-nowrap shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
              >
                {{ __('Reset') }}
              </a>
            @endif
          </form>
        </header>

        <div
          id="networkPanelPending"
          role="tabpanel"
          aria-labelledby="networkTabPending"
          data-network-panel="pending"
          class="{{ $defaultNetworkTab === 'pending' ? '' : 'hidden' }} flex-1 min-h-0 flex flex-col"
        >
          @include('admin.maps.partials.pending-hubs')
        </div>

        <div
          id="networkPanelOperators"
          role="tabpanel"
          aria-labelledby="networkTabOperators"
          data-network-panel="operators"
          class="{{ $defaultNetworkTab === 'operators' ? '' : 'hidden' }} flex-1 min-h-0 flex flex-col"
        >
          @include('admin.maps.partials.country-operators')
        </div>

        <div
          id="networkPanelHubs"
          role="tabpanel"
          aria-labelledby="networkTabHubs"
          data-network-panel="hubs"
          class="{{ $defaultNetworkTab === 'hubs' ? '' : 'hidden' }} flex-1 min-h-0 flex flex-col"
        >
          @include('admin.maps.partials.hub-directory')
        </div>
      </section>

      {{-- Right Column: Full-Height Glassmorphism Network Map --}}
      <div class="order-1 lg:order-2 min-w-0 h-[420px] sm:h-[520px] lg:h-full lg:min-h-0">
        <x-cockpit-map
          map-id="adminNetworkMap"
          :overlay-controls="true"
          :title="$selectedCountry ? __('Network Drill-Down: :country', ['country' => $selectedCountry]) : __('Country Operators (ON) & Global Hub Network')"
          :payload="$mapPayload"
          :refresh-url="route('admin.maps.network.data', $selectedCountry ? ['country' => $selectedCountry] : [], false)"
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
    const mapId = 'adminNetworkMap';
    const tabs = Array.from(document.querySelectorAll('[data-network-tab]'));
    const panels = Array.from(document.querySelectorAll('[data-network-panel]'));
    const reducedMotion = Boolean(window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches);

    const switchMapLayer = (layerKey) => {
      const root = document.querySelector(`[data-cockpit-map-root="${mapId}"]`);
      const layerBtn = root?.querySelector(`[data-layer-switch="${layerKey}"]`);
      if (layerBtn && layerBtn.getAttribute('aria-pressed') !== 'true') {
        layerBtn.click();
      }
    };

    const activateTab = (key, syncMap = true) => {
      tabs.forEach((tab) => {
        const active = tab.getAttribute('data-network-tab') === key;
        tab.classList.toggle('is-active', active);
        tab.setAttribute('aria-selected', String(active));
        const badge = tab.querySelector('[data-network-tab-count]');
        if (badge) {
          badge.className = active
            ? 'inline-flex items-center justify-center rounded-full px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none bg-sky-400/20 text-sky-200'
            : 'inline-flex items-center justify-center rounded-full px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none bg-slate-400/15 text-slate-300';
        }
      });

      panels.forEach((panel) => {
        panel.classList.toggle('hidden', panel.getAttribute('data-network-panel') !== key);
      });

      if (syncMap) {
        switchMapLayer(key === 'operators' ? 'country_ops' : 'hubs');
      }
    };

    tabs.forEach((tab, index) => {
      tab.addEventListener('click', () => activateTab(tab.getAttribute('data-network-tab'), true));
      tab.addEventListener('keydown', (ev) => {
        if (ev.key !== 'ArrowRight' && ev.key !== 'ArrowLeft') return;
        ev.preventDefault();
        const nextIndex = ev.key === 'ArrowRight'
          ? (index + 1) % tabs.length
          : (index - 1 + tabs.length) % tabs.length;
        const nextTab = tabs[nextIndex];
        nextTab.focus();
        activateTab(nextTab.getAttribute('data-network-tab'), true);
      });
    });

    document.addEventListener('click', (ev) => {
      const flyBtn = ev.target.closest('[data-network-fly-lng]');
      if (!flyBtn) return;

      const lng = Number(flyBtn.getAttribute('data-network-fly-lng'));
      const lat = Number(flyBtn.getAttribute('data-network-fly-lat'));
      const targetZoom = Number(flyBtn.getAttribute('data-network-fly-zoom') || 9);
      const targetLayer = flyBtn.getAttribute('data-network-fly-layer') || 'hubs';

      switchMapLayer(targetLayer);

      const map = window.FastCargoCockpitMaps?.[mapId]?.map;
      if (map && Number.isFinite(lng) && Number.isFinite(lat)) {
        requestAnimationFrame(() => {
          map.flyTo({
            center: [lng, lat],
            zoom: Math.max(map.getZoom(), targetZoom),
            pitch: 0,
            essential: !reducedMotion,
          });
        });
      }

      document.getElementById(mapId)?.scrollIntoView({
        behavior: reducedMotion ? 'auto' : 'smooth',
        block: 'nearest',
      });
    });

    const searchInput = document.getElementById('hubDirectorySearch');
    const hubPanel = document.querySelector('[data-network-panel="hubs"]');
    if (searchInput && hubPanel) {
      const hubRows = Array.from(hubPanel.querySelectorAll('[data-hub-search]'));
      const emptyBanner = hubPanel.querySelector('[data-hub-search-empty]');

      const filterHubs = () => {
        const q = searchInput.value.trim().toLowerCase();
        let visibleCount = 0;

        hubRows.forEach((row) => {
          const hay = row.getAttribute('data-hub-search') || '';
          const match = q === '' || hay.includes(q);
          row.classList.toggle('hidden', !match);
          if (match) visibleCount += 1;
        });

        if (emptyBanner) {
          emptyBanner.classList.toggle('hidden', hubRows.length === 0 || visibleCount > 0);
        }
      };

      searchInput.addEventListener('input', filterHubs);
      searchInput.addEventListener('search', filterHubs);
    }
  })();
</script>
@endpush
