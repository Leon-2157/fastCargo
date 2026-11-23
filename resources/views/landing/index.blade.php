@extends('layouts.landing')

@section('title', __('landing.title'))
@section('body-class', 'h-dvh overflow-hidden')
@section('hide-footer', '1')

@section('content')
@php
  $customerPortalUrl = rtrim((string) config('app.portal_urls.customer', 'http://customer.fastcargo.local:8080'), '/');
  $aseanGateways = $aseanGateways ?? [];
  $globeCorridors = $globeCorridors ?? [];
  $gatewayCountryCodes = collect($aseanGateways)->pluck('country')->filter()->unique()->values();
@endphp

{{-- Ambient Non-Interactive 3D Earth Globe & Deep Space Parallax Starfield Backdrop --}}
<div class="pointer-events-none fixed inset-0 top-[68px] z-0 overflow-hidden" aria-hidden="true">
  <div
    id="landingGlobeMap"
    data-landing-globe
    data-hubs='@json($aseanGateways, JSON_HEX_APOS)'
    data-corridors='@json($globeCorridors, JSON_HEX_APOS)'
    class="fc-globe-canvas h-full w-full"
  ></div>
  <div class="absolute inset-0 bg-gradient-to-b from-canvas/45 via-canvas/25 to-canvas/65 lg:bg-gradient-to-r lg:from-canvas/70 lg:via-canvas/25 lg:to-canvas/45"></div>
</div>

{{-- Floating Right-Edge Slide Navigation HUD (Up/Down Arrows + Slide Indicators) --}}
<aside
  aria-label="Slide deck navigation"
  class="fc-glass-panel fc-spacex-frame fixed right-3 sm:right-6 top-1/2 -translate-y-1/2 z-30 flex flex-col items-center gap-2.5 rounded-xl p-2"
>
  <span class="fc-corner-tl" aria-hidden="true"></span>
  <span class="fc-corner-tr" aria-hidden="true"></span>
  <span class="fc-corner-bl" aria-hidden="true"></span>
  <span class="fc-corner-br" aria-hidden="true"></span>
  <button
    type="button"
    data-slide-prev
    aria-label="Previous slide"
    title="Previous slide (Up Arrow)"
    class="min-h-[40px] min-w-[40px] inline-flex items-center justify-center rounded-xl border border-border-hairline bg-surface-2/90 text-ink-primary hover:border-cyan-glow hover:text-cyan-glow disabled:opacity-35 disabled:pointer-events-none transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
  >
    <x-icon name="chevron-right" :size="18" class="-rotate-90" />
  </button>

  <div class="flex flex-col items-center gap-2 py-1" role="tablist" aria-label="Landing slides">
    <button type="button" data-slide-dot="0" aria-label="Slide 1: Cockpit & Cargo Tracker" class="h-2.5 w-2.5 rounded-full bg-cyan-glow shadow-glow-cyan transition-all cursor-pointer"></button>
    <button type="button" data-slide-dot="1" aria-label="Slide 2: ASEAN Multi-Modal Grid" class="h-2.5 w-2.5 rounded-full bg-ink-muted/40 hover:bg-ink-secondary transition-all cursor-pointer"></button>
    <button type="button" data-slide-dot="2" aria-label="Slide 3: Hub Operator Application" class="h-2.5 w-2.5 rounded-full bg-ink-muted/40 hover:bg-ink-secondary transition-all cursor-pointer"></button>
  </div>

  <div id="landingSlideCounter" class="font-mono text-[10px] font-semibold tracking-wider text-cyan-glow tabular-nums">01/03</div>

  <button
    type="button"
    data-slide-next
    aria-label="Next slide"
    title="Next slide (Down Arrow)"
    class="min-h-[40px] min-w-[40px] inline-flex items-center justify-center rounded-xl border border-border-hairline bg-surface-2/90 text-ink-primary hover:border-cyan-glow hover:text-cyan-glow disabled:opacity-35 disabled:pointer-events-none transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
  >
    <x-icon name="chevron-down" :size="18" />
  </button>
</aside>

{{-- Full-Screen 3-Slide Snap Deck --}}
<div id="landingDeck" class="fc-landing-deck relative z-10 pr-12 sm:pr-16">
  {{-- SLIDE 1: Hero & Instant Public Cargo Tracker --}}
  <section class="fc-landing-slide flex items-center" id="top" data-landing-slide="0" aria-labelledby="hero-title">
    <div class="mx-auto w-full max-w-7xl px-4 sm:px-6 lg:px-8">
      <div class="grid grid-cols-1 items-center gap-6 lg:grid-cols-12">
        <div class="space-y-5 lg:col-span-7">
          <button type="button" data-slide-goto="1" class="inline-flex min-h-[40px] items-center gap-2 rounded-full border border-border-strong bg-surface-0/85 px-3.5 py-1.5 text-xs font-medium text-cyan-glow backdrop-blur-md hover:bg-surface-2 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow">
            <span class="h-2 w-2 rounded-full bg-emerald-glow ais-live-dot" aria-hidden="true"></span>
            <span>{{ __('landing.live_network_badge') }}</span>
            <span aria-hidden="true">&rarr;</span>
          </button>

          <div class="space-y-3 drop-shadow-[0_4px_24px_rgba(2,4,10,0.9)]">
            <h1 id="hero-title" class="font-display text-3xl font-bold tracking-tight text-ink-primary sm:text-5xl lg:text-[3.15rem] lg:leading-[1.08]">
              {{ __('landing.hero_title') }}
            </h1>
            <p class="max-w-2xl text-sm leading-relaxed text-ink-secondary sm:text-base">
              {{ __('landing.hero_subtitle') }}
            </p>
          </div>

          <div id="track" class="fc-glass-panel fc-spacex-frame rounded-xl p-4 sm:p-5">
            <span class="fc-corner-tl" aria-hidden="true"></span>
            <span class="fc-corner-tr" aria-hidden="true"></span>
            <span class="fc-corner-bl" aria-hidden="true"></span>
            <span class="fc-corner-br" aria-hidden="true"></span>
            <form id="trackForm" action="" method="GET" class="space-y-3">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <label for="trackingInput" class="fc-micro-label text-cyan-glow">
                  {{ __('landing.tracker_eyebrow') }}
                </label>
              </div>

              <div class="flex flex-col gap-2.5 sm:flex-row">
                <input type="text" id="trackingInput" name="resi" class="fc-input min-h-[44px] flex-1 font-mono text-sm" placeholder="{{ __('landing.tracker_placeholder') }}" autocomplete="off" required>
                <x-ui.button type="submit" variant="primary" size="md" icon="search" class="w-full sm:w-auto shrink-0">{{ __('landing.track_btn') }}</x-ui.button>
              </div>
            </form>
          </div>

          <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
            <x-ui.button variant="primary" size="lg" href="{{ $customerPortalUrl }}/register" class="w-full sm:w-auto">{{ __('landing.start_shipping') }}</x-ui.button>
            <button type="button" data-slide-goto="2" class="fc-btn fc-btn-secondary min-h-[46px] px-5 text-sm font-semibold w-full sm:w-auto cursor-pointer">
              <x-icon name="plus" :size="16" />
              <span>{{ __('landing.apply_operator') }}</span>
            </button>
          </div>

          <ul class="flex flex-wrap items-center gap-x-5 gap-y-2 text-xs font-medium text-ink-secondary" role="list">
            <li class="inline-flex items-center gap-1.5"><x-icon name="check" :size="15" class="text-emerald-glow" /><span>{{ __('landing.pill_escrow') }}</span></li>
            <li class="inline-flex items-center gap-1.5"><x-icon name="radar" :size="15" class="text-cyan-glow" /><span>{{ __('landing.pill_telemetry') }}</span></li>
            <li class="inline-flex items-center gap-1.5"><x-icon name="sparkle" :size="15" class="text-indigo-glow" /><span>{{ __('landing.pill_ai') }}</span></li>
            <li class="inline-flex items-center gap-1.5"><x-icon name="shield" :size="15" class="text-amber-glow" /><span>{{ __('landing.pill_qris') }}</span></li>
          </ul>
        </div>

        <aside class="lg:col-span-5" aria-label="ASEAN 3D Globe Telemetry Legend">
          <div class="fc-glass-panel fc-spacex-frame rounded-xl p-4 sm:p-5 space-y-4">
            <span class="fc-corner-tl" aria-hidden="true"></span>
            <span class="fc-corner-tr" aria-hidden="true"></span>
            <span class="fc-corner-bl" aria-hidden="true"></span>
            <span class="fc-corner-br" aria-hidden="true"></span>
            <div class="flex items-center justify-between gap-2 border-b border-border-subtle pb-3">
              <div class="flex items-center gap-2">
                <x-icon name="globe" :size="18" class="text-cyan-glow" />
                <h2 class="font-display text-sm font-semibold text-ink-primary">{{ __('landing.globe_card_title') }}</h2>
              </div>
              <x-ui.badge tone="emerald" size="xs" dot pulse>{{ __('landing.network_online') }}</x-ui.badge>
            </div>

            <div class="grid grid-cols-3 gap-2.5 text-center">
              <div class="fc-surface-elevated p-2.5">
                <div class="font-mono text-lg font-bold text-cyan-glow tabular-nums">{{ count($aseanGateways) }}</div>
                <div class="text-[11px] text-ink-muted">{{ __('landing.asean_nations') }}</div>
              </div>
              <div class="fc-surface-elevated p-2.5">
                <div class="font-mono text-lg font-bold text-indigo-glow tabular-nums">3</div>
                <div class="text-[11px] text-ink-muted">{{ __('landing.cargo_modes') }}</div>
              </div>
              <div class="fc-surface-elevated p-2.5">
                <div class="font-mono text-lg font-bold text-emerald-glow tabular-nums">QRIS</div>
                <div class="text-[11px] text-ink-muted">{{ __('landing.escrow_ready') }}</div>
              </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-ink-secondary">
              <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-cyan-glow" aria-hidden="true"></span>{{ __('landing.sea_corridor') }}</span>
              <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-indigo-glow" aria-hidden="true"></span>{{ __('landing.air_express') }}</span>
              <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-amber-glow" aria-hidden="true"></span>{{ __('landing.road_fleet') }}</span>
            </div>
          </div>
        </aside>
      </div>
    </div>
  </section>

  {{-- SLIDE 2: Multi-Modal Corridors & 10 ASEAN Hub Gateways --}}
  <section class="fc-landing-slide flex items-center" id="services" data-landing-slide="1" aria-labelledby="services-title">
    <div class="mx-auto w-full max-w-7xl px-4 sm:px-6 lg:px-8 space-y-5">
      <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
        <div class="space-y-1.5 max-w-2xl drop-shadow-[0_4px_20px_rgba(2,4,10,0.9)]">
          <x-ui.badge tone="cyan" size="sm" dot>{{ __('landing.network_grid') }}</x-ui.badge>
          <h2 id="services-title" class="font-display text-2xl font-bold tracking-tight text-ink-primary sm:text-3xl">
            {{ __('landing.corridors_title') }}
          </h2>
          <p class="text-xs sm:text-sm text-ink-secondary">
            {{ __('landing.corridors_subtitle') }}
          </p>
        </div>
        <x-ui.badge tone="indigo" size="sm">{{ __('landing.hub_spoke_badge') }}</x-ui.badge>
      </div>

      <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
        <x-ui.card icon="ship" :title="__('landing.ocean_title')" :subtitle="__('landing.ocean_sub')" interactive>
          <p class="text-xs sm:text-sm leading-relaxed text-ink-secondary">
            {{ __('landing.ocean_desc') }}
          </p>
        </x-ui.card>

        <x-ui.card icon="plane" :title="__('landing.air_title')" :subtitle="__('landing.air_sub')" interactive>
          <p class="text-xs sm:text-sm leading-relaxed text-ink-secondary">
            {{ __('landing.air_desc') }}
          </p>
        </x-ui.card>

        <x-ui.card icon="truck" :title="__('landing.road_title')" :subtitle="__('landing.road_sub')" interactive>
          <p class="text-xs sm:text-sm leading-relaxed text-ink-secondary">
            {{ __('landing.road_desc') }}
          </p>
        </x-ui.card>
      </div>

      <div class="fc-glass-panel fc-spacex-frame rounded-xl p-4 sm:p-5">
        <span class="fc-corner-tl" aria-hidden="true"></span>
        <span class="fc-corner-tr" aria-hidden="true"></span>
        <span class="fc-corner-bl" aria-hidden="true"></span>
        <span class="fc-corner-br" aria-hidden="true"></span>
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
          <h3 class="font-display text-xs sm:text-sm font-semibold uppercase tracking-wider text-ink-primary">{{ __('landing.gateways_heading', ['count' => count($aseanGateways)]) }}</h3>
          <span class="font-mono text-xs text-ink-muted">{{ $gatewayCountryCodes->implode(' · ') ?: 'ASEAN' }}</span>
        </div>
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 md:grid-cols-5">
          @foreach($aseanGateways as $gw)
            <div class="fc-surface-elevated p-2.5 space-y-0.5 min-w-0">
              <div class="flex items-center justify-between gap-1">
                <span class="font-mono text-xs font-bold text-cyan-glow">{{ $gw['code'] }}</span>
                <span class="font-mono text-[10px] text-ink-muted">{{ $gw['country'] }}</span>
              </div>
              <div class="text-xs font-semibold text-ink-primary truncate">{{ $gw['city'] }}</div>
              <div class="text-[11px] text-ink-muted truncate">{{ $gw['hub'] }}</div>
              <div class="font-mono text-[10px] text-emerald-glow">{{ $gw['modes'] }}</div>
            </div>
          @endforeach
        </div>
      </div>
    </div>
  </section>

  {{-- SLIDE 3: Apply to Become a FastCargo Hub Operator --}}
  <section class="fc-landing-slide flex flex-col justify-between py-6" id="operator-apply" data-landing-slide="2" aria-labelledby="operator-apply-title">
    <div class="my-auto mx-auto w-full max-w-3xl px-4 sm:px-6 lg:px-8">
      <div class="fc-glass-panel fc-spacex-frame rounded-xl p-5 sm:p-7">
        <span class="fc-corner-tl" aria-hidden="true"></span>
        <span class="fc-corner-tr" aria-hidden="true"></span>
        <span class="fc-corner-bl" aria-hidden="true"></span>
        <span class="fc-corner-br" aria-hidden="true"></span>
        <div class="mb-4 space-y-1.5 text-center">
          <x-ui.badge tone="amber" size="sm" dot>{{ __('landing.operator_network') }}</x-ui.badge>
          <h2 id="operator-apply-title" class="font-display text-xl font-bold text-ink-primary sm:text-2xl">{{ __('landing.operator_apply_title') }}</h2>
          <p class="mx-auto max-w-xl text-xs sm:text-sm text-ink-secondary">{{ __('landing.operator_apply_desc') }}</p>
        </div>

        @if(session('success'))
          <x-ui.alert type="success" class="mb-4">{{ session('success') }}</x-ui.alert>
        @endif

        @if($errors->any())
          <x-ui.alert type="danger" title="Please check the highlighted fields" class="mb-4">
            <ul class="list-disc pl-4 space-y-1">
              @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
              @endforeach
            </ul>
          </x-ui.alert>
        @endif

        <form action="{{ route('operator.apply', [], false) }}" method="POST" class="space-y-3.5">
          @csrf
          <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
            <x-ui.input id="operator_name" name="name" label="Full Name (PIC)" :value="old('name')" :error="$errors->first('name')" placeholder="Station Manager name" autocomplete="name" required />
            <x-ui.input id="operator_email" name="email" type="email" label="Business Email Address" :value="old('email')" :error="$errors->first('email')" placeholder="ops@station-example.org" autocomplete="email" required />
            <x-ui.input id="operator_phone" name="phone" label="Direct Phone / WhatsApp Number" :value="old('phone')" :error="$errors->first('phone')" placeholder="+628123456789" autocomplete="tel" required />
            <x-ui.input id="operator_hub_name" name="hub_name" label="Hub / Organization Name" :value="old('hub_name')" :error="$errors->first('hub_name')" placeholder="PT Nusantara Logistik Hub" autocomplete="organization" required />
          </div>
          <x-ui.input id="operator_city" name="city" label="Operating City & Country" :value="old('city')" :error="$errors->first('city')" placeholder="Batam / Riau Islands, Indonesia" autocomplete="address-level2" required />

          <div class="pt-1 space-y-1.5 text-center">
            <x-ui.button type="submit" variant="primary" size="lg" class="w-full">{{ __('landing.submit_application') }}</x-ui.button>
            <p class="text-[11px] text-ink-muted">{{ __('landing.approval_note') }}</p>
          </div>
        </form>
      </div>
    </div>

    <div class="mx-auto flex w-full max-w-7xl items-center justify-between gap-3 px-4 pt-3 text-[11px] text-ink-muted sm:px-6 lg:px-8">
      <span>© 2026 FastCargo Enterprise. ASEAN Freight &amp; Multi-Modal Logistics Operating System.</span>
      <button type="button" data-slide-goto="0" class="text-cyan-glow hover:underline cursor-pointer">{{ __('landing.back_to_slide_1') }} &uarr;</button>
    </div>
  </section>
</div>
@endsection

@push('scripts')
  @include('landing.partials.deck-script')
@endpush
