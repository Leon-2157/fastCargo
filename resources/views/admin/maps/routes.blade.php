@extends('layouts.dashboard')

@section('title', 'Admin Routes & Cargo Map')
@section('spatial-mode', '1')

@section('spatial-canvas')
  <x-cockpit-map
    map-id="adminRoutesMap"
    title="ASEAN Cross-Border Cargo & Hub Officer Operations"
    :payload="$mapPayload"
    :refresh-url="route('admin.maps.routes.data', [], false)"
    height-class="h-full min-h-[calc(100dvh-4rem)]"
  />
@endsection

@section('content')
  <div class="pt-36 sm:pt-28 xl:pt-20 pb-8 min-w-0">
    <header class="pointer-events-auto fc-floating-hud px-4 py-3.5 sm:px-5 flex flex-wrap items-center justify-between gap-3 max-w-4xl">
      <div class="min-w-0">
        <div class="flex flex-wrap items-center gap-2">
          <h1 class="font-display text-lg sm:text-xl font-semibold tracking-tight text-ink-primary">
            Routes &amp; Cargo Map
          </h1>
          <x-ui.badge status="live" size="xs" pulse>3D SATELLITE</x-ui.badge>
        </div>
        <p class="mt-0.5 text-xs text-ink-secondary">
          Live cross-border cargo corridors and on-duty Hub Officer station markers.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2 shrink-0">
        <x-ui.button :href="route('admin.maps.network')" variant="primary" size="sm" icon="globe">
          Network &amp; Hub Approvals
        </x-ui.button>
        <x-ui.button :href="route('admin.dashboard')" variant="secondary" size="sm" icon="dashboard">
          Back to Cockpit
        </x-ui.button>
      </div>
    </header>
  </div>
@endsection
