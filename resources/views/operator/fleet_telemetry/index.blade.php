@extends('layouts.dashboard')

@section('title', __('Fleet Telemetry & AIS Monitoring'))
@section('operator-viewport-lock', '1')

@section('content')
@php
    $manifestCount = $activeManifests->count();
    $bookingCount = $activeBookings->count();
    $hubCount = $activeHubMetrics->count();
@endphp

<div class="w-full min-w-0 flex flex-col gap-3 lg:flex-1 lg:min-h-0">
    <h1 class="sr-only">{{ __('World Fleet Map') }}</h1>

    {{-- 2-Column Full-Height Split: Left Full-Bleed Glassmorphism Fleet Map | Right 60% Watchlist + 40% Hub Telemetry --}}
    <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_minmax(330px,30%)] gap-3 lg:flex-1 lg:min-h-0 min-w-0">
        {{-- Full-Height Unobstructed Fleet Map with Glassmorphism Mode Controls --}}
        <section
            data-cockpit-map-root
            data-overlay-controls="1"
            class="relative rounded-2xl bg-[#0B0D10] border border-white/[0.08] overflow-hidden min-w-0 h-[440px] sm:h-[520px] lg:h-full lg:min-h-0"
            aria-label="{{ __('World Fleet Map') }}"
        >
            <div
                id="fleetMap"
                class="fc-globe-canvas w-full h-full"
                tabindex="0"
                aria-label="{{ __('Live fleet map') }}"
            ></div>

            {{-- Floating Glassmorphism Mode Filter Bar (Top-Right beside Zoom Controls) --}}
            <div
                class="absolute top-[10px] right-[56px] z-10 flex flex-wrap items-center justify-end gap-1.5 max-w-[calc(100%-175px)]"
                role="group"
                aria-label="{{ __('Filter fleet by transport mode') }}"
            >
                @foreach (['ALL' => __('ALL'), 'SEA' => __('SEA'), 'AIR' => __('AIR'), 'TRUCK' => __('TRUCK')] as $modeFilter => $modeLabel)
                    <button
                        type="button"
                        data-fleet-mode-filter="{{ $modeFilter }}"
                        aria-pressed="{{ $modeFilter === 'ALL' ? 'true' : 'false' }}"
                        class="op-map-glass-btn backdrop-blur-md backdrop-saturate-150 inline-flex items-center justify-center rounded-full text-xs font-semibold cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF] {{ $modeFilter === 'ALL' ? 'is-active' : '' }}"
                    >
                        {{ $modeLabel }}
                    </button>
                @endforeach

                <button
                    id="ftExitFocusBtn"
                    type="button"
                    hidden
                    class="op-map-glass-btn backdrop-blur-md backdrop-saturate-150 [&:not([hidden])]:inline-flex items-center justify-center gap-1.5 rounded-full text-xs font-semibold cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                >
                    <x-icon name="close" :size="13" />
                    <span>{{ __('Show All Vehicles') }}</span>
                </button>
            </div>

            {{-- Floating Glassmorphism Mode Legend Pill (Bottom-Left) --}}
            <div class="absolute bottom-3 left-3 z-10 pointer-events-none">
                <div class="op-map-glass-pill backdrop-blur-md backdrop-saturate-150 rounded-full px-3 py-1.5 inline-flex items-center gap-3 text-[11px] font-mono font-semibold text-[#F3F4F6]">
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-2 w-2 rounded-full bg-[#38BDF8]" aria-hidden="true"></span>
                        <span>{{ __('SEA') }}</span>
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-2 w-2 rounded-full bg-[#818CF8]" aria-hidden="true"></span>
                        <span>{{ __('AIR') }}</span>
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-2 w-2 rounded-full bg-[#22C55E]" aria-hidden="true"></span>
                        <span>{{ __('TRUCK') }}</span>
                    </span>
                </div>
            </div>
        </section>

        {{-- Right Rail: 60% Watchlist + 40% Regional Hub Telemetry --}}
        <aside class="flex flex-col gap-3 min-w-0 lg:h-full lg:min-h-0" aria-label="{{ __('Fleet Watchlist & Regional Telemetry') }}">
            {{-- Top ~60%: Active Fleet & Cargo Focus --}}
            <section class="lg:flex-[60_1_0%] min-h-[280px] lg:min-h-0 rounded-2xl bg-[#0B0D10] border border-white/[0.08] overflow-hidden flex flex-col min-w-0">
                <header class="shrink-0 px-3.5 py-2.5 border-b border-white/[0.07] bg-[#0D1015] flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border border-[#1A73FF]/35 bg-[#1A73FF]/12 text-[#60A5FA]">
                            <x-icon name="ship" :size="14" />
                        </span>
                        <h2 class="font-display text-xs sm:text-sm font-semibold tracking-tight text-[#F3F4F6] truncate">
                            {{ __('Active Fleet & Cargo Focus') }}
                        </h2>
                    </div>
                    <span class="inline-flex items-center rounded-full bg-[#13161B] border border-white/[0.10] px-2 py-0.5 font-mono text-[11px] font-semibold tabular-nums text-[#C6CCD6] shrink-0">
                        {{ $manifestCount + $bookingCount }}
                    </span>
                </header>

                <div class="flex-1 min-h-0 overflow-y-auto p-2.5 space-y-2 op-thin-scroll">
                    @foreach ($activeManifests as $m)
                        @php
                            $mMode = strtoupper((string) ($m->transport_mode ?? ''));
                            if (! in_array($mMode, ['SEA', 'AIR', 'TRUCK'], true)) {
                                $mMode = match ($m->originPort?->port_type) {
                                    'AIRPORT' => 'AIR',
                                    'LAND_HUB' => 'TRUCK',
                                    default => 'SEA',
                                };
                            }
                        @endphp
                        <div
                            class="rounded-xl bg-[#13161B] border border-white/[0.08] hover:border-[#1A73FF]/50 hover:bg-[#1A1E26] px-3 py-2.5 text-xs space-y-1 cursor-pointer transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                            tabindex="0"
                            role="button"
                            onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}"
                            data-fleet-item
                            data-mode="{{ $mMode }}"
                            data-key="manifest_{{ $m->id }}"
                            data-title="{{ $m->manifest_number }}"
                            data-route="{{ $m->origin_port_id }} -> {{ $m->destination_port_id }}"
                            data-lat="{{ $m->originPort?->latitude ?? -6.105 }}"
                            data-lng="{{ $m->originPort?->longitude ?? 106.8847 }}"
                            data-url="{{ route('operator.manifests.show', $m->id) }}"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-mono font-bold text-[#60A5FA] tabular-nums truncate">{{ $m->manifest_number }}</span>
                                <div class="flex items-center gap-1 shrink-0">
                                    <x-ui.badge tone="indigo" size="xs">{{ __($mMode) }}</x-ui.badge>
                                    <x-ui.badge :status="$m->status" size="xs">{{ __(str_replace('_', ' ', (string) $m->status)) }}</x-ui.badge>
                                </div>
                            </div>
                            <div class="font-medium text-[#F3F4F6] truncate">
                                {{ $m->vessel_or_vehicle_name }} ({{ $m->voyage_number }})
                            </div>
                            <div class="flex items-center justify-between gap-2 pt-0.5">
                                <span class="font-mono text-[11px] text-[#A1A7B3] tabular-nums">{{ $m->origin_port_id }} &rarr; {{ $m->destination_port_id }}</span>
                                <a
                                    href="{{ route('operator.manifests.show', $m->id) }}"
                                    onclick="event.stopPropagation();"
                                    class="inline-flex items-center gap-1 rounded-full bg-white/[0.05] hover:bg-[#1A73FF]/20 border border-white/[0.10] hover:border-[#1A73FF]/45 px-2.5 py-0.5 text-[11px] font-semibold text-[#F3F4F6] transition shrink-0"
                                >
                                    <span>{{ __('Inspect') }}</span>
                                </a>
                            </div>
                        </div>
                    @endforeach

                    @foreach ($activeBookings as $b)
                        @php
                            $bOrig = $b->originHub ?? $b->route?->originPort;
                            $bDest = $b->destinationHub ?? $b->route?->destinationPort;
                            $bActiveLeg = $b->shipmentLegs->firstWhere('status', 'IN_TRANSIT')
                                ?? $b->shipmentLegs->firstWhere('status', 'ARRIVED_HUB')
                                ?? $b->shipmentLegs->firstWhere('status', 'ASSIGNED');
                            $bMode = strtoupper((string) ($bActiveLeg?->transport_mode ?: $b->route?->transport_mode ?: ($b->service_tier === 'EXPRESS' ? 'AIR' : 'SEA')));
                            if ($bMode === 'LAND') $bMode = 'TRUCK';
                        @endphp
                        <div
                            class="rounded-xl bg-[#13161B] border border-white/[0.08] hover:border-[#1A73FF]/50 hover:bg-[#1A1E26] px-3 py-2.5 text-xs space-y-1 cursor-pointer transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                            tabindex="0"
                            role="button"
                            onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}"
                            data-fleet-item
                            data-mode="{{ $bMode }}"
                            data-key="booking_{{ $b->id }}"
                            data-title="{{ $b->tracking_number }}"
                            data-route="{{ $bOrig?->id ?? '-' }} -> {{ $bDest?->id ?? '-' }}"
                            data-lat="{{ $bOrig?->latitude ?? -6.105 }}"
                            data-lng="{{ $bOrig?->longitude ?? 106.8847 }}"
                            data-url="{{ route('operator.bookings.show', $b->id) }}"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-mono font-bold text-[#60A5FA] tabular-nums truncate">{{ $b->tracking_number }}</span>
                                <x-ui.badge tone="indigo" size="xs">{{ __($bMode) }}</x-ui.badge>
                            </div>
                            <div class="flex items-center justify-between gap-2 pt-0.5">
                                <span class="font-mono text-[11px] text-[#A1A7B3] tabular-nums truncate">
                                    {{ $bOrig?->id ?? '-' }} &rarr; {{ $bDest?->id ?? '-' }} &middot; {{ __(str_replace('_', ' ', (string) $b->cargo_status)) }}
                                </span>
                                <a
                                    href="{{ route('operator.bookings.show', $b->id) }}"
                                    onclick="event.stopPropagation();"
                                    class="inline-flex items-center gap-1 rounded-full bg-white/[0.05] hover:bg-[#1A73FF]/20 border border-white/[0.10] hover:border-[#1A73FF]/45 px-2.5 py-0.5 text-[11px] font-semibold text-[#F3F4F6] transition shrink-0"
                                >
                                    <span>{{ __('Inspect') }}</span>
                                </a>
                            </div>
                        </div>
                    @endforeach

                    @if ($activeManifests->isEmpty() && $activeBookings->isEmpty())
                        <div class="rounded-xl bg-[#13161B] border border-white/[0.06] p-5 text-center text-xs text-[#A1A7B3]">
                            {{ __('No active voyages or cargo currently in transit.') }}
                        </div>
                    @endif
                </div>
            </section>

            {{-- Bottom ~40%: Active Regional Hub & Corridor Telemetry --}}
            <section class="lg:flex-[40_1_0%] min-h-[220px] lg:min-h-0 rounded-2xl bg-[#0B0D10] border border-white/[0.08] overflow-hidden flex flex-col min-w-0">
                <header class="shrink-0 px-3.5 py-2.5 border-b border-white/[0.07] bg-[#0D1015] flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border border-[#1A73FF]/35 bg-[#1A73FF]/12 text-[#60A5FA]">
                            <x-icon name="radar" :size="14" />
                        </span>
                        <h2 class="font-display text-xs sm:text-sm font-semibold tracking-tight text-[#F3F4F6] truncate">
                            {{ __('Active Regional Hub & Corridor Telemetry') }}
                        </h2>
                    </div>
                    <span class="inline-flex items-center rounded-full bg-[#13161B] border border-white/[0.10] px-2 py-0.5 font-mono text-[11px] font-semibold tabular-nums text-[#C6CCD6] shrink-0">
                        {{ $hubCount }}
                    </span>
                </header>

                <div class="flex-1 min-h-0 overflow-y-auto p-2.5 op-thin-scroll">
                    <dl class="space-y-2 text-xs">
                        @forelse ($activeHubMetrics as $hub)
                            <div
                                role="button"
                                tabindex="0"
                                onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}"
                                data-fleet-hub-focus
                                data-hub-code="{{ $hub['code'] }}"
                                data-lat="{{ $hub['lat'] ?? '' }}"
                                data-lng="{{ $hub['lng'] ?? '' }}"
                                class="rounded-xl bg-[#13161B] border border-white/[0.08] hover:border-[#1A73FF]/50 hover:bg-[#1A1E26] px-3 py-2.5 space-y-1 cursor-pointer transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <dt class="font-mono font-semibold text-[#60A5FA] truncate">
                                        {{ $hub['code'] }} &middot; {{ $hub['city'] }}, {{ $hub['country'] }}
                                    </dt>
                                    <x-ui.badge :tone="$hub['mode'] === 'AIR' ? 'indigo' : ($hub['mode'] === 'ROAD' ? 'amber' : 'cyan')" size="xs">
                                        {{ __($hub['mode']) }}
                                    </x-ui.badge>
                                </div>
                                <dd class="flex items-center justify-between gap-2 text-[11px] font-mono tabular-nums text-[#A1A7B3]">
                                    <span>{{ __(':count Manifests', ['count' => $hub['manifests_count']]) }} &bull; {{ __(':count Cargo', ['count' => $hub['cargo_count']]) }}</span>
                                    <span class="{{ $hub['status'] === 'ACTIVE TRAFFIC' ? 'text-[#4ADE80]' : 'text-[#60A5FA]' }} font-semibold">
                                        {{ match ($hub['status']) {
                                            'ACTIVE TRAFFIC' => __('ACTIVE TRAFFIC'),
                                            'STANDBY' => __('STANDBY'),
                                            'OPERATIONAL' => __('OPERATIONAL'),
                                            default => __(str_replace('_', ' ', (string) $hub['status'])),
                                        } }}
                                    </span>
                                </dd>
                            </div>
                        @empty
                            <div class="rounded-xl bg-[#13161B] border border-white/[0.06] p-4 text-center text-xs text-[#A1A7B3]">
                                {{ __('No active regional hubs registered yet.') }}
                            </div>
                        @endforelse
                    </dl>
                </div>
            </section>
        </aside>
    </div>
</div>
@endsection

@push('scripts')
<script>
  (function () {
    const fleetEntities = @json($fleetEntities ?? []);
    function boot() {
      const socketMod = window.FastCargoTelemetrySocket;
      if (window.FastCargoFleetTelemetryMap) {
        window.FastCargoFleetTelemetryMap.init({
          mapElementId: 'fleetMap',
          entities: fleetEntities,
          center: @json([ (float) ($countryCenter['lng'] ?? 106.0), (float) ($countryCenter['lat'] ?? -1.0) ]),
          zoom: @json((float) ($countryCenter['zoom'] ?? 4.5)),
          pollUrl: @json(route('operator.fleet.index', [], false)),
          connectFleetSocket: socketMod && socketMod.connectFleetSocket,
          pusherKey: @json((string) config('broadcasting.connections.pusher.key', '')),
          pusherHost: @json((string) config('broadcasting.connections.pusher.options.host', '')),
          pusherPort: @json((string) config('broadcasting.connections.pusher.options.port', '6001'))
        });
      } else if (window.FastCargo?.onMapsReady) {
        window.FastCargo.onMapsReady(boot);
      } else {
        document.addEventListener('fastcargo:maps-ready', boot, { once: true });
      }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
  })();
</script>
@endpush
