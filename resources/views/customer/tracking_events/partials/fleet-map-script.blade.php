<script>
  (function () {
    const shipments = @json($shipmentsMapData);
    let selectedBookingId = null;
    const markersByBooking = {};
    const boundsByBooking = {};
    let map = null;
    let maplibregl = null;
    let icons = null;
    let layersReady = false;
    let allRoutesGeo = { type: 'FeatureCollection', features: [] };
    let allPinsGeo = { type: 'FeatureCollection', features: [] };
    let allBounds = null;

    function toLngLat(pt) {
      return [Number(pt[1]), Number(pt[0])];
    }

    function applyFilterToMap() {
      if (!map || !layersReady) return;
      const filterExpr = selectedBookingId ? ['==', ['get', 'bookingId'], selectedBookingId] : null;
      ['fc-trk-sea', 'fc-trk-air', 'fc-trk-truck', 'fc-trk-pins'].forEach(function (layerId) {
        if (map.getLayer(layerId)) map.setFilter(layerId, filterExpr);
      });
    }

    function fitLngLatBounds(bounds, maxZoom) {
      if (!map || !bounds || bounds.isEmpty()) return;
      const sw = bounds.getSouthWest();
      const ne = bounds.getNorthEast();
      if (Math.abs(sw.lng - ne.lng) < 1e-4 && Math.abs(sw.lat - ne.lat) < 1e-4) {
        map.flyTo({ center: [sw.lng, sw.lat], zoom: Math.min(maxZoom || 9, 9), pitch: 26 });
      } else {
        map.fitBounds(bounds, { padding: 48, maxZoom: maxZoom || 10, duration: 550 });
      }
    }

    function showAllShipments() {
      selectedBookingId = null;
      applyFilterToMap();
      Object.values(markersByBooking).forEach(function (marker) {
        marker.getElement()?.classList.remove('d-none');
      });
      document.querySelectorAll('[data-shipment-card]').forEach(function (el) {
        el.classList.remove('is-selected');
      });
      document.getElementById('btnShowAllShipments')?.classList.add('d-none');
      const banner = document.getElementById('focusedShipmentBanner');
      if (banner) banner.textContent = shipments.length + ' Active Vehicles';
      fitLngLatBounds(allBounds, 10);
    }

    window.selectShipment = function (bookingId) {
      if (selectedBookingId === bookingId) {
        showAllShipments();
        return;
      }
      selectedBookingId = bookingId;
      applyFilterToMap();

      Object.entries(markersByBooking).forEach(function (entry) {
        entry[1].getElement()?.classList.toggle('d-none', entry[0] !== bookingId);
      });
      document.querySelectorAll('[data-shipment-card]').forEach(function (el) {
        el.classList.toggle('is-selected', el.dataset.shipmentCard === bookingId);
      });
      document.getElementById('btnShowAllShipments')?.classList.remove('d-none');

      const activeItem = shipments.find(function (item) { return item.id === bookingId; });
      const banner = document.getElementById('focusedShipmentBanner');
      if (banner && activeItem) banner.textContent = 'Focused: ' + activeItem.tracking_number;

      fitLngLatBounds(boundsByBooking[bookingId], 11);
      const focusedMarker = markersByBooking[bookingId];
      if (focusedMarker && !focusedMarker.getPopup()?.isOpen()) {
        focusedMarker.togglePopup();
      }
    };

    function initCustomerFleetGlobe() {
      const core = window.FastCargoMapsCore;
      icons = window.FastCargoVehicleIcons;
      if (!core || !document.getElementById('trackingMap')) return;

      maplibregl = core.maplibregl;
      allBounds = new maplibregl.LngLatBounds();
      map = core.createGlobeMap('trackingMap', { center: [107.0, -1.5], zoom: 4.5, pitch: 20 });

      shipments.forEach(function (s) {
        const localBounds = new maplibregl.LngLatBounds();
        if (Array.isArray(s.segments) && s.segments.length > 0) {
          s.segments.forEach(function (seg) {
            if (!Array.isArray(seg.from) || !Array.isArray(seg.to)) return;
            const fromLl = toLngLat(seg.from);
            const toLl = toLngLat(seg.to);
            allRoutesGeo.features.push({
              type: 'Feature',
              properties: { bookingId: s.id, mode: icons ? icons.normalizeMode(seg.mode) : 'SEA' },
              geometry: { type: 'LineString', coordinates: [fromLl, toLl] }
            });
            localBounds.extend(fromLl).extend(toLl);
            allBounds.extend(fromLl).extend(toLl);
          });
        } else if (s.origin && s.destination) {
          const origLl = toLngLat(s.origin);
          const curLl = toLngLat(s.current || s.origin);
          const destLl = toLngLat(s.destination);
          allRoutesGeo.features.push({
            type: 'Feature',
            properties: { bookingId: s.id, mode: icons ? icons.normalizeMode(s.transport_mode) : 'SEA' },
            geometry: { type: 'LineString', coordinates: [origLl, curLl, destLl] }
          });
          localBounds.extend(origLl).extend(destLl);
          allBounds.extend(origLl).extend(destLl);
        }

        if (s.origin) {
          allPinsGeo.features.push({
            type: 'Feature',
            properties: { bookingId: s.id, fill: '#10B981' },
            geometry: { type: 'Point', coordinates: toLngLat(s.origin) }
          });
        }
        if (s.destination) {
          allPinsGeo.features.push({
            type: 'Feature',
            properties: { bookingId: s.id, fill: '#F43F5E' },
            geometry: { type: 'Point', coordinates: toLngLat(s.destination) }
          });
        }

        const posLl = toLngLat(s.current || s.origin || [-6.105, 106.8847]);
        localBounds.extend(posLl);
        allBounds.extend(posLl);
        boundsByBooking[s.id] = localBounds;

        const popupHtml = core.buildStandardPopup({
          title: s.tracking_number,
          subtitle: s.origin_code + ' -> ' + s.dest_code,
          status: String(s.cargo_status || '').replace(/_/g, ' '),
          meta: 'Mode: ' + (s.transport_mode || 'SEA'),
          detail_url: s.detail_url,
          detail_label: 'Open Telemetry'
        });

        const marker = icons
          ? icons.createVehicleMarker(map, posLl, s.transport_mode || 'SEA', s.heading || 0)
          : new maplibregl.Marker().setLngLat(posLl).addTo(map);
        marker.setPopup(new maplibregl.Popup({ offset: 14 }).setHTML(popupHtml));
        markersByBooking[s.id] = marker;
      });

      map.on('load', function () {
        map.addSource('fc-trk-routes', { type: 'geojson', data: allRoutesGeo });
        map.addSource('fc-trk-pins', { type: 'geojson', data: allPinsGeo });
        map.addLayer({ id: 'fc-trk-sea', type: 'line', source: 'fc-trk-routes', filter: ['==', ['get', 'mode'], 'SEA'], paint: { 'line-color': '#38BDF8', 'line-width': 3, 'line-opacity': 0.85 } });
        map.addLayer({ id: 'fc-trk-air', type: 'line', source: 'fc-trk-routes', filter: ['==', ['get', 'mode'], 'AIR'], paint: { 'line-color': '#818CF8', 'line-width': 3, 'line-opacity': 0.85, 'line-dasharray': [2, 3] } });
        map.addLayer({ id: 'fc-trk-truck', type: 'line', source: 'fc-trk-routes', filter: ['==', ['get', 'mode'], 'TRUCK'], paint: { 'line-color': '#F59E0B', 'line-width': 3, 'line-opacity': 0.85, 'line-dasharray': [4, 3] } });
        map.addLayer({ id: 'fc-trk-pins', type: 'circle', source: 'fc-trk-pins', paint: { 'circle-radius': 5, 'circle-color': ['get', 'fill'], 'circle-stroke-width': 1.5, 'circle-stroke-color': '#F8FAFC' } });
        layersReady = true;
        applyFilterToMap();
        fitLngLatBounds(allBounds, 10);
      });

      document.getElementById('btnShowAllShipments')?.addEventListener('click', showAllShipments);
      window.addEventListener('resize', function () { map.resize(); });

      async function pollCustomerActiveTelemetry() {
        try {
          const resp = await fetch(@json(route('customer.dashboard.map', [], false)), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
          });
          if (!resp.ok) return;
          const payload = await resp.json();
          const items = (payload && payload.layers && payload.layers.active && payload.layers.active.items) || [];
          items.forEach(function (item) {
            const bId = String(item.id || '');
            const marker = markersByBooking[bId];
            if (marker && icons && Number.isFinite(Number(item.lat)) && Number.isFinite(Number(item.lng))) {
              icons.smoothMoveMarker(marker, [Number(item.lng), Number(item.lat)], Number(item.heading || 0), 850);
            }
            const statusEl = document.querySelector('[data-list-status="' + bId + '"]');
            if (statusEl && item.status) {
              statusEl.textContent = String(item.status).replace(/_/g, ' ');
            }
          });
        } catch (e) {}
      }

      if (icons) {
        icons.connectFleetSocket({
          pusherKey: @json((string) config('broadcasting.connections.pusher.key', '')),
          pusherHost: @json((string) config('broadcasting.connections.pusher.options.host', '')),
          pusherPort: @json((string) config('broadcasting.connections.pusher.options.port', '6001')),
          statusBadgeEl: document.getElementById('customerTrackingStreamBadge'),
          pollFn: pollCustomerActiveTelemetry,
          pollIntervalMs: 2500,
          onEvent: function (data) {
            const bId = String(data.cargo_booking_id || '');
            const marker = markersByBooking[bId];
            if (!marker || !Number.isFinite(Number(data.latitude)) || !Number.isFinite(Number(data.longitude))) return;
            icons.smoothMoveMarker(marker, [Number(data.longitude), Number(data.latitude)], Number(data.heading_degrees || 0), 850);
          }
        });
      }
    }

    function bootCustomerFleetGlobe() {
      if (window.FastCargoMapsCore) {
        initCustomerFleetGlobe();
      } else if (window.FastCargo && typeof window.FastCargo.onMapsReady === 'function') {
        window.FastCargo.onMapsReady(initCustomerFleetGlobe);
      } else {
        document.addEventListener('fastcargo:maps-ready', initCustomerFleetGlobe, { once: true });
      }
    }

    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', bootCustomerFleetGlobe);
    } else {
      bootCustomerFleetGlobe();
    }
  })();
</script>
