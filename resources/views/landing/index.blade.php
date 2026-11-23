@extends('layouts.landing')

@section('title', 'FastCargo — ASEAN Cross-Border Freight & Logistics Operating System')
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
            <span>Live Network: 10 ASEAN Countries Multi-Modal Coverage</span>
            <span aria-hidden="true">&rarr;</span>
          </button>

          <div class="space-y-3 drop-shadow-[0_4px_24px_rgba(2,4,10,0.9)]">
            <h1 id="hero-title" class="font-display text-3xl font-bold tracking-tight text-ink-primary sm:text-5xl lg:text-[3.15rem] lg:leading-[1.08]">
              Unified ASEAN Freight Operations from One Cockpit.
            </h1>
            <p class="max-w-2xl text-sm leading-relaxed text-ink-secondary sm:text-base">
              FastCargo coordinates sea vessels, cargo airliners, and cross-border road fleets across Indonesia, Singapore, Malaysia, and the greater ASEAN corridor with automated customs clearance and escrow settlement.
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
                  TELEMETRY // INSTANT CARGO TRACKER
                </label>
                @if(!empty($demoTrackingNumber))
                  <button type="button" data-demo-track="{{ $demoTrackingNumber }}" class="min-h-[34px] inline-flex items-center gap-1.5 rounded-full border border-cyan-glow/40 bg-cyan-glow/10 px-3 py-1 text-xs font-mono font-medium text-cyan-glow hover:bg-cyan-glow/20 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow" title="Track active demo shipment">
                    <span>Demo: {{ $demoTrackingNumber }}</span>
                    <span aria-hidden="true">&rarr;</span>
                  </button>
                @endif
              </div>

              <div class="flex flex-col gap-2.5 sm:flex-row">
                <input type="text" id="trackingInput" name="resi" class="fc-input min-h-[44px] flex-1 font-mono text-sm" placeholder="Enter waybill number (e.g. RPN-...)" autocomplete="off" required>
                <x-ui.button type="submit" variant="primary" size="md" icon="search" class="w-full sm:w-auto shrink-0">Track Shipment</x-ui.button>
              </div>
            </form>
          </div>

          <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
            <x-ui.button variant="primary" size="lg" href="{{ $customerPortalUrl }}/register" class="w-full sm:w-auto">Start Shipping as Customer</x-ui.button>
            <button type="button" data-slide-goto="2" class="fc-btn fc-btn-secondary min-h-[46px] px-5 text-sm font-semibold w-full sm:w-auto cursor-pointer">
              <x-icon name="plus" :size="16" />
              <span>Apply as Operator Hub</span>
            </button>
          </div>

          <ul class="flex flex-wrap items-center gap-x-5 gap-y-2 text-xs font-medium text-ink-secondary" role="list">
            <li class="inline-flex items-center gap-1.5"><x-icon name="check" :size="15" class="text-emerald-glow" /><span>Automated Escrow</span></li>
            <li class="inline-flex items-center gap-1.5"><x-icon name="radar" :size="15" class="text-cyan-glow" /><span>Live IoT Telemetry</span></li>
            <li class="inline-flex items-center gap-1.5"><x-icon name="sparkle" :size="15" class="text-indigo-glow" /><span>24/7 AI Logistics Agent</span></li>
            <li class="inline-flex items-center gap-1.5"><x-icon name="shield" :size="15" class="text-amber-glow" /><span>Direct QRIS Pay</span></li>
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
                <h2 class="font-display text-sm font-semibold text-ink-primary">ASEAN 3D Satellite Globe</h2>
              </div>
              <x-ui.badge tone="emerald" size="xs" dot pulse>NETWORK ONLINE</x-ui.badge>
            </div>

            <div class="grid grid-cols-3 gap-2.5 text-center">
              <div class="fc-surface-elevated p-2.5">
                <div class="font-mono text-lg font-bold text-cyan-glow tabular-nums">{{ count($aseanGateways) }}</div>
                <div class="text-[11px] text-ink-muted">ASEAN Nations</div>
              </div>
              <div class="fc-surface-elevated p-2.5">
                <div class="font-mono text-lg font-bold text-indigo-glow tabular-nums">3</div>
                <div class="text-[11px] text-ink-muted">Cargo Modes</div>
              </div>
              <div class="fc-surface-elevated p-2.5">
                <div class="font-mono text-lg font-bold text-emerald-glow tabular-nums">QRIS</div>
                <div class="text-[11px] text-ink-muted">Escrow Ready</div>
              </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-ink-secondary">
              <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-cyan-glow" aria-hidden="true"></span>Sea Corridor</span>
              <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-indigo-glow" aria-hidden="true"></span>Air Express</span>
              <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-amber-glow" aria-hidden="true"></span>Road Fleet</span>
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
          <x-ui.badge tone="cyan" size="sm" dot>Network Grid</x-ui.badge>
          <h2 id="services-title" class="font-display text-2xl font-bold tracking-tight text-ink-primary sm:text-3xl">
            Multi-Modal Corridors Across 10 ASEAN Nations
          </h2>
          <p class="text-xs sm:text-sm text-ink-secondary">
            Single-waybill routing across major maritime terminals, international cargo airports, and bonded cross-border road gateways.
          </p>
        </div>
        <x-ui.badge tone="indigo" size="sm">Hub-and-Spoke Architecture</x-ui.badge>
      </div>

      <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
        <x-ui.card icon="ship" title="Ocean & Multi-Modal Freight" subtitle="Maritime Consolidation & ISO Tracking" interactive>
          <p class="text-xs sm:text-sm leading-relaxed text-ink-secondary">
            Consolidated ocean shipping across Tanjung Priok, Singapore PSA, Port Klang, Laem Chabang, Cat Lai, Manila, Yangon, and Muara with manifest locking and automated port handoffs.
          </p>
        </x-ui.card>

        <x-ui.card icon="plane" title="Air Express Cargo" subtitle="Priority Airport-to-Airport Linehaul" interactive>
          <p class="text-xs sm:text-sm leading-relaxed text-ink-secondary">
            Time-critical air freight between CGK, SIN, KUL, BKK, SGN, and MNL international terminals with automated customs green-channel pre-clearance.
          </p>
        </x-ui.card>

        <x-ui.card icon="truck" title="Cross-Border Road Fleet" subtitle="Bonded Overland & ePOD" interactive>
          <p class="text-xs sm:text-sm leading-relaxed text-ink-secondary">
            Overland trucking across Indonesian corridors, Sadao border, Phnom Penh, and Vientiane dry ports with electronic Proof of Delivery.
          </p>
        </x-ui.card>
      </div>

      <div class="fc-glass-panel fc-spacex-frame rounded-xl p-4 sm:p-5">
        <span class="fc-corner-tl" aria-hidden="true"></span>
        <span class="fc-corner-tr" aria-hidden="true"></span>
        <span class="fc-corner-bl" aria-hidden="true"></span>
        <span class="fc-corner-br" aria-hidden="true"></span>
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
          <h3 class="font-display text-xs sm:text-sm font-semibold uppercase tracking-wider text-ink-primary">{{ count($aseanGateways) }} ASEAN Primary Hub Gateways</h3>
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
          <x-ui.badge tone="amber" size="sm" dot>Operator Network</x-ui.badge>
          <h2 id="operator-apply-title" class="font-display text-xl font-bold text-ink-primary sm:text-2xl">Apply to Become a FastCargo Hub Operator</h2>
          <p class="mx-auto max-w-xl text-xs sm:text-sm text-ink-secondary">Operating a logistics warehouse, port terminal, or regional fleet in ASEAN? Submit your station profile for compliance review and registration credentials.</p>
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
            <x-ui.button type="submit" variant="primary" size="lg" class="w-full">Submit Application for Review</x-ui.button>
            <p class="text-[11px] text-ink-muted">Upon compliance approval, you will receive an encrypted registration invitation token valid for 7 days.</p>
          </div>
        </form>
      </div>
    </div>

    <div class="mx-auto flex w-full max-w-7xl items-center justify-between gap-3 px-4 pt-3 text-[11px] text-ink-muted sm:px-6 lg:px-8">
      <span>© 2026 FastCargo Enterprise. ASEAN Freight &amp; Multi-Modal Logistics Operating System.</span>
      <button type="button" data-slide-goto="0" class="text-cyan-glow hover:underline cursor-pointer">Back to Slide 01 &uarr;</button>
    </div>
  </section>
</div>
@endsection

@push('scripts')
  @include('landing.partials.deck-script')
@endpush
