@props([
    'minimal' => false,
    'overlayControls' => false,
    'mapId' => 'cockpitMap',
    'title' => __('World Operations Map'),
    'payload' => [],
    'refreshUrl' => '',
    'heightClass' => 'min-h-[480px]',
])

<x-maps.cockpit-map
  :minimal="$minimal"
  :overlay-controls="$overlayControls"
  :map-id="$mapId"
  :title="$title"
  :payload="$payload"
  :refresh-url="$refreshUrl"
  :height-class="$heightClass"
  {{ $attributes }}
/>
