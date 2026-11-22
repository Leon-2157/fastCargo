<x-maps.corridor-map
  mapId="shipmentMap"
  title="Live Corridor Position & Telemetry"
  heightClass="min-h-[420px] sm:min-h-[480px]"
  :showHud="$isSailingStatus || ! empty($liveSnapshot['live'])"
  :initialStatus="$booking->cargo_status"
>
  <x-slot:headerActions>
    <x-ui.badge tone="slate" size="xs">Hub-Masked Satellite View</x-ui.badge>
  </x-slot:headerActions>
</x-maps.corridor-map>
