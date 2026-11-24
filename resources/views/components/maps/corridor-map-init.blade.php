@inject('directory', 'App\Modules\Shared\Services\CountryDirectoryService')
@php
  $publicMap = $publicMap ?? false;
  $mapElementId = $mapElementId ?? 'shipmentMap';
  $from = $booking->originHub ?? $booking->route?->originPort;
  $to = $booking->destinationHub ?? $booking->route?->destinationPort;
  $origin = [
      (float) ((! $publicMap ? $booking->origin_lat : null) ?? $from?->latitude ?? 0),
      (float) ((! $publicMap ? $booking->origin_lng : null) ?? $from?->longitude ?? 0),
  ];
  $destination = [
      (float) ((! $publicMap ? $booking->destination_lat : null) ?? $to?->latitude ?? $origin[0]),
      (float) ((! $publicMap ? $booking->destination_lng : null) ?? $to?->longitude ?? $origin[1]),
  ];
  $live = $liveSnapshot['live'] ?? [];
  $lastEvent = $publicMap ? null : $booking->trackingEvents->first();
  $corridorPosition = [(float) ($live['latitude'] ?? $lastEvent?->latitude ?? $origin[0]), (float) ($live['longitude'] ?? $lastEvent?->longitude ?? $origin[1])];
  $activeLeg = $booking->shipmentLegs->firstWhere('status', 'IN_TRANSIT');
  $mapOptions = [
      'mapElementId' => $mapElementId,
      'bookingId' => $booking->id,
      'trackingNumber' => $booking->tracking_number,
      'bookingStatus' => $booking->cargo_status,
      'origin' => $origin,
      'destination' => $destination,
      'currentPos' => $corridorPosition,
      'originLabel' => $directory->formatHubLabel($from),
      'destinationLabel' => $directory->formatHubLabel($to),
      'originAddress' => $publicMap ? null : $booking->origin_address,
      'destinationAddress' => $publicMap ? null : $booking->destination_address,
      'routeGeometry' => $routeGeometry,
      'defaultMovingMode' => $activeLeg?->transport_mode ?? $booking->route?->transport_mode,
      'initialSnapshot' => $liveSnapshot,
      'maskLocalCoords' => $publicMap,
      'pollUrl' => $pollUrl,
      'pusherKey' => $publicMap ? '' : (string) config('broadcasting.connections.pusher.key'),
      'pusherHost' => $publicMap ? '' : (string) config('broadcasting.connections.pusher.options.host'),
      'pusherPort' => (string) config('broadcasting.connections.pusher.options.port', '6001'),
  ];
@endphp

<script>
  (() => {
    const options = @js($mapOptions);
    const boot = () => window.FastCargoLiveCorridorMap?.init(options);
    if (window.__fcMapsReady) boot();
    else if (window.FastCargo?.onMapsReady) window.FastCargo.onMapsReady(boot);
    else document.addEventListener('fastcargo:maps-ready', boot, { once: true });
  })();
</script>
