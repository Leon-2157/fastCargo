@props([
    'minimal' => false,
    'overlayControls' => false,
    'mapId' => 'cockpitMap',
    'title' => __('World Operations Map'),
    'payload' => [],
    'refreshUrl' => '',
    'heightClass' => 'min-h-[480px]',
])

@php
  $layers = $payload['layers'] ?? [];
  $defaultLayer = $payload['default_layer'] ?? (array_key_first($layers) ?? 'cargo');
  $initialLayer = $layers[$defaultLayer] ?? ['label' => __('Map'), 'description' => '', 'items' => [], 'unmapped_count' => 0];
  $generatedAt = $payload['generated_at'] ?? now()->format('H:i:s');
  $pusherKey = (string) config('broadcasting.connections.pusher.key', '');
  $pusherHost = (string) config('broadcasting.connections.pusher.options.host', '');
  $pusherPort = (string) config('broadcasting.connections.pusher.options.port', '6001');
  $pusherScheme = (string) config('broadcasting.connections.pusher.options.scheme', 'http');
  $showTelemetryBadge = in_array($payload['mode'] ?? '', ['single_hub', 'customer_tracking', 'routes_cargo', 'country_routes'], true);
  $hasWeather = array_key_exists('departure_weather', $payload);
  $adminShipments = ($payload['mode'] ?? '') === 'admin_shipments';
  $showRouteFollowControls = filled($refreshUrl) && !in_array($payload['mode'] ?? '', ['country_hubs', 'admin_shipments'], true);
@endphp

<section
  {{ $attributes->merge(['class' => 'fc-glass-panel overflow-hidden flex flex-col w-full h-full min-w-0']) }}
  data-cockpit-map-root="{{ $mapId }}"
  @if ($adminShipments) data-cockpit-shipment-map @endif
  @if ($overlayControls) data-overlay-controls="1" @endif
  data-refresh-url="{{ $refreshUrl }}"
  data-pusher-key="{{ $pusherKey }}"
  data-pusher-host="{{ $pusherHost }}"
  data-pusher-port="{{ $pusherPort }}"
  data-pusher-scheme="{{ $pusherScheme }}"
  aria-label="{{ $title }}"
>
  @unless ($minimal || $overlayControls)
  <div class="shrink-0 px-4 py-3.5 border-b border-border-hairline bg-surface-0/75 flex flex-wrap items-center justify-between gap-3" data-map-header>
    <div class="min-w-0">
      <h2 class="font-display text-sm sm:text-base font-semibold text-ink-primary flex items-center gap-2">
        <x-icon name="globe" :size="18" class="text-cyan-glow shrink-0" />
        <span class="truncate">{{ $title }}</span>
      </h2>
      <p class="mt-0.5 text-xs text-ink-muted" data-map-description>
        {{ filled($initialLayer['description'] ?? null) ? __($initialLayer['description']) : __('Interactive operational telemetry layer.') }}
      </p>
    </div>

    <div class="flex flex-wrap items-center gap-2" data-map-controls>
      <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="{{ __(':title layers', ['title' => $title]) }}">
        @foreach ($layers as $layerKey => $layerData)
          @php $isActive = $layerKey === $defaultLayer; @endphp
          <button
            type="button"
            class="min-h-[44px] inline-flex items-center gap-2 rounded-xl border border-border-subtle bg-surface-2/80 px-3 py-2 text-xs font-semibold text-ink-secondary hover:text-ink-primary hover:bg-surface-3 [&.is-active]:border-border-strong [&.is-active]:bg-cyan-glow/15 [&.is-active]:text-cyan-glow transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $isActive ? 'is-active' : '' }}"
            data-layer-switch="{{ $layerKey }}"
            aria-pressed="{{ $isActive ? 'true' : 'false' }}"
          >
            <span>{{ __($layerData['label']) }}</span>
            <span
              class="inline-flex items-center justify-center rounded-full bg-surface-0/90 px-2 py-0.5 font-mono text-[11px] tabular-nums text-ink-primary"
              data-layer-count="{{ $layerKey }}"
            >
              {{ count($layerData['rows'] ?? $layerData['items'] ?? []) }}
            </span>
          </button>
        @endforeach
      </div>

      @if ($hasWeather)
        <button type="button" data-map-weather aria-pressed="true" class="min-h-[44px] rounded-xl border border-border-hairline bg-surface-2 px-3 py-2 text-xs font-semibold text-ink-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow">
          {{ __('Hub forecasts') }}
        </button>
      @endif

      @if (filled($refreshUrl))
        @if ($showRouteFollowControls)
          <button
            type="button"
            class="min-h-[44px] inline-flex items-center gap-1.5 rounded-xl border border-border-hairline bg-surface-2 px-3 py-2 text-xs font-semibold text-ink-secondary hover:text-ink-primary hover:border-border-strong transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
            data-map-fit-route
            title="{{ __('Fit full route') }}"
          >
            <span>{{ __('Fit Full Route') }}</span>
          </button>
          <button
            type="button"
            class="min-h-[44px] inline-flex items-center gap-1.5 rounded-xl border border-border-hairline bg-surface-2 px-3 py-2 text-xs font-semibold text-ink-secondary hover:text-ink-primary hover:border-border-strong [&.is-active]:border-cyan-glow [&.is-active]:bg-cyan-glow/15 [&.is-active]:text-cyan-glow transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
            data-map-lock-follow
            aria-pressed="false"
            title="{{ __('Lock camera on active vehicle') }}"
          >
            <span>{{ __('Lock Follow') }}</span>
          </button>
        @endif
        <button
          type="button"
          class="min-h-[44px] inline-flex items-center gap-1.5 rounded-xl border border-border-hairline bg-surface-2 px-3 py-2 text-xs font-semibold text-ink-secondary hover:text-ink-primary hover:border-border-strong transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
          data-map-refresh
          aria-label="{{ __('Refresh map data') }}"
          title="{{ __('Refresh map telemetry') }}"
        >
          <x-icon name="radar" :size="15" class="text-cyan-glow shrink-0" />
          <span>{{ __('Refresh') }}</span>
        </button>
      @endif
    </div>
  </div>

  <div class="d-none px-4 py-2 border-b border-cyan-glow/30 bg-cyan-glow/10 flex flex-wrap items-center justify-between gap-2 text-xs" data-map-focus-pill role="status" aria-live="polite">
    <span class="font-mono font-semibold text-cyan-glow tabular-nums" data-map-focus-label>{{ __('Focused: -') }}</span>
    <button
      type="button"
      class="min-h-[36px] inline-flex items-center rounded-lg border border-cyan-glow/40 bg-surface-0/80 px-2.5 py-1 text-[11px] font-semibold text-ink-primary hover:bg-surface-2 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
      data-map-exit-focus
    >
      {{ __('Exit Focus') }}
    </button>
  </div>

  @endunless

  <div class="relative flex-1 flex flex-col min-w-0 min-h-0">
    <div
      id="{{ $mapId }}"
      class="cockpit-map-canvas w-full {{ $heightClass }}"
      tabindex="0"
      aria-label="{{ __(':title interactive viewport', ['title' => $title]) }}"
    ></div>

    @if ($overlayControls && ! $minimal)
      <div
        class="pointer-events-none absolute top-[10px] right-[60px] z-10 flex flex-wrap items-center justify-end gap-1.5 max-w-[calc(100%-235px)]"
        data-map-controls
      >
        <div class="pointer-events-auto flex flex-wrap items-center justify-end gap-1.5" role="group" aria-label="{{ __(':title layers', ['title' => $title]) }}">
          @foreach ($layers as $layerKey => $layerData)
            @php $isActive = $layerKey === $defaultLayer; @endphp
            <button
              type="button"
              class="op-map-glass-btn backdrop-blur-md backdrop-saturate-150 inline-flex items-center gap-1.5 rounded-full text-[11px] 2xl:text-xs font-semibold transition cursor-pointer whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF] {{ $isActive ? 'is-active' : '' }}"
              data-layer-switch="{{ $layerKey }}"
              aria-pressed="{{ $isActive ? 'true' : 'false' }}"
            >
              <span>{{ __($layerData['label']) }}</span>
              <span
                class="inline-flex items-center justify-center rounded-full px-1.5 py-0.5 font-mono text-[10px] 2xl:text-[11px] tabular-nums"
                data-layer-count="{{ $layerKey }}"
              >
                {{ count($layerData['rows'] ?? $layerData['items'] ?? []) }}
              </span>
            </button>
          @endforeach
        </div>

        @if (filled($refreshUrl))
          <div class="pointer-events-auto flex flex-wrap items-center justify-end gap-1.5">
            @if ($hasWeather)
              <button type="button" data-map-weather aria-pressed="true" class="op-map-glass-btn rounded-full text-xs font-semibold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow">
                {{ __('Hub forecasts') }}
              </button>
            @endif
            @if ($showRouteFollowControls)
              <button
                type="button"
                class="op-map-glass-btn backdrop-blur-md backdrop-saturate-150 inline-flex items-center gap-1.5 rounded-full text-[11px] 2xl:text-xs font-semibold transition cursor-pointer whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                data-map-fit-route
                title="{{ __('Fit full route') }}"
              >
                <span>{{ __('Fit Full Route') }}</span>
              </button>
              <button
                type="button"
                class="op-map-glass-btn backdrop-blur-md backdrop-saturate-150 inline-flex items-center gap-1.5 rounded-full text-[11px] 2xl:text-xs font-semibold transition cursor-pointer whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                data-map-lock-follow
                aria-pressed="false"
                title="{{ __('Lock camera on active vehicle') }}"
              >
                <span>{{ __('Lock Follow') }}</span>
              </button>
            @endif
            <button
              type="button"
              class="op-map-glass-btn backdrop-blur-md backdrop-saturate-150 inline-flex items-center gap-1.5 rounded-full text-[11px] 2xl:text-xs font-semibold transition cursor-pointer whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
              data-map-refresh
              aria-label="{{ __('Refresh map data') }}"
              title="{{ __('Refresh map telemetry') }}"
            >
              <x-icon name="radar" :size="13" class="text-[#60A5FA] shrink-0" />
              <span>{{ __('Refresh') }}</span>
            </button>
          </div>
        @endif
      </div>

      <div
        class="d-none absolute top-[54px] left-[10px] z-10 op-map-glass-pill backdrop-blur-md backdrop-saturate-150 inline-flex items-center gap-2 rounded-full px-3 py-1.5 text-xs"
        data-map-focus-pill
        role="status"
        aria-live="polite"
      >
        <span class="font-mono font-semibold text-[#93C5FD] tabular-nums" data-map-focus-label>{{ __('Focused: -') }}</span>
        <button
          type="button"
          class="inline-flex items-center rounded-full border border-white/20 bg-white/10 px-2.5 py-0.5 text-[11px] font-semibold text-white hover:bg-white/20 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
          data-map-exit-focus
        >
          {{ __('Exit Focus') }}
        </button>
      </div>
    @endif

    <div class="d-none absolute inset-0 z-20 flex items-center justify-center bg-canvas/80 backdrop-blur-sm p-4" data-map-loading role="status" aria-live="polite">
      <div class="fc-floating-hud inline-flex items-center gap-2.5 px-4 py-3 text-xs font-medium text-ink-primary">
        <svg class="h-4 w-4 animate-spin text-cyan-glow" viewBox="0 0 24 24" fill="none" aria-hidden="true">
          <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" />
          <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z" />
        </svg>
        <span>{{ __('Updating spatial telemetry...') }}</span>
      </div>
    </div>

    @if ($adminShipments)
      <p class="d-none pointer-events-none absolute bottom-12 left-3 z-10 m-0 rounded-lg border border-border-hairline bg-surface-0 px-3 py-2 text-xs text-ink-primary" data-map-empty aria-live="polite">
        {{ __('No mapped points in this layer') }}
      </p>
    @else
    <div class="d-none absolute inset-0 z-10 flex items-center justify-center bg-canvas/75 backdrop-blur-sm p-6 pointer-events-none" data-map-empty aria-live="polite">
      <div class="fc-floating-hud max-w-sm p-5 text-center">
        <x-icon name="map" :size="24" class="text-cyan-glow mx-auto mb-2" />
        <p class="font-display text-sm font-semibold text-ink-primary" data-map-empty-title>{{ __('No mapped points in this layer') }}</p>
        <p class="mt-1 text-xs text-ink-muted" data-map-empty-body>{{ __('Records with coordinates will appear automatically on this World map.') }}</p>
      </div>
    </div>

    @endif

    <div class="d-none absolute top-3 inset-x-3 z-20 rounded-xl border border-crimson-glow/50 bg-surface-0/95 px-4 py-2.5 text-xs text-ink-primary shadow-hud" data-map-error role="alert">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <span data-map-error-text>{{ __('Unable to refresh telemetry data.') }}</span>
        <button
          type="button"
          class="min-h-[44px] inline-flex items-center rounded-lg border border-crimson-glow/50 bg-crimson-glow/15 px-3 py-1.5 text-xs font-semibold text-[#FDA4AF] hover:bg-crimson-glow/25 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-crimson-glow"
          data-map-retry
        >
          {{ __('Retry') }}
        </button>
      </div>
    </div>

    <div class="d-none inline-flex items-center gap-1.5" data-tile-fallback aria-live="polite">
      <x-icon name="info" :size="14" class="shrink-0" />
      <span>{{ __('Base map tiles unavailable; vector corridors & pins remain active.') }}</span>
    </div>
  </div>

  @unless ($minimal || $overlayControls)
  <div class="px-4 py-3 border-t border-border-hairline bg-surface-0/75 flex flex-wrap items-center justify-between gap-3" data-map-footer>
    <div class="flex flex-wrap items-center gap-2 text-xs tabular-nums" data-map-stats>
      <span class="font-semibold text-ink-primary" data-map-mapped-summary>{{ __(':count mapped', ['count' => count($initialLayer['items'] ?? [])]) }}</span>
      <span class="text-ink-muted" data-map-unmapped-summary>
        @if (($initialLayer['unmapped_count'] ?? 0) > 0)
          · {{ __(':count without coordinates', ['count' => $initialLayer['unmapped_count']]) }}
        @endif
      </span>
      <span class="text-ink-muted" data-map-updated-at>· {{ __('Updated :time', ['time' => $generatedAt]) }}</span>
    </div>

    <div class="cockpit-legend" data-map-legend aria-label="{{ __('Map marker legend') }}"></div>
  </div>
  @endunless
</section>

<script type="application/json" id="{{ $mapId }}-initial-payload">@json($payload)</script>
