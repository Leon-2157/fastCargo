@extends('layouts.dashboard')

@section('title', 'Network Hierarchy & Hub Approvals')
@section('spatial-mode', '1')

@php
  $countryCodes = collect($countryOperators)->pluck('country_code')
    ->merge(collect($allHubs)->pluck('country_code'))
    ->map(fn ($c) => strtoupper((string) $c))
    ->filter()
    ->unique()
    ->sort()
    ->values();

  $approvedByCountry = collect($allHubs)
    ->where('approval_status', 'APPROVED')
    ->groupBy(fn ($p) => strtoupper((string) $p->country_code));
@endphp

@section('spatial-canvas')
  <div class="sticky top-16 h-[560px] lg:h-[calc(100dvh-4rem)] w-full">
    <x-cockpit-map
      map-id="adminNetworkMap"
      :title="$selectedCountry ? 'Network Drill-Down: ' . $selectedCountry : 'Country Operators (ON), Hubs & PJH Network'"
      :payload="$mapPayload"
      :refresh-url="route('admin.maps.network.data', $selectedCountry ? ['country' => $selectedCountry] : [], false)"
      height-class="h-full min-h-[440px]"
    />
  </div>
@endsection

@section('content')
  <div class="pt-36 sm:pt-28 xl:pt-20 pb-10 space-y-5 min-w-0">
    <header class="pointer-events-auto fc-floating-hud px-4 py-3.5 sm:px-5 flex flex-wrap items-center justify-between gap-3">
      <div class="min-w-0">
        <div class="flex flex-wrap items-center gap-2">
          <h1 class="font-display text-lg sm:text-xl font-semibold tracking-tight text-ink-primary">
            Hubs &amp; Operator Network
          </h1>
          @if($selectedCountry)
            <x-ui.badge tone="cyan" size="xs" class="font-mono">{{ $selectedCountry }}</x-ui.badge>
          @endif
        </div>
        <p class="mt-0.5 text-xs text-ink-secondary">
          Country Operators (ON) &rarr; Hub Hierarchy &amp; PJH Officer drill-down{{ $selectedCountry ? " · Focused on {$selectedCountry}" : '' }}.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2 shrink-0">
        <form method="GET" action="{{ route('admin.maps.network') }}" class="flex flex-wrap items-center gap-2">
          <label for="networkCountryFilter" class="sr-only">Filter network by country</label>
          <select
            id="networkCountryFilter"
            name="country"
            class="fc-select min-h-[44px] w-auto min-w-[160px] text-xs"
            aria-label="Filter network by country"
            onchange="this.form.submit()"
          >
            <option value="">All Countries ({{ $countryCodes->count() }})</option>
            @foreach($countryCodes as $cc)
              <option value="{{ $cc }}" @selected($selectedCountry === $cc)>{{ $cc }}</option>
            @endforeach
          </select>
          @if($selectedCountry)
            <x-ui.button :href="route('admin.maps.network')" variant="secondary" size="sm">Reset</x-ui.button>
          @endif
        </form>

        <x-ui.button :href="route('admin.maps.routes')" variant="primary" size="sm" icon="route">
          Routes &amp; Cargo Map
        </x-ui.button>
      </div>
    </header>

    <div class="h-[260px] sm:h-[340px] pointer-events-none" aria-hidden="true"></div>

    <div class="pointer-events-auto space-y-5 min-w-0">
      @include('admin.maps.partials.pending-hubs')
      @include('admin.maps.partials.country-operators')
      @include('admin.maps.partials.hub-directory')
    </div>
  </div>
@endsection
