@props([
    'id' => 'mapPicker',
    'latInputId',
    'lngInputId',
    'radiusInputId' => null,
    'jurisdictionCountry' => null,
    'preserveCoordinateInput' => false,
    'centerLat' => -6.2088,
    'centerLng' => 106.8456,
    'centerZoom' => 6,
    'heightClass' => 'min-h-[320px]',
    'label' => null,
    'hint' => __('Click or drag the pin on the map to set coordinates.'),
])

<div {{ $attributes->merge(['class' => 'space-y-2 min-w-0']) }}>
  @if ($label)
    <div class="flex flex-wrap items-center justify-between gap-2">
      <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-ink-secondary">
        <x-icon name="crosshair" :size="15" class="text-cyan-glow shrink-0" />
        <span>{{ $label }}</span>
      </span>
    </div>
  @endif

  <div class="rounded-xl overflow-hidden border border-border-hairline bg-canvas shadow-hud">
    <div
      id="{{ $id }}"
      class="fc-globe-canvas w-full {{ $heightClass }}"
      data-map-picker="true"
      data-lat-input="{{ $latInputId }}"
      data-lng-input="{{ $lngInputId }}"
      @if ($radiusInputId) data-radius-input="{{ $radiusInputId }}" @endif
      data-jurisdiction-country="{{ $jurisdictionCountry }}"
      @if ($preserveCoordinateInput) data-preserve-coordinate-input="true" @endif
      data-center-lat="{{ $centerLat }}"
      data-center-lng="{{ $centerLng }}"
      data-center-zoom="{{ $centerZoom }}"
      tabindex="0"
      aria-label="{{ $label ?? __('Interactive coordinate picker map') }}"
    ></div>
  </div>

  @if ($hint)
    <p class="flex items-center gap-1.5 text-xs text-ink-muted">
      <x-icon name="info" :size="14" class="text-cyan-glow shrink-0" />
      <span>{{ $hint }}</span>
    </p>
  @endif
</div>
