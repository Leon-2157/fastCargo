@props([
    'mapId' => 'cockpitMap',
    'title' => 'ASEAN Operations Map',
    'payload' => [],
    'refreshUrl' => '',
    'heightClass' => 'min-h-[480px]',
])

<x-maps.cockpit-map
  :map-id="$mapId"
  :title="$title"
  :payload="$payload"
  :refresh-url="$refreshUrl"
  :height-class="$heightClass"
  {{ $attributes }}
/>
