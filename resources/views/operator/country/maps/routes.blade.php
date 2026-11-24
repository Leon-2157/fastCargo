@extends('layouts.dashboard')

@section('title', 'Country Routes & Cargo Map')
@section('spatial-mode', '1')

@section('spatial-canvas')
  <x-cockpit-map
    map-id="countryRoutesMap"
    title="{{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }} Corridor & Fallback Cargo Map"
    :payload="$mapPayload"
    :refresh-url="route('operator.country.maps.routes.data', [], false)"
    height-class="h-full min-h-[360px]"
  />
@endsection

@section('content')
  @php
    $cargoCount = count($mapPayload['layers']['cargo']['items'] ?? []);
    $fallbackCount = count($mapPayload['layers']['fallback']['items'] ?? []);
  @endphp

  <div class="pt-36 sm:pt-28 xl:pt-20 pb-14 min-w-0">
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-4 items-start min-w-0">
      <div class="xl:col-span-8 flex flex-col gap-4 min-w-0">
        <header class="pointer-events-auto fc-floating-hud px-4 py-3.5 sm:px-5 flex flex-wrap items-center justify-between gap-3">
          <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
              <h1 class="font-display text-lg sm:text-xl font-semibold tracking-tight text-ink-primary">
                {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }} Routes &amp; Cargo Operations
              </h1>
              <x-ui.badge status="country_operator" size="xs" dot>LIVE CORRIDORS</x-ui.badge>
            </div>
            <p class="mt-0.5 text-xs text-ink-secondary">
              Domestic, export, and import shipments touching {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }} hubs, plus empty-hub fallback assignments.
            </p>
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <x-ui.button :href="route('operator.country.maps.hubs')" variant="primary" size="sm" icon="globe">
              Hubs &amp; PJH Map
            </x-ui.button>
            <x-ui.button :href="route('operator.country.fallback.index')" variant="secondary" size="sm" icon="clipboard">
              Fallback Queue
            </x-ui.button>
          </div>
        </header>

        <div class="h-[260px] sm:h-[320px] xl:hidden pointer-events-none" aria-hidden="true"></div>
      </div>

      <aside class="xl:col-span-4 pointer-events-auto space-y-3 min-w-0" aria-label="Route layer telemetry summary">
        <div class="grid grid-cols-2 gap-3 min-w-0">
          <x-ui.kpi
            label="Country Cargo"
            :value="$cargoCount"
            icon="route"
            tone="cyan"
            :href="route('operator.country.bookings.index')"
            class="bg-surface-1/85 backdrop-blur-xl"
          />
          <x-ui.kpi
            label="Fallback Legs"
            :value="$fallbackCount"
            icon="alert"
            tone="amber"
            :href="route('operator.country.fallback.index')"
            class="bg-surface-1/85 backdrop-blur-xl"
          />
        </div>
      </aside>
    </div>
  </div>
@endsection
