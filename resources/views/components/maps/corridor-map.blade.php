@props([
    'mapId' => 'shipmentMap',
    'title' => __('Shipment Route & Live Position'),
    'heightClass' => 'min-h-[420px] sm:min-h-[500px]',
    'showHud' => false,
    'initialStatus' => null,
])

<section
  {{ $attributes->merge(['class' => 'fc-glass-panel overflow-hidden flex flex-col w-full min-w-0']) }}
  data-corridor-map-root="{{ $mapId }}"
  aria-label="{{ $title }}"
>
  <div class="px-4 py-3 border-b border-border-hairline bg-surface-0/70 flex flex-wrap items-center justify-between gap-2.5" data-map-header>
    <h2 class="font-display text-sm sm:text-base font-semibold text-ink-primary truncate min-w-0">{{ $title }}</h2>
    @if ($initialStatus || isset($headerActions))
      <div class="flex flex-wrap items-center gap-2 shrink-0" data-map-controls>
        @if ($initialStatus)
          <x-ui.badge id="liveBookingStatusBadge" :status="$initialStatus" size="sm" dot>
            {{ __(str_replace('_', ' ', (string) $initialStatus)) }}
          </x-ui.badge>
        @endif
        @isset($headerActions)
          {{ $headerActions }}
        @endisset
      </div>
    @endif
  </div>

  <div class="relative flex-1 min-w-0">
    <div id="{{ $mapId }}" class="fc-globe-canvas w-full {{ $heightClass }}" tabindex="0" aria-label="{{ $title }}"></div>
    @isset($overlay)
      {{ $overlay }}
    @endisset
  </div>
</section>
