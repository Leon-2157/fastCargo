@extends('layouts.dashboard')

@section('title', 'Fleet Telemetry & AIS Monitoring')

@section('content')
<div class="space-y-5 min-w-0">
    <x-layout.page-header
        title="Live Fleet AIS &amp; Corridors Map"
        subtitle="ASEAN maritime corridors, airport hubs, and cross-border land passage routes."
    >
        <x-slot:actions>
            <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Filter fleet by transport mode">
                @foreach (['ALL', 'SEA', 'AIR', 'TRUCK'] as $modeFilter)
                    <button type="button" data-fleet-mode-filter="{{ $modeFilter }}"
                        class="min-h-[40px] rounded-lg border px-3 text-xs font-semibold cursor-pointer transition {{ $modeFilter === 'ALL' ? 'border-cyan-glow bg-cyan-glow/15 text-cyan-glow' : 'border-border-hairline bg-surface-2 text-ink-secondary' }}">
                        {{ $modeFilter }}
                    </button>
                @endforeach
            </div>
            <span id="fleetStreamStatusBadge" class="fc-badge fc-badge-amber min-h-[44px] px-3" role="status" aria-live="polite">
                <span class="h-2 w-2 rounded-full bg-amber-glow" aria-hidden="true"></span>
                <span>Reconnecting Telemetry Stream...</span>
            </span>
        </x-slot:actions>
    </x-layout.page-header>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-stretch min-w-0">
        <div class="lg:col-span-9 relative flex flex-col min-w-0">
            <x-ui.card title="ASEAN Live Fleet 3D Satellite Globe" icon="globe" padding="p-0" class="flex-1 flex flex-col overflow-hidden">
                <x-slot:actions>
                    <x-ui.badge tone="cyan" size="sm" class="font-mono tabular-nums">
                        {{ $activeManifests->count() }} Manifests &bull; {{ $activeBookings->count() }} Active Cargo
                    </x-ui.badge>
                </x-slot:actions>

                <div class="relative">
                    <div id="fleetMap" class="fc-globe-canvas w-full min-h-[380px] sm:min-h-[500px] lg:min-h-[600px]" tabindex="0" aria-label="Live fleet 3D satellite globe"></div>

                    <aside id="fleetTelemetryCard" class="d-none absolute bottom-4 left-4 z-20 w-80 max-w-[calc(100%-2rem)] fc-floating-hud fc-spacex-frame p-4 space-y-2 text-xs">
                        <div class="flex items-center justify-between gap-2">
                            <span id="ftCardTitle" class="font-mono font-bold text-cyan-glow">—</span>
                            <div class="flex items-center gap-1.5">
                                <x-ui.badge id="ftCardMode" tone="cyan" size="xs">SEA</x-ui.badge>
                                <button type="button" id="ftExitFocusBtn" class="min-h-[28px] rounded border border-border-hairline bg-surface-2 px-1.5 text-[10px] font-semibold text-ink-secondary hover:text-ink-primary cursor-pointer" aria-label="Exit focus">&times;</button>
                            </div>
                        </div>
                        <div id="ftCardRoute" class="font-mono text-ink-primary">—</div>
                        <div class="grid grid-cols-2 gap-1.5 text-[11px] font-mono tabular-nums text-ink-secondary">
                            <div>Speed: <span id="ftCardSpeed" class="text-ink-primary">—</span></div>
                            <div>Heading: <span id="ftCardHeading" class="text-ink-primary">—</span></div>
                            <div class="col-span-2">Coords: <span id="ftCardCoords" class="text-ink-primary">—</span></div>
                            <div>Progress: <span id="ftCardProgress" class="text-emerald-glow">—</span></div>
                            <div>SLA: <span id="ftCardSla" class="text-ink-primary">ON SCHEDULE</span></div>
                        </div>
                        <div class="flex items-center gap-2 pt-1">
                            <button type="button" id="ftLockFollowBtn" class="min-h-[36px] flex-1 rounded-lg border border-cyan-glow/40 bg-cyan-glow/15 px-2.5 text-xs font-semibold text-cyan-glow cursor-pointer">Lock Follow</button>
                            <a id="ftOpenDetailBtn" href="#" class="min-h-[36px] flex-1 inline-flex items-center justify-center rounded-lg border border-border-hairline bg-surface-2 px-2.5 text-xs font-semibold text-ink-primary hover:text-cyan-glow">Open Detail</a>
                        </div>
                    </aside>
                </div>
            </x-ui.card>
        </div>

        <div class="lg:col-span-3 flex flex-col gap-4 min-w-0">
            <x-ui.card title="Active Fleet &amp; Cargo Focus" icon="ship" padding="p-0" class="flex flex-col overflow-hidden">
                <div class="max-h-[340px] overflow-y-auto divide-y divide-border-subtle">
                    @foreach ($activeManifests as $m)
                        <div class="p-3 text-xs space-y-1 hover:bg-surface-2/60 cursor-pointer" data-fleet-item data-mode="SEA" data-key="manifest_{{ $m->id }}" data-title="{{ $m->manifest_number }}" data-route="{{ $m->origin_port_id }} -> {{ $m->destination_port_id }}" data-lat="{{ $m->originPort?->latitude ?? -6.105 }}" data-lng="{{ $m->originPort?->longitude ?? 106.8847 }}" data-url="{{ route('operator.manifests.show', $m->id) }}">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-mono font-bold text-cyan-glow tabular-nums">{{ $m->manifest_number }}</span>
                                <x-ui.badge :status="$m->status" size="xs">{{ $m->status }}</x-ui.badge>
                            </div>
                            <div class="font-medium text-ink-primary truncate">{{ $m->vessel_or_vehicle_name }} ({{ $m->voyage_number }})</div>
                            <div class="font-mono text-ink-muted">{{ $m->origin_port_id }} &rarr; {{ $m->destination_port_id }}</div>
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
                        <div class="p-3 text-xs space-y-1 hover:bg-surface-2/60 cursor-pointer" data-fleet-item data-mode="{{ $bMode }}" data-key="booking_{{ $b->id }}" data-title="{{ $b->tracking_number }}" data-route="{{ $bOrig?->id ?? '-' }} -> {{ $bDest?->id ?? '-' }}" data-lat="{{ $bOrig?->latitude ?? -6.105 }}" data-lng="{{ $bOrig?->longitude ?? 106.8847 }}" data-url="{{ route('operator.bookings.show', $b->id) }}">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-mono font-bold text-cyan-glow tabular-nums">{{ $b->tracking_number }}</span>
                                <x-ui.badge tone="indigo" size="xs">{{ $bMode }}</x-ui.badge>
                            </div>
                            <div class="font-mono text-ink-muted">{{ $bOrig?->id ?? '-' }} &rarr; {{ $bDest?->id ?? '-' }} &middot; {{ $b->cargo_status }}</div>
                        </div>
                    @endforeach
                    @if ($activeManifests->isEmpty() && $activeBookings->isEmpty())
                        <div class="p-5 text-center text-xs text-ink-muted">No active voyages or cargo currently in transit.</div>
                    @endif
                </div>
            </x-ui.card>

            <x-ui.card title="Active Regional Hub &amp; Corridor Telemetry" icon="radar">
                <dl class="space-y-2.5 text-xs">
                    @forelse ($activeHubMetrics as $hub)
                        <div class="fc-surface-elevated p-2.5 space-y-1">
                            <div class="flex items-center justify-between gap-2">
                                <dt class="font-mono font-semibold text-ink-primary truncate">{{ $hub['code'] }} &middot; {{ $hub['city'] }}, {{ $hub['country'] }}</dt>
                                <x-ui.badge :tone="$hub['mode'] === 'AIR' ? 'indigo' : ($hub['mode'] === 'ROAD' ? 'amber' : 'cyan')" size="xs">{{ $hub['mode'] }}</x-ui.badge>
                            </div>
                            <dd class="flex items-center justify-between gap-2 text-[11px] font-mono tabular-nums text-ink-muted">
                                <span>{{ $hub['manifests_count'] }} Manifests &bull; {{ $hub['cargo_count'] }} Cargo</span>
                                <span class="{{ $hub['status'] === 'ACTIVE TRAFFIC' ? 'text-[#6EE7B7]' : 'text-cyan-glow' }} font-semibold">{{ $hub['status'] }}</span>
                            </dd>
                        </div>
                    @empty
                        <div class="p-3 text-center text-xs text-ink-muted">No active regional hubs registered yet.</div>
                    @endforelse
                </dl>
            </x-ui.card>
        </div>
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
