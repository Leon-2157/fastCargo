@props([
    'mapId' => 'shipmentMap',
    'title' => 'Live Corridor Telemetry',
    'heightClass' => 'min-h-[420px] sm:min-h-[500px]',
    'showHud' => true,
    'initialStatus' => null,
])

@php
  $statusLabel = $initialStatus ? str_replace('_', ' ', (string) $initialStatus) : 'LIVE CORRIDOR';
@endphp

<section
  {{ $attributes->merge(['class' => 'fc-glass-panel fc-spacex-frame overflow-hidden flex flex-col w-full min-w-0']) }}
  aria-label="{{ $title }}"
>
  <span class="fc-corner-tl" aria-hidden="true"></span>
  <span class="fc-corner-tr" aria-hidden="true"></span>
  <span class="fc-corner-bl" aria-hidden="true"></span>
  <span class="fc-corner-br" aria-hidden="true"></span>

  <div class="px-4 py-3 border-b border-border-hairline bg-surface-0/70 flex flex-wrap items-center justify-between gap-2.5">
    <div class="flex items-center gap-2 min-w-0">
      <x-icon name="radar" :size="17" class="text-cyan-glow shrink-0" />
      <h2 class="font-display text-sm sm:text-base font-semibold text-ink-primary truncate">{{ $title }}</h2>
    </div>

    <div class="flex flex-wrap items-center gap-2">
      <button
        type="button"
        class="min-h-[36px] inline-flex items-center rounded-lg border border-border-hairline bg-surface-2 px-2.5 py-1 text-xs font-semibold text-ink-secondary hover:text-ink-primary [&.is-active]:border-cyan-glow [&.is-active]:bg-cyan-glow/15 [&.is-active]:text-cyan-glow transition cursor-pointer"
        data-corridor-lock-follow="{{ $mapId }}"
        aria-pressed="false"
      >
        Lock Follow
      </button>
      <button
        type="button"
        class="min-h-[36px] inline-flex items-center rounded-lg border border-border-hairline bg-surface-2 px-2.5 py-1 text-xs font-semibold text-ink-secondary hover:text-ink-primary transition cursor-pointer"
        data-corridor-fit-route="{{ $mapId }}"
      >
        Fit Full Route
      </button>
      <x-ui.badge tone="emerald" size="xs" dot pulse>SAT-LINK // ONLINE</x-ui.badge>
      <x-ui.badge id="liveBookingStatusBadge" :status="$initialStatus" size="sm" dot>
        {{ $statusLabel }}
      </x-ui.badge>

      @isset($headerActions)
        {{ $headerActions }}
      @endisset
    </div>
  </div>

  <div class="relative flex-1 flex flex-col min-w-0">
    <div class="relative flex-1 flex flex-col min-w-0">
      <div
        id="{{ $mapId }}"
        class="fc-globe-canvas w-full {{ $heightClass }}"
        tabindex="0"
        aria-label="{{ $title }} interactive 3D corridor map"
      ></div>

      <div class="pointer-events-none absolute inset-3 z-10" aria-hidden="true">
        <span class="fc-corner-tl"></span>
        <span class="fc-corner-tr"></span>
        <span class="fc-corner-bl"></span>
        <span class="fc-corner-br"></span>
      </div>
    </div>

    <aside
      id="liveTelemetryHud"
      aria-label="Live telemetry readout"
      class="ais-live-telemetry-hud fc-spacex-frame max-sm:!static max-sm:!w-full max-sm:!rounded-none max-sm:!border-x-0 max-sm:!border-b-0 {{ $showHud ? '' : 'd-none' }}"
    >
      <div class="ais-hud-header">
        <h3 class="ais-hud-title flex items-center gap-1.5" id="aisHudTitle">
          <x-icon name="ship" :size="14" class="text-cyan-glow shrink-0" />
          <span>Live Telemetry</span>
        </h3>
        <span class="ais-live-pill">
          <span class="ais-live-dot" aria-hidden="true"></span>
          <span>LIVE PASSAGE</span>
        </span>
      </div>

      <div class="ais-hud-row">
        <span class="ais-hud-label">Corridor Speed:</span>
        <span class="ais-hud-value font-mono" id="aisHudSpeed">—</span>
      </div>
      <div class="ais-hud-row">
        <span class="ais-hud-label">True Heading:</span>
        <span class="ais-hud-value font-mono" id="aisHudHeading">—</span>
      </div>
      <div class="ais-hud-row">
        <span class="ais-hud-label">Coordinates:</span>
        <span class="ais-hud-value font-mono text-[11px]" id="aisHudCoords">Awaiting GPS...</span>
      </div>

      <div class="mt-2.5 space-y-1.5">
        <div class="ais-hud-progress-bar-bg">
          <div class="ais-hud-progress-bar-fill" id="aisHudProgressBar" style="width: 0%;"></div>
        </div>
        <div class="flex items-center justify-between gap-2 text-[11px] font-mono tabular-nums text-ink-muted">
          <span id="aisHudProgress">0% Completed</span>
          <span id="aisHudRemaining" class="truncate text-right">Awaiting Dispatch</span>
        </div>
      </div>
    </aside>

    @isset($overlay)
      {{ $overlay }}
    @endisset
  </div>
</section>
