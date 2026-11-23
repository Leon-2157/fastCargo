<x-maps.corridor-map
  mapId="shipmentMap"
  :title="__('tracking.live_corridor_title')"
  heightClass="min-h-[420px] sm:min-h-[480px]"
  :showHud="$isSailingStatus || ! empty($liveSnapshot['live'])"
  :initialStatus="$booking->cargo_status"
>
  <x-slot:headerActions>
    <x-ui.badge tone="slate" size="xs">{{ __('tracking.hub_masked_badge') }}</x-ui.badge>
  </x-slot:headerActions>
</x-maps.corridor-map>
