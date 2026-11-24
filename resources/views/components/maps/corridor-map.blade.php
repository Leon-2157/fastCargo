@props([
    'mapId' => 'shipmentMap',
    'title' => 'Shipment Route & Live Position',
    'heightClass' => 'min-h-[420px] sm:min-h-[500px]',
    'showHud' => false,
    'initialStatus' => null,
])

<section {{ $attributes->merge(['class' => 'fc-glass-panel fc-spacex-frame overflow-hidden flex flex-col w-full min-w-0']) }} aria-label="{{ $title }}">
  <div class="px-4 py-3 border-b border-border-hairline bg-surface-0/70 flex flex-wrap items-center justify-between gap-2.5">
    <h2 class="font-display text-sm sm:text-base font-semibold text-ink-primary">{{ $title }}</h2>
    @if ($initialStatus)
      <x-ui.badge id="liveBookingStatusBadge" :status="$initialStatus" size="sm" dot>
        {{ str_replace('_', ' ', $initialStatus) }}
      </x-ui.badge>
    @endif
    @isset($headerActions)
      {{ $headerActions }}
    @endisset
  </div>

  <div class="relative flex-1 min-w-0">
    <div id="{{ $mapId }}" class="fc-globe-canvas w-full {{ $heightClass }}" tabindex="0" aria-label="{{ $title }}"></div>
    @isset($overlay)
      {{ $overlay }}
    @endisset
  </div>
</section>
