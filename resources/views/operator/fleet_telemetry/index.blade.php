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
                            <x-ui.badge id="ftCardMode" tone="cyan" size="xs">SEA</x-ui.badge>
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
                            $bMode = strtoupper((string) ($b->route?->transport_mode ?: ($b->service_tier === 'EXPRESS' ? 'AIR' : 'SEA')));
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
    const manifests = @json($activeManifests);
    const activeBookings = @json($activeBookings);

    function initOperatorFleetGlobe() {
      const core = window.FastCargoMapsCore;
      const icons = window.FastCargoVehicleIcons;
      const socketMod = window.FastCargoTelemetrySocket;
      const Simulator = window.FastCargoFleetSimulator;
      if (!core || !document.getElementById('fleetMap')) return;

      const maplibregl = core.maplibregl;
      const map = core.createGlobeMap('fleetMap', { center: [106.0, -1.0], zoom: 4.5, pitch: 22 });
      const bounds = new maplibregl.LngLatBounds();
      const liveFleetMarkers = {};
      let activeFilter = 'ALL';
      let focusedKey = null;
      let lockFollow = false;

      function upsertFleetMarker(key, lat, lng, mode, heading, title, subtitle) {
        if (!Number.isFinite(Number(lat)) || !Number.isFinite(Number(lng))) return;
        const lngLat = [Number(lng), Number(lat)];
        if (liveFleetMarkers[key]) {
          if (icons) icons.smoothMoveMarker(liveFleetMarkers[key].marker, lngLat, Number(heading || 0), 850);
          else liveFleetMarkers[key].marker.setLngLat(lngLat);
          liveFleetMarkers[key].lngLat = lngLat;
          if (lockFollow && focusedKey === key) map.easeTo({ center: lngLat, duration: 250 });
          return;
        }
        const marker = icons ? icons.createVehicleMarker(map, lngLat, mode || 'SEA', Number(heading || 0)) : new maplibregl.Marker().setLngLat(lngLat).addTo(map);
        marker.setPopup(new maplibregl.Popup({ offset: 14 }).setHTML(core.buildStandardPopup({ title: String(title || 'Live Fleet'), subtitle: String(subtitle || ''), meta: 'Mode: ' + String(mode || 'SEA') })));
        liveFleetMarkers[key] = { marker, mode: String(mode || 'SEA').toUpperCase(), lngLat };
      }

      manifests.forEach(function (m) {
        if (!m.origin_port || !m.destination_port) return;
        const [oLat, oLng, dLat, dLng] = [Number(m.origin_port.latitude), Number(m.origin_port.longitude), Number(m.destination_port.latitude), Number(m.destination_port.longitude)];
        if (!Number.isFinite(oLat) || !Number.isFinite(dLat)) return;
        bounds.extend([oLng, oLat]).extend([dLng, dLat]);
        if (m.status === 'SAILING' && Simulator) {
          new Simulator(map, { origin: [oLat, oLng], destination: [dLat, dLng], originHub: m.origin_port_id, destinationHub: m.destination_port_id, vesselName: m.vessel_or_vehicle_name, voyageNumber: m.voyage_number, trackingNumber: m.manifest_number, modality: 'SEA', isSailing: true });
        } else {
          upsertFleetMarker('manifest_' + m.id, (oLat + dLat) / 2, (oLng + dLng) / 2, 'SEA', 0, m.manifest_number, m.origin_port_id + ' -> ' + m.destination_port_id);
        }
      });

      activeBookings.forEach(function (b) {
        const ev = Array.isArray(b.tracking_events) ? b.tracking_events[0] : null;
        const hub = b.origin_hub || (b.route && b.route.origin_port);
        const lat = ev ? ev.latitude : (hub && hub.latitude);
        const lng = ev ? ev.longitude : (hub && hub.longitude);
        const mode = ((b.route && b.route.transport_mode) || (b.service_tier === 'EXPRESS' ? 'AIR' : 'SEA')).replace('LAND', 'TRUCK');
        if (lat && lng) upsertFleetMarker('booking_' + b.id, lat, lng, mode, 0, b.tracking_number, b.cargo_status);
      });

      map.on('load', function () {
        if (!bounds.isEmpty()) map.fitBounds(bounds, { padding: 48, maxZoom: 7, duration: 500 });
      });

      function showTelemetryCard(el) {
        const card = document.getElementById('fleetTelemetryCard');
        if (!card || !el) return;
        focusedKey = el.dataset.key;
        card.classList.remove('d-none');
        document.getElementById('ftCardTitle').textContent = el.dataset.title || '—';
        document.getElementById('ftCardMode').textContent = el.dataset.mode || 'SEA';
        document.getElementById('ftCardRoute').textContent = el.dataset.route || '—';
        document.getElementById('ftCardSpeed').textContent = el.dataset.mode === 'AIR' ? '420.0 kts' : el.dataset.mode === 'TRUCK' ? '42.0 km/h' : '18.5 kts';
        document.getElementById('ftCardHeading').textContent = '090\u00B0 E';
        document.getElementById('ftCardCoords').textContent = Number(el.dataset.lat).toFixed(4) + ', ' + Number(el.dataset.lng).toFixed(4);
        document.getElementById('ftCardProgress').textContent = 'LIVE';
        document.getElementById('ftOpenDetailBtn').href = el.dataset.url || '#';
        map.flyTo({ center: [Number(el.dataset.lng), Number(el.dataset.lat)], zoom: 6.8, pitch: 35, duration: 550 });
      }

      document.querySelectorAll('[data-fleet-item]').forEach(function (el) {
        el.addEventListener('click', function () { showTelemetryCard(el); });
      });

      document.querySelectorAll('[data-fleet-mode-filter]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          activeFilter = btn.dataset.fleetModeFilter;
          document.querySelectorAll('[data-fleet-mode-filter]').forEach(function (b) {
            const on = b.dataset.fleetModeFilter === activeFilter;
            b.className = 'min-h-[40px] rounded-lg border px-3 text-xs font-semibold cursor-pointer transition ' +
              (on ? 'border-cyan-glow bg-cyan-glow/15 text-cyan-glow' : 'border-border-hairline bg-surface-2 text-ink-secondary');
          });
          document.querySelectorAll('[data-fleet-item]').forEach(function (el) {
            el.classList.toggle('hidden', activeFilter !== 'ALL' && el.dataset.mode !== activeFilter);
          });
          Object.values(liveFleetMarkers).forEach(function (entry) {
            const el = entry.marker.getElement && entry.marker.getElement();
            if (el) el.style.display = (activeFilter === 'ALL' || entry.mode === activeFilter) ? '' : 'none';
          });
        });
      });

      document.getElementById('ftLockFollowBtn')?.addEventListener('click', function () {
        lockFollow = !lockFollow;
        this.textContent = lockFollow ? 'Following' : 'Lock Follow';
      });

      const connectSocket = (socketMod && socketMod.connectFleetSocket) || (icons && icons.connectFleetSocket);
      if (typeof connectSocket === 'function') {
        connectSocket({
          pusherKey: @json((string) config('broadcasting.connections.pusher.key', '')),
          pusherHost: @json((string) config('broadcasting.connections.pusher.options.host', '')),
          pusherPort: @json((string) config('broadcasting.connections.pusher.options.port', '6001')),
          statusBadgeEl: document.getElementById('fleetStreamStatusBadge'),
          pollIntervalMs: 2500,
          onEvent: function (data) {
            const key = 'booking_' + (data.cargo_booking_id || data.leg_id || 'live');
            upsertFleetMarker(key, data.latitude, data.longitude, data.transport_mode || 'SEA', data.heading_degrees || 0, data.carrier_name || 'FastCargo', (data.corridor || '') + ' · ' + (data.status || 'IN_TRANSIT'));
          }
        });
      }
      window.addEventListener('resize', function () { map.resize(); });
    }

    function boot() {
      if (window.FastCargoMapsCore) initOperatorFleetGlobe();
      else if (window.FastCargo?.onMapsReady) window.FastCargo.onMapsReady(initOperatorFleetGlobe);
      else document.addEventListener('fastcargo:maps-ready', initOperatorFleetGlobe, { once: true });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
  })();
</script>
@endpush
