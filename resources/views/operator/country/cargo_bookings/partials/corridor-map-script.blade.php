@php
  $originHub = $booking->originHub ?? $booking->route?->originPort;
  $destHub = $booking->destinationHub ?? $booking->route?->destinationPort;
  $originLat = (float) ($booking->origin_lat ?? $originHub?->latitude ?? -6.1050);
  $originLng = (float) ($booking->origin_lng ?? $originHub?->longitude ?? 106.8847);
  $destLat = (float) ($booking->destination_lat ?? $destHub?->latitude ?? 1.2654);
  $destLng = (float) ($booking->destination_lng ?? $destHub?->longitude ?? 103.8198);
  $latestEvent = $booking->trackingEvents->first();
  $currentLat = (float) ($latestEvent?->latitude ?? $originLat);
  $currentLng = (float) ($latestEvent?->longitude ?? $originLng);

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
  $inTransitLeg = $booking->shipmentLegs->firstWhere('status', 'IN_TRANSIT');
  $defaultMovingMode = $inTransitLeg?->transport_mode
      ?? (in_array($booking->cargo_status, ['SAILING', 'IN_TRANSIT', 'OUT_FOR_DELIVERY'], true) ? ($booking->service_tier === 'EXPRESS' ? 'AIR' : 'SEA') : null);
@endphp

<script>
  (function () {
    function initCountryCorridorMap() {
      if (!window.FastCargoLiveCorridorMap) {
        return;
      }
      window.FastCargoLiveCorridorMap.init({
        mapElementId: 'countryBookingMap',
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
        pollUrl: @json(route('operator.country.bookings.live', $booking->id, false)),
        pusherKey: @json((string) config('broadcasting.connections.pusher.key', '')),
        pusherHost: @json((string) config('broadcasting.connections.pusher.options.host', '')),
        pusherPort: @json((string) config('broadcasting.connections.pusher.options.port', '6001'))
      });
    }

    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', initCountryCorridorMap);
    } else {
      initCountryCorridorMap();
    }
  })();
</script>
