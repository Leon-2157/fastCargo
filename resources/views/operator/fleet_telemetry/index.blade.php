@extends('layouts.dashboard')

@section('title', 'Fleet Telemetry & AIS Monitoring')

@section('content')
<div class="space-y-5 min-w-0">
    <x-layout.page-header
        title="Live Fleet AIS & Corridors Map"
        subtitle="ASEAN maritime corridors, airport hubs, and cross-border land passage routes."
    >
        <x-slot:actions>
            <span
                id="fleetStreamStatusBadge"
                class="fc-badge fc-badge-amber min-h-[44px] px-3"
                role="status"
                aria-live="polite"
            >
                <span class="h-2 w-2 rounded-full bg-amber-glow" aria-hidden="true"></span>
                <span>Reconnecting Telemetry Stream...</span>
            </span>
        </x-slot:actions>
    </x-layout.page-header>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-stretch min-w-0">
        <div class="lg:col-span-9 flex flex-col min-w-0">
            <x-ui.card title="ASEAN Live Fleet 3D Satellite Globe" icon="globe" padding="p-0" class="flex-1 flex flex-col overflow-hidden">
                <x-slot:actions>
                    <x-ui.badge tone="cyan" size="sm" class="font-mono tabular-nums">
                        {{ $activeManifests->count() }} Manifests &bull; {{ $activeBookings->count() }} Active Cargo
                    </x-ui.badge>
                </x-slot:actions>

                <div
                    id="fleetMap"
                    class="fc-globe-canvas w-full min-h-[380px] sm:min-h-[500px] lg:min-h-[600px]"
                    tabindex="0"
                    aria-label="Live fleet 3D satellite globe"
                ></div>
            </x-ui.card>
        </div>

        <div class="lg:col-span-3 flex flex-col gap-4 min-w-0">
            <x-ui.card title="Active Manifests" icon="ship" padding="p-0" class="flex flex-col overflow-hidden">
                <div class="max-h-[320px] overflow-y-auto divide-y divide-border-subtle">
                    @forelse ($activeManifests as $m)
                        <div class="p-3.5 text-xs space-y-1">
                            <div class="flex items-center justify-between gap-2">
                                <a href="{{ route('operator.manifests.show', $m->id) }}"
                                    class="inline-flex min-h-[44px] sm:min-h-0 items-center font-mono font-bold text-cyan-glow hover:underline tabular-nums">
                                    {{ $m->manifest_number }}
                                </a>
                                <x-ui.badge :status="$m->status" size="xs">{{ $m->status }}</x-ui.badge>
                            </div>
                            <div class="font-medium text-ink-primary truncate">{{ $m->vessel_or_vehicle_name }} ({{ $m->voyage_number }})</div>
                            <div class="font-mono text-ink-muted">{{ $m->origin_port_id }} &rarr; {{ $m->destination_port_id }}</div>
                        </div>
                    @empty
                        <div class="p-5 text-center text-xs text-ink-muted">No active voyages currently sailing.</div>
                    @endforelse
                </div>
            </x-ui.card>

            <x-ui.card title="Active Regional Hub & Corridor Telemetry" icon="radar">
                <dl class="space-y-2.5 text-xs">
                    @forelse ($activeHubMetrics as $hub)
                        <div class="fc-surface-elevated p-2.5 space-y-1">
                            <div class="flex items-center justify-between gap-2">
                                <dt class="font-mono font-semibold text-ink-primary truncate">
                                    {{ $hub['code'] }} &middot; {{ $hub['city'] }}, {{ $hub['country'] }}
                                </dt>
                                <x-ui.badge :tone="$hub['mode'] === 'AIR' ? 'indigo' : ($hub['mode'] === 'ROAD' ? 'amber' : 'cyan')" size="xs">
                                    {{ $hub['mode'] }}
                                </x-ui.badge>
                            </div>
                            <dd class="flex items-center justify-between gap-2 text-[11px] font-mono tabular-nums text-ink-muted">
                                <span>{{ $hub['manifests_count'] }} Manifests &bull; {{ $hub['cargo_count'] }} Cargo</span>
                                <span class="{{ $hub['status'] === 'ACTIVE TRAFFIC' ? 'text-[#6EE7B7]' : 'text-cyan-glow' }} font-semibold">
                                    {{ $hub['status'] }}
                                </span>
                            </dd>
                        </div>
                    @empty
                        <div class="p-3 text-center text-xs text-ink-muted">
                            No active regional hubs registered yet.
                        </div>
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
      const staticCorridors = { type: 'FeatureCollection', features: [] };
      const bounds = new maplibregl.LngLatBounds();
      const liveFleetMarkers = {};

      manifests.forEach(function (m) {
        if (!m.origin_port || !m.destination_port) return;
        const origLat = Number(m.origin_port.latitude);
        const origLng = Number(m.origin_port.longitude);
        const destLat = Number(m.destination_port.latitude);
        const destLng = Number(m.destination_port.longitude);
        if (!Number.isFinite(origLat) || !Number.isFinite(origLng) || !Number.isFinite(destLat) || !Number.isFinite(destLng)) return;

        bounds.extend([origLng, origLat]).extend([destLng, destLat]);

        if (m.status === 'SAILING' && Simulator) {
          new Simulator(map, {
            origin: [origLat, origLng],
            destination: [destLat, destLng],
            originHub: m.origin_port_id,
            destinationHub: m.destination_port_id,
            vesselName: m.vessel_or_vehicle_name,
            voyageNumber: m.voyage_number,
            trackingNumber: m.manifest_number,
            modality: 'SEA',
            isSailing: true
          });
        } else {
          staticCorridors.features.push({
            type: 'Feature',
            geometry: { type: 'LineString', coordinates: [[origLng, origLat], [destLng, destLat]] }
          });
          const midLng = (origLng + destLng) / 2;
          const midLat = (origLat + destLat) / 2;
          const pin = document.createElement('div');
          pin.style.cssText = 'width:12px;height:12px;border-radius:9999px;background:#38BDF8;border:2px solid #F8FAFC;box-shadow:0 0 10px rgba(56,189,248,0.6);';
          new maplibregl.Marker({ element: pin })
            .setLngLat([midLng, midLat])
            .setPopup(new maplibregl.Popup({ offset: 12 }).setHTML(core.buildStandardPopup({
              title: m.vessel_or_vehicle_name,
              subtitle: m.voyage_number + ' • ' + m.origin_port_id + ' -> ' + m.destination_port_id,
              status: m.status
            })))
            .addTo(map);
        }
      });

      map.on('load', function () {
        if (staticCorridors.features.length > 0 && !map.getSource('fc-fleet-static-corridors')) {
          map.addSource('fc-fleet-static-corridors', { type: 'geojson', data: staticCorridors });
          map.addLayer({
            id: 'fc-fleet-static-lines',
            type: 'line',
            source: 'fc-fleet-static-corridors',
            paint: { 'line-color': '#0284C7', 'line-width': 2.5, 'line-opacity': 0.65, 'line-dasharray': [3, 3] }
          });
        }
        if (!bounds.isEmpty()) {
          map.fitBounds(bounds, { padding: 48, maxZoom: 7, duration: 500 });
        }
      });

      function upsertFleetMarker(key, lat, lng, mode, heading, title, subtitle) {
        if (!Number.isFinite(Number(lat)) || !Number.isFinite(Number(lng))) return;
        const lngLat = [Number(lng), Number(lat)];
        if (liveFleetMarkers[key]) {
          if (icons) icons.smoothMoveMarker(liveFleetMarkers[key], lngLat, Number(heading || 0), 850);
          else liveFleetMarkers[key].setLngLat(lngLat);
          return;
        }
        const marker = icons
          ? icons.createVehicleMarker(map, lngLat, mode || 'SEA', Number(heading || 0))
          : new maplibregl.Marker().setLngLat(lngLat).addTo(map);
        marker.setPopup(new maplibregl.Popup({ offset: 14 }).setHTML(core.buildStandardPopup({
          title: String(title || 'Live Fleet'),
          subtitle: String(subtitle || ''),
          meta: 'Mode: ' + String(mode || 'SEA')
        })));
        liveFleetMarkers[key] = marker;
      }

      activeBookings.forEach(function (b) {
        const ev = Array.isArray(b.tracking_events) ? b.tracking_events[0] : null;
        const hub = b.origin_hub || (b.route && b.route.origin_port);
        const lat = ev ? ev.latitude : (hub && hub.latitude);
        const lng = ev ? ev.longitude : (hub && hub.longitude);
        if (lat && lng) {
          upsertFleetMarker('booking_' + b.id, lat, lng, (b.route && b.route.transport_mode) || 'SEA', 0, b.tracking_number, b.cargo_status);
        }
      });

      async function pollOperatorFleetMap() {
        try {
          const resp = await fetch(@json(route('operator.dashboard.map', [], false)), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
          });
          if (!resp.ok) return;
          const payload = await resp.json();
          const cargoItems = (payload && payload.layers && payload.layers.cargo && payload.layers.cargo.items) || [];
          cargoItems.forEach(function (item) {
            if (item.is_moving) {
              upsertFleetMarker('cargo_' + item.id, item.lat, item.lng, item.transport_mode, item.heading, item.title, item.meta);
            }
          });
        } catch (e) {}
      }

      const connectSocket = (socketMod && socketMod.connectFleetSocket) || (icons && icons.connectFleetSocket);
      if (typeof connectSocket === 'function') {
        connectSocket({
          pusherKey: @json((string) config('broadcasting.connections.pusher.key', '')),
          pusherHost: @json((string) config('broadcasting.connections.pusher.options.host', '')),
          pusherPort: @json((string) config('broadcasting.connections.pusher.options.port', '6001')),
          statusBadgeEl: document.getElementById('fleetStreamStatusBadge'),
          pollFn: pollOperatorFleetMap,
          pollIntervalMs: 2500,
          onEvent: function (data) {
            const key = 'fleet_' + (data.leg_id || data.manifest_id || data.cargo_booking_id || data.device_id || 'live');
            upsertFleetMarker(
              key,
              data.latitude,
              data.longitude,
              data.transport_mode || 'SEA',
              data.heading_degrees || 0,
              data.carrier_name || ('FastCargo ' + (data.transport_mode || 'SEA')),
              (data.corridor || '') + ' · ' + (data.status || 'IN_TRANSIT')
            );
          }
        });
      }

      window.addEventListener('resize', function () { map.resize(); });
    }

    function bootOperatorFleetGlobe() {
      if (window.FastCargoMapsCore) {
        initOperatorFleetGlobe();
      } else if (window.FastCargo && typeof window.FastCargo.onMapsReady === 'function') {
        window.FastCargo.onMapsReady(initOperatorFleetGlobe);
      } else {
        document.addEventListener('fastcargo:maps-ready', initOperatorFleetGlobe, { once: true });
      }
    }

    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', bootOperatorFleetGlobe);
    } else {
      bootOperatorFleetGlobe();
    }
  })();
</script>
@endpush
