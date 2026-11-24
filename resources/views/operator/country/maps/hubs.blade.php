@extends('layouts.dashboard')

@section('title', 'Country Hubs & PJH Management')
@section('spatial-mode', '1')

@section('spatial-canvas')
  <x-cockpit-map
    map-id="countryHubsMap"
    title="{{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }} Hub Coverage & PJH Officer Positions"
    :payload="$mapPayload"
    :refresh-url="route('operator.country.maps.hubs.data', [], false)"
    height-class="h-full min-h-[360px]"
  />
@endsection

@section('content')
  <div class="pt-36 sm:pt-28 xl:pt-20 pb-14 space-y-5 min-w-0">
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-4 items-start min-w-0">
      <div class="xl:col-span-7 flex flex-col gap-4 min-w-0">
        <header class="pointer-events-auto fc-floating-hud px-4 py-3.5 sm:px-5 flex flex-wrap items-center justify-between gap-3">
          <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
              <h1 class="font-display text-lg sm:text-xl font-semibold tracking-tight text-ink-primary">
                {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }} Hubs &amp; PJH Officer Network
              </h1>
            </div>
            <p class="mt-0.5 text-xs text-ink-secondary">
              Monitor hub status &amp; radius, propose new stations via the map, and nominate PJH officers for Admin approval.
            </p>
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <x-ui.button :href="route('operator.country.maps.routes')" variant="primary" size="sm" icon="route">
              Routes &amp; Cargo Map
            </x-ui.button>
            <x-ui.button :href="route('operator.country.dashboard')" variant="secondary" size="sm" icon="dashboard">
              Country Overview
            </x-ui.button>
          </div>
        </header>

        <div class="h-[240px] sm:h-[300px] xl:hidden pointer-events-none" aria-hidden="true"></div>
      </div>

      <aside class="xl:col-span-5 pointer-events-auto space-y-3 min-w-0" aria-label="Hub network counters">
        <div class="grid grid-cols-2 gap-3 min-w-0">
          <x-ui.kpi
            label="Registered Hubs"
            :value="$hubs->count()"
            icon="globe"
            tone="cyan"
            href="#hub-directory-panel"
            class="bg-surface-1/85 backdrop-blur-xl"
          />
          <x-ui.kpi
            label="Active Gateways"
            :value="$gateways->count()"
            icon="ship"
            tone="indigo"
            class="bg-surface-1/85 backdrop-blur-xl"
          />
          <x-ui.kpi
            label="PJH Officers"
            :value="$pjhOperators->count()"
            icon="users"
            tone="emerald"
            href="#pjh-roster-panel"
            class="bg-surface-1/85 backdrop-blur-xl"
          />
          <x-ui.kpi
            label="PJH Nominations"
            :value="$proposedPjhs->count()"
            icon="plus"
            tone="amber"
            href="#propose-pjh-panel"
            class="bg-surface-1/85 backdrop-blur-xl"
          />
        </div>
      </aside>
    </div>

    @if($errors->any())
      <div class="pointer-events-auto">
        <x-ui.alert type="danger" title="Please fix the highlighted fields:">
          <ul class="list-disc pl-4 space-y-0.5 text-xs">
            @foreach($errors->all() as $error)
              <li>{{ $error }}</li>
            @endforeach
          </ul>
        </x-ui.alert>
      </div>
    @endif

    <div class="pointer-events-auto grid grid-cols-1 lg:grid-cols-12 gap-5 items-start min-w-0">
      <div class="lg:col-span-7 min-w-0">
        @include('operator.country.maps.partials.propose-hub-card')
      </div>
      <div class="lg:col-span-5 min-w-0">
        @include('operator.country.maps.partials.propose-pjh-card')
      </div>
    </div>

    <div class="pointer-events-auto space-y-5 min-w-0">
      @include('operator.country.maps.partials.hub-directory-table')
      @include('operator.country.maps.partials.pjh-roster-table')
    </div>
  </div>
@endsection
