@extends('layouts.landing')

@section('title', 'FastCargo — ASEAN Cross-Border Freight & Logistics Operating System')

@section('content')
@php
  $customerPortalUrl = rtrim((string) config('app.portal_urls.customer', 'http://customer.fastcargo.local:8080'), '/');
  $aseanGateways = [
    ['code' => 'IDJKT', 'country' => 'ID', 'city' => 'Jakarta', 'hub' => 'Tanjung Priok Gateway', 'modes' => 'SEA · AIR'],
    ['code' => 'SGSIN', 'country' => 'SG', 'city' => 'Singapore', 'hub' => 'PSA Tuas Mega Port', 'modes' => 'SEA · AIR'],
    ['code' => 'MYPKG', 'country' => 'MY', 'city' => 'Port Klang', 'hub' => 'Westports Maritime Hub', 'modes' => 'SEA · ROAD'],
    ['code' => 'THBKK', 'country' => 'TH', 'city' => 'Bangkok', 'hub' => 'Laem Chabang Port', 'modes' => 'SEA · ROAD · AIR'],
    ['code' => 'VNSGN', 'country' => 'VN', 'city' => 'Ho Chi Minh', 'hub' => 'Cat Lai Terminal', 'modes' => 'SEA · AIR'],
    ['code' => 'PHMNL', 'country' => 'PH', 'city' => 'Manila', 'hub' => 'Manila International Port', 'modes' => 'SEA · AIR'],
    ['code' => 'MMRGN', 'country' => 'MM', 'city' => 'Yangon', 'hub' => 'Thilawa Port Terminal', 'modes' => 'SEA · AIR'],
    ['code' => 'KHPNH', 'country' => 'KH', 'city' => 'Phnom Penh', 'hub' => 'Autonomous River Port', 'modes' => 'ROAD · SEA'],
    ['code' => 'LAVTE', 'country' => 'LA', 'city' => 'Vientiane', 'hub' => 'Thanaleng Dry Port', 'modes' => 'ROAD'],
    ['code' => 'BNBWN', 'country' => 'BN', 'city' => 'Bandar Seri Begawan', 'hub' => 'Muara Deepwater Port', 'modes' => 'SEA'],
  ];
@endphp

<section class="relative overflow-hidden bg-canvas border-b border-border-hairline lg:min-h-[640px]" id="top" aria-labelledby="hero-title">
  <div id="landingGlobeMap" data-landing-globe class="fc-globe-canvas absolute inset-0 h-full w-full" aria-label="Interactive 3D ASEAN freight corridor globe"></div>
  <div class="pointer-events-none absolute inset-0 bg-gradient-to-b from-canvas/90 via-canvas/82 to-canvas/95 lg:bg-gradient-to-r lg:from-canvas/95 lg:via-canvas/78 lg:to-canvas/35" aria-hidden="true"></div>
  <div class="pointer-events-none absolute inset-x-0 bottom-0 h-24 bg-gradient-to-t from-canvas to-transparent" aria-hidden="true"></div>

  <div class="pointer-events-none relative z-10 mx-auto max-w-7xl px-4 py-10 sm:px-6 sm:py-16 lg:px-8 lg:py-20">
    <div class="grid grid-cols-1 items-end gap-8 lg:grid-cols-12">
      <div class="pointer-events-auto space-y-6 lg:col-span-7">
        <a href="#services" class="inline-flex min-h-[44px] items-center gap-2 rounded-full border border-border-strong bg-surface-0/85 px-3.5 py-1.5 text-xs font-medium text-cyan-glow backdrop-blur-md hover:bg-surface-2 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow">
          <span class="h-2 w-2 rounded-full bg-emerald-glow ais-live-dot" aria-hidden="true"></span>
          <span>Live Network: 10 ASEAN Countries Multi-Modal Coverage</span>
          <span aria-hidden="true">&rarr;</span>
        </a>

        <div class="space-y-3">
          <h1 id="hero-title" class="font-display text-3xl font-bold tracking-tight text-ink-primary sm:text-5xl lg:text-[3.25rem] lg:leading-[1.08]">
            Unified ASEAN Freight Operations from One Cockpit.
          </h1>
          <p class="max-w-2xl text-base leading-relaxed text-ink-secondary sm:text-lg">
            FastCargo coordinates sea vessels, cargo airliners, and cross-border road fleets across Indonesia, Singapore, Malaysia, and the greater ASEAN corridor with automated customs clearance and escrow settlement.
          </p>
        </div>

        <div id="track" class="fc-floating-hud rounded-2xl border border-border-strong p-4 sm:p-5">
          <form id="trackForm" action="" method="GET" class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <label for="trackingInput" class="font-display text-xs font-semibold uppercase tracking-wider text-ink-secondary">
                Instant Public Cargo Tracker
              </label>
              @if(!empty($demoTrackingNumber))
                <button type="button" data-demo-track="{{ $demoTrackingNumber }}" class="min-h-[44px] sm:min-h-[32px] inline-flex items-center gap-1.5 rounded-full border border-cyan-glow/40 bg-cyan-glow/10 px-3 py-1 text-xs font-mono font-medium text-cyan-glow hover:bg-cyan-glow/20 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow" title="Track active demo shipment">
                  <span>Demo: {{ $demoTrackingNumber }}</span>
                  <span aria-hidden="true">&rarr;</span>
                </button>
              @endif
            </div>

            <div class="flex flex-col gap-2.5 sm:flex-row">
              <input type="text" id="trackingInput" name="resi" class="fc-input min-h-[46px] flex-1 font-mono text-sm" placeholder="Enter waybill number (e.g. RPN-...)" autocomplete="off" required>
              <x-ui.button type="submit" variant="primary" size="md" icon="search" class="w-full sm:w-auto shrink-0">Track Shipment</x-ui.button>
            </div>
          </form>
        </div>

        <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
          <x-ui.button variant="primary" size="lg" href="{{ $customerPortalUrl }}/register" class="w-full sm:w-auto">Start Shipping as Customer</x-ui.button>
          <x-ui.button variant="secondary" size="lg" href="#operator-apply" icon="plus" class="w-full sm:w-auto">Apply as Operator Hub</x-ui.button>
        </div>

        <ul class="flex flex-wrap items-center gap-x-5 gap-y-2 text-xs font-medium text-ink-secondary" role="list">
          <li class="inline-flex items-center gap-1.5"><x-icon name="check" :size="15" class="text-emerald-glow" /><span>Automated Escrow</span></li>
          <li class="inline-flex items-center gap-1.5"><x-icon name="radar" :size="15" class="text-cyan-glow" /><span>Live IoT Telemetry</span></li>
          <li class="inline-flex items-center gap-1.5"><x-icon name="sparkle" :size="15" class="text-indigo-glow" /><span>24/7 AI Logistics Agent</span></li>
          <li class="inline-flex items-center gap-1.5"><x-icon name="shield" :size="15" class="text-amber-glow" /><span>Direct QRIS Pay</span></li>
        </ul>
      </div>

      <aside class="pointer-events-auto lg:col-span-5" aria-label="ASEAN 3D Globe Telemetry Legend">
        <div class="fc-floating-hud rounded-2xl border border-border-hairline p-4 sm:p-5 space-y-4">
          <div class="flex items-center justify-between gap-2 border-b border-border-subtle pb-3">
            <div class="flex items-center gap-2">
              <x-icon name="globe" :size="18" class="text-cyan-glow" />
              <h2 class="font-display text-sm font-semibold text-ink-primary">ASEAN 3D Satellite Globe</h2>
            </div>
            <x-ui.badge tone="emerald" size="xs" dot pulse>NETWORK ONLINE</x-ui.badge>
          </div>

          <div class="grid grid-cols-3 gap-2.5 text-center">
            <div class="fc-surface-elevated p-2.5">
              <div class="font-mono text-lg font-bold text-cyan-glow tabular-nums">10</div>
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
          <p class="text-[11px] text-ink-muted">Drag the globe to inspect regional corridors or click any green hub beacon for port coordinates.</p>
        </div>
      </aside>
    </div>
  </div>
</section>

<section class="fc-orbital-grid border-b border-border-hairline py-14 sm:py-20" id="services" aria-labelledby="services-title">
  <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 space-y-8">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
      <div class="space-y-2 max-w-2xl">
        <x-ui.badge tone="cyan" size="sm" dot>Network Grid</x-ui.badge>
        <h2 id="services-title" class="font-display text-2xl font-bold tracking-tight text-ink-primary sm:text-3xl">
          Multi-Modal Corridors Across 10 ASEAN Nations
        </h2>
        <p class="text-sm sm:text-base text-ink-secondary">
          Single-waybill routing across major maritime terminals, international cargo airports, and bonded cross-border road gateways.
        </p>
      </div>
      <x-ui.badge tone="indigo" size="sm">Hub-and-Spoke Architecture</x-ui.badge>
    </div>

    <div class="grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-12">
      <x-ui.card icon="ship" title="Ocean & Multi-Modal Freight" subtitle="Maritime Consolidation & ISO Tracking" interactive class="lg:col-span-5">
        <p class="text-sm leading-relaxed text-ink-secondary">
          Consolidated ocean shipping across Tanjung Priok, Singapore PSA, Port Klang, Laem Chabang, Cat Lai, Manila, Yangon, and Muara with manifest locking and automated port handoffs.
        </p>
      </x-ui.card>

      <x-ui.card icon="plane" title="Air Express Cargo" subtitle="Priority Airport-to-Airport Linehaul" interactive class="lg:col-span-4">
        <p class="text-sm leading-relaxed text-ink-secondary">
          Time-critical air freight between CGK, SIN, KUL, BKK, SGN, and MNL international terminals with automated customs green-channel pre-clearance.
        </p>
      </x-ui.card>

      <x-ui.card icon="truck" title="Cross-Border Road Fleet" subtitle="Bonded Overland & ePOD" interactive class="lg:col-span-3">
        <p class="text-sm leading-relaxed text-ink-secondary">
          Overland trucking across Indonesian corridors, Sadao border, Phnom Penh, and Vientiane dry ports with electronic Proof of Delivery.
        </p>
      </x-ui.card>

      <div class="fc-glass-panel rounded-2xl border border-border-hairline bg-surface-1 p-5 lg:col-span-12">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
          <h3 class="font-display text-sm font-semibold uppercase tracking-wider text-ink-primary">10 ASEAN Primary Hub Gateways</h3>
          <span class="font-mono text-xs text-ink-muted">ID · SG · MY · TH · VN · PH · MM · KH · LA · BN</span>
        </div>
        <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3 md:grid-cols-5">
          @foreach($aseanGateways as $gw)
            <div class="fc-surface-elevated p-3 space-y-1 min-w-0">
              <div class="flex items-center justify-between gap-1">
                <span class="font-mono text-xs font-bold text-cyan-glow">{{ $gw['code'] }}</span>
                <span class="font-mono text-[11px] text-ink-muted">{{ $gw['country'] }}</span>
              </div>
              <div class="text-xs font-semibold text-ink-primary break-words">{{ $gw['city'] }}</div>
              <div class="text-[11px] text-ink-muted break-words">{{ $gw['hub'] }}</div>
              <div class="font-mono text-[10px] text-emerald-glow">{{ $gw['modes'] }}</div>
            </div>
          @endforeach
        </div>
      </div>
    </div>
  </div>
</section>

<section class="bg-canvas py-14 sm:py-20" id="operator-apply" aria-labelledby="operator-apply-title">
  <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
    <x-ui.card padding="p-6 sm:p-8">
      <div class="mb-6 space-y-2 text-center">
        <x-ui.badge tone="amber" size="sm" dot>Operator Network</x-ui.badge>
        <h2 id="operator-apply-title" class="font-display text-2xl font-bold text-ink-primary sm:text-3xl">Apply to Become a FastCargo Hub Operator</h2>
        <p class="mx-auto max-w-xl text-sm text-ink-secondary">Operating a logistics warehouse, port terminal, or regional fleet in ASEAN? Submit your station profile for compliance review and registration credentials.</p>
      </div>

      @if(session('success'))
        <x-ui.alert type="success" class="mb-5">{{ session('success') }}</x-ui.alert>
      @endif

      @if($errors->any())
        <x-ui.alert type="danger" title="Please check the highlighted fields" class="mb-5">
          <ul class="list-disc pl-4 space-y-1">
            @foreach($errors->all() as $err)
              <li>{{ $err }}</li>
            @endforeach
          </ul>
        </x-ui.alert>
      @endif

      <form action="{{ route('operator.apply', [], false) }}" method="POST" class="space-y-4">
        @csrf
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <x-ui.input id="operator_name" name="name" label="Full Name (PIC)" :value="old('name')" :error="$errors->first('name')" placeholder="Station Manager name" autocomplete="name" required />
          <x-ui.input id="operator_email" name="email" type="email" label="Business Email Address" :value="old('email')" :error="$errors->first('email')" placeholder="ops@station-example.org" autocomplete="email" required />
          <x-ui.input id="operator_phone" name="phone" label="Direct Phone / WhatsApp Number" :value="old('phone')" :error="$errors->first('phone')" placeholder="+628123456789" autocomplete="tel" required />
          <x-ui.input id="operator_hub_name" name="hub_name" label="Hub / Organization Name" :value="old('hub_name')" :error="$errors->first('hub_name')" placeholder="PT Nusantara Logistik Hub" autocomplete="organization" required />
        </div>
        <x-ui.input id="operator_city" name="city" label="Operating City & Country" :value="old('city')" :error="$errors->first('city')" placeholder="Batam / Riau Islands, Indonesia" autocomplete="address-level2" required />

        <div class="pt-2 space-y-2 text-center">
          <x-ui.button type="submit" variant="primary" size="lg" class="w-full">Submit Application for Review</x-ui.button>
          <p class="text-xs text-ink-muted">Upon compliance approval, you will receive an encrypted registration invitation token valid for 7 days.</p>
        </div>
      </form>
    </x-ui.card>
  </div>
</section>
@endsection

@push('scripts')
<script>
  (function () {
    const bindLandingTracker = () => {
      const form = document.getElementById('trackForm');
      const input = document.getElementById('trackingInput');
      if (form && input) {
        form.addEventListener('submit', (ev) => {
          ev.preventDefault();
          const code = input.value.trim();
          if (code) window.location.href = '/track/' + encodeURIComponent(code);
        });
      }
      document.querySelectorAll('[data-demo-track]').forEach((btn) => {
        btn.addEventListener('click', () => {
          const demoCode = btn.getAttribute('data-demo-track');
          if (!demoCode || !input || !form) return;
          input.value = demoCode;
          form.requestSubmit();
        });
      });
    };
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', bindLandingTracker, { once: true });
    } else {
      bindLandingTracker();
    }
  })();
</script>
@endpush
