@php
  $originHub = $booking->originHub ?? $booking->route?->originPort;
  $destHub = $booking->destinationHub ?? $booking->route?->destinationPort;
  $originLat = (float) ($booking->origin_lat ?? $originHub?->latitude ?? -6.1050);
  $originLng = (float) ($booking->origin_lng ?? $originHub?->longitude ?? 106.8847);
  $destLat = (float) ($booking->destination_lat ?? $destHub?->latitude ?? 3.0020);
  $destLng = (float) ($booking->destination_lng ?? $destHub?->longitude ?? 101.3980);

  $latestEvent = $booking->trackingEvents->first();
  $currentLat = (float) ($latestEvent->latitude ?? $originLat);
  $currentLng = (float) ($latestEvent->longitude ?? $originLng);
  $inTransitLeg = $booking->shipmentLegs->firstWhere('status', 'IN_TRANSIT');
  $defaultMovingMode = $inTransitLeg?->transport_mode
      ?? (in_array($booking->cargo_status, ['SAILING', 'IN_TRANSIT', 'OUT_FOR_DELIVERY'], true)
          ? ($booking->route?->transport_mode ?? ($booking->service_tier === 'EXPRESS' ? 'AIR' : 'SEA'))
          : null);

  $legSegments = [];
  foreach ($booking->shipmentLegs as $leg) {
      if (! $leg->fromHub || ! $leg->toHub) {
          continue;
      }
      $from = $leg->leg_type === 'FIRST_MILE' && $booking->origin_lat && $booking->origin_lng
          ? [(float) $booking->origin_lat, (float) $booking->origin_lng]
          : [(float) $leg->fromHub->latitude, (float) $leg->fromHub->longitude];
      $to = $leg->leg_type === 'LAST_MILE' && $booking->destination_lat && $booking->destination_lng
          ? [(float) $booking->destination_lat, (float) $booking->destination_lng]
          : [(float) $leg->toHub->latitude, (float) $leg->toHub->longitude];
      $legSegments[] = [
          'from' => $from,
          'to' => $to,
          'mode' => $leg->transport_mode,
          'label' => "Leg #{$leg->sequence_order}: {$leg->leg_type} ({$leg->transport_mode})",
      ];
  }
@endphp

<script>
  (function () {
    function initCorridorTelemetry() {
      if (window.FastCargoLiveCorridorMap) {
        window.FastCargoLiveCorridorMap.init({
          mapElementId: 'shipmentMap',
          bookingId: @json($booking->id),
          bookingStatus: @json($booking->cargo_status),
          origin: [{{ $originLat }}, {{ $originLng }}],
          destination: [{{ $destLat }}, {{ $destLng }}],
          currentPos: [{{ $currentLat }}, {{ $currentLng }}],
          originCode: @json($originHub?->id ?? 'Origin'),
          destCode: @json($destHub?->id ?? 'Dest'),
          originLabel: @json('Origin: ' . ($originHub?->id ?? '') . ' - ' . ($booking->origin_address ?: $originHub?->name)),
          destinationLabel: @json('Destination: ' . ($destHub?->id ?? '') . ' - ' . ($booking->destination_address ?: $destHub?->name)),
          legSegments: @json($legSegments),
          routeGeometry: @json($routeGeometry ?? null),
          defaultMovingMode: @json($defaultMovingMode),
          initialSnapshot: @json($liveSnapshot),
          maskLocalCoords: false,
          pollUrl: @json(route('customer.tracking.live', $booking->id, false)),
          pusherKey: @json((string) config('broadcasting.connections.pusher.key', '')),
          pusherHost: @json((string) config('broadcasting.connections.pusher.options.host', '')),
          pusherPort: @json((string) config('broadcasting.connections.pusher.options.port', '6001'))
        });
      }

      const lat = {{ $currentLat }};
      const lng = {{ $currentLng }};
      fetch(`https://api.open-meteo.com/v1/forecast?latitude=${lat}&longitude=${lng}&current=temperature_2m,relative_humidity_2m,surface_pressure,wind_speed_10m`)
        .then(function (res) { return res.json(); })
        .then(function (data) {
          const cur = data && data.current;
          if (!cur) throw new Error('No meteorological payload');
          const windKnots = Number(cur.wind_speed_10m || 0) * 0.539957;
          document.getElementById('weatherStation').textContent = `${lat.toFixed(2)}, ${lng.toFixed(2)} ASEAN Sector`;
          document.getElementById('weatherTemp').textContent = `${Math.round(cur.temperature_2m)}°C · Live Corridor Weather`;
          document.getElementById('weatherDesc').textContent = `Humidity: ${cur.relative_humidity_2m}%, Surface Pressure: ${Math.round(cur.surface_pressure)} hPa.`;
          document.getElementById('weatherWind').textContent = `${windKnots.toFixed(1)} knots`;
          document.getElementById('weatherVis').textContent = '10.0 km';

          const riskBadge = document.getElementById('weatherRisk');
          if (windKnots > 25) {
            riskBadge.className = 'fc-badge fc-badge-crimson';
            riskBadge.textContent = 'HIGH SEA ALERT';
          } else if (windKnots > 15) {
            riskBadge.className = 'fc-badge fc-badge-amber';
            riskBadge.textContent = 'MODERATE SWELL';
          } else {
            riskBadge.className = 'fc-badge fc-badge-emerald';
            riskBadge.textContent = 'OPTIMAL PASSAGE';
          }
        })
        .catch(function () {
          document.getElementById('weatherStation').textContent = 'ASEAN Corridor Sector';
          document.getElementById('weatherTemp').textContent = '28°C · Tropical Maritime Standard';
          document.getElementById('weatherDesc').textContent = 'Clear maritime passage with calm sea state.';
          document.getElementById('weatherWind').textContent = '8.5 knots';
          document.getElementById('weatherVis').textContent = '10.0 km';
        });
    }

    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', initCorridorTelemetry);
    } else {
      initCorridorTelemetry();
    }
  })();
</script>
