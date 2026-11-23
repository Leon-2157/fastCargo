@props([
    'mapId' => 'cockpitMap',
    'title' => 'ASEAN Operations Map',
    'payload' => [],
    'refreshUrl' => '',
    'heightClass' => 'min-h-[480px]',
])

@php
  $layers = $payload['layers'] ?? [];
  $defaultLayer = $payload['default_layer'] ?? (array_key_first($layers) ?? 'cargo');
  $initialLayer = $layers[$defaultLayer] ?? ['label' => 'Map', 'description' => '', 'items' => [], 'unmapped_count' => 0];
  $generatedAt = $payload['generated_at'] ?? now()->format('H:i:s');
  $pusherKey = (string) config('broadcasting.connections.pusher.key', '');
  $pusherHost = (string) config('broadcasting.connections.pusher.options.host', '');
  $pusherPort = (string) config('broadcasting.connections.pusher.options.port', '6001');
  $pusherScheme = (string) config('broadcasting.connections.pusher.options.scheme', 'http');
  $showTelemetryBadge = in_array($payload['mode'] ?? '', ['single_hub', 'customer_tracking', 'routes_cargo', 'country_routes'], true);
@endphp

<section
  {{ $attributes->merge(['class' => 'fc-glass-panel overflow-hidden flex flex-col w-full h-full min-w-0']) }}
  data-cockpit-map-root="{{ $mapId }}"
  data-refresh-url="{{ $refreshUrl }}"
  data-pusher-key="{{ $pusherKey }}"
  data-pusher-host="{{ $pusherHost }}"
  data-pusher-port="{{ $pusherPort }}"
  data-pusher-scheme="{{ $pusherScheme }}"
  aria-label="{{ $title }}"
>
  <div class="px-4 py-3.5 border-b border-border-hairline bg-surface-0/75 flex flex-wrap items-center justify-between gap-3">
    <div class="min-w-0">
      <h2 class="font-display text-sm sm:text-base font-semibold text-ink-primary flex items-center gap-2">
        <x-icon name="globe" :size="18" class="text-cyan-glow shrink-0" />
        <span class="truncate">{{ $title }}</span>
      </h2>
      <p class="mt-0.5 text-xs text-ink-muted" data-map-description>
        {{ $initialLayer['description'] ?? 'Interactive operational telemetry layer.' }}
      </p>
    </div>

    <div class="flex flex-wrap items-center gap-2">
      <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="{{ $title }} layers">
        @foreach ($layers as $layerKey => $layerData)
          @php $isActive = $layerKey === $defaultLayer; @endphp
          <button
            type="button"
            class="min-h-[44px] inline-flex items-center gap-2 rounded-xl border border-border-subtle bg-surface-2/80 px-3 py-2 text-xs font-semibold text-ink-secondary hover:text-ink-primary hover:bg-surface-3 [&.is-active]:border-border-strong [&.is-active]:bg-cyan-glow/15 [&.is-active]:text-cyan-glow transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $isActive ? 'is-active' : '' }}"
            data-layer-switch="{{ $layerKey }}"
            aria-pressed="{{ $isActive ? 'true' : 'false' }}"
          >
            <span>{{ $layerData['label'] }}</span>
            <span
              class="inline-flex items-center justify-center rounded-full bg-surface-0/90 px-2 py-0.5 font-mono text-[11px] tabular-nums text-ink-primary"
              data-layer-count="{{ $layerKey }}"
            >
              {{ count($layerData['items'] ?? []) }}
            </span>
          </button>
        @endforeach
      </div>

      @if (filled($refreshUrl))
        <button
          type="button"
          class="min-h-[44px] inline-flex items-center gap-1.5 rounded-xl border border-border-hairline bg-surface-2 px-3 py-2 text-xs font-semibold text-ink-secondary hover:text-ink-primary hover:border-border-strong transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
          data-map-fit-route
          title="Fit full route"
        >
          <span>Fit Full Route</span>
        </button>
        <button
          type="button"
          class="min-h-[44px] inline-flex items-center gap-1.5 rounded-xl border border-border-hairline bg-surface-2 px-3 py-2 text-xs font-semibold text-ink-secondary hover:text-ink-primary hover:border-border-strong [&.is-active]:border-cyan-glow [&.is-active]:bg-cyan-glow/15 [&.is-active]:text-cyan-glow transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
          data-map-lock-follow
          aria-pressed="false"
          title="Lock camera on active vehicle"
        >
          <span>Lock Follow</span>
        </button>
        <button
          type="button"
          class="min-h-[44px] inline-flex items-center gap-1.5 rounded-xl border border-border-hairline bg-surface-2 px-3 py-2 text-xs font-semibold text-ink-secondary hover:text-ink-primary hover:border-border-strong transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
          data-map-refresh
          aria-label="Refresh map data"
          title="Refresh map telemetry"
        >
          <x-icon name="radar" :size="15" class="text-cyan-glow shrink-0" />
          <span>Refresh</span>
        </button>
      @endif
    </div>
  </div>

  <div class="d-none px-4 py-2 border-b border-cyan-glow/30 bg-cyan-glow/10 flex flex-wrap items-center justify-between gap-2 text-xs" data-map-focus-pill role="status" aria-live="polite">
    <span class="font-mono font-semibold text-cyan-glow" data-map-focus-label>Focused: —</span>
    <button
      type="button"
      class="min-h-[36px] inline-flex items-center rounded-lg border border-cyan-glow/40 bg-surface-0/80 px-2.5 py-1 text-[11px] font-semibold text-ink-primary hover:bg-surface-2 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
      data-map-exit-focus
    >
      Exit Focus
    </button>
  </div>

  <div class="relative flex-1 flex flex-col min-w-0 min-h-0">
    <div
      id="{{ $mapId }}"
      class="cockpit-map-canvas w-full {{ $heightClass }}"
      tabindex="0"
      aria-label="{{ $title }} interactive viewport"
    ></div>

    <div class="d-none absolute inset-0 z-20 flex items-center justify-center bg-canvas/80 backdrop-blur-sm p-4" data-map-loading role="status" aria-live="polite">
      <div class="fc-floating-hud inline-flex items-center gap-2.5 px-4 py-3 text-xs font-medium text-ink-primary">
        <svg class="h-4 w-4 animate-spin text-cyan-glow" viewBox="0 0 24 24" fill="none" aria-hidden="true">
          <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" />
          <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z" />
        </svg>
        <span>Updating spatial telemetry...</span>
      </div>
    </div>

    <div class="d-none absolute inset-0 z-10 flex items-center justify-center bg-canvas/75 backdrop-blur-sm p-6 pointer-events-none" data-map-empty aria-live="polite">
      <div class="fc-floating-hud max-w-sm p-5 text-center">
        <x-icon name="map" :size="24" class="text-cyan-glow mx-auto mb-2" />
        <p class="font-display text-sm font-semibold text-ink-primary" data-map-empty-title>No mapped points in this layer</p>
        <p class="mt-1 text-xs text-ink-muted" data-map-empty-body>Records with coordinates will appear automatically on this ASEAN map.</p>
      </div>
    </div>

    <div class="d-none absolute top-3 inset-x-3 z-20 rounded-xl border border-crimson-glow/50 bg-surface-0/95 px-4 py-2.5 text-xs text-ink-primary shadow-hud" data-map-error role="alert">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <span data-map-error-text>Unable to refresh telemetry data.</span>
        <button
          type="button"
          class="min-h-[44px] inline-flex items-center rounded-lg border border-crimson-glow/50 bg-crimson-glow/15 px-3 py-1.5 text-xs font-semibold text-[#FDA4AF] hover:bg-crimson-glow/25 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-crimson-glow"
          data-map-retry
        >
          Retry
        </button>
      </div>
    </div>

    <div class="d-none inline-flex items-center gap-1.5" data-tile-fallback aria-live="polite">
      <x-icon name="info" :size="14" class="shrink-0" />
      <span>Base map tiles unavailable; vector corridors &amp; pins remain active.</span>
    </div>
  </div>

  <div class="px-4 py-3 border-t border-border-hairline bg-surface-0/75 flex flex-wrap items-center justify-between gap-3">
    <div class="flex flex-wrap items-center gap-2 text-xs tabular-nums" data-map-stats>
      <span class="font-semibold text-ink-primary" data-map-mapped-summary>{{ count($initialLayer['items'] ?? []) }} mapped</span>
      <span class="text-ink-muted" data-map-unmapped-summary>
        @if (($initialLayer['unmapped_count'] ?? 0) > 0)
          · {{ $initialLayer['unmapped_count'] }} without coordinates
        @endif
      </span>
      <span class="text-ink-muted" data-map-updated-at>· Updated {{ $generatedAt }}</span>
      @if ($showTelemetryBadge)
        <span class="fc-badge fc-badge-amber" data-telemetry-status-badge role="status" aria-live="polite">
          Reconnecting Telemetry Stream...
        </span>
      @endif
    </div>

    <div class="cockpit-legend" data-map-legend aria-label="Map marker legend"></div>
  </div>
</section>

<script type="application/json" id="{{ $mapId }}-initial-payload">@json($payload)</script>
