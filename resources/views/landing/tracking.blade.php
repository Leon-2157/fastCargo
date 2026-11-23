@extends('layouts.landing')

@section('title', 'Shipment Tracking #' . $booking->tracking_number . ' — FastCargo')
@section('body-attrs', 'data-global-starfield')
@section('body-class', 'page-dark')
@section('header-class', 'site-header--solid')

@php
  $pubOriginHub = $booking->originHub ?? $booking->route?->originPort;
  $pubDestHub = $booking->destinationHub ?? $booking->route?->destinationPort;
  $isSailingStatus = in_array(strtoupper($booking->cargo_status ?? ''), ['SAILING', 'IN_TRANSIT', 'OUT_FOR_DELIVERY'], true);
  $customerPortalUrl = rtrim((string) config('app.portal_urls.customer', 'http://customer.fastcargo.local:8080'), '/');

  // Mask residential coordinates on public tracking: always anchor map strictly to approved Hub stations.
  $originLat = (float) ($pubOriginHub?->latitude ?? -6.1050);
  $originLng = (float) ($pubOriginHub?->longitude ?? 106.8847);
  $destLat = (float) ($pubDestHub?->latitude ?? 3.0020);
  $destLng = (float) ($pubDestHub?->longitude ?? 101.3980);

  $publicSegments = [];
  foreach ($booking->shipmentLegs as $leg) {
      if (! $leg->fromHub || ! $leg->toHub) {
          continue;
      }
      $publicSegments[] = [
          'from' => [(float) $leg->fromHub->latitude, (float) $leg->fromHub->longitude],
          'to' => [(float) $leg->toHub->latitude, (float) $leg->toHub->longitude],
          'mode' => $leg->transport_mode,
      ];
  }
  $pubInTransitLeg = $booking->shipmentLegs->firstWhere('status', 'IN_TRANSIT');
  $pubDefaultMode = $pubInTransitLeg?->transport_mode
      ?? ($isSailingStatus ? ($booking->route?->transport_mode ?? ($booking->service_tier === 'EXPRESS' ? 'AIR' : 'SEA')) : null);
@endphp

@section('content')
<div class="fc-orbital-grid min-h-[75vh] py-8 sm:py-12">
  <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8 space-y-6">
    <nav aria-label="Breadcrumb">
      <ol class="flex flex-wrap items-center gap-2 text-xs font-medium text-ink-muted" role="list">
        <li>
          <a href="/" class="inline-flex min-h-[44px] items-center text-cyan-glow hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow rounded-md px-1">
            &larr; {{ __('tracking.public_portal') }}
          </a>
        </li>
        <li aria-hidden="true">/</li>
        <li class="font-mono text-ink-secondary truncate" aria-current="page">
          {{ __('tracking.shipment_prefix') }} {{ $booking->tracking_number }}
        </li>
      </ol>
    </nav>

    @include('landing.partials.tracking-header')
    <x-shipment.share :tracking-number="$booking->tracking_number" />

    @include('landing.partials.tracking-corridor')

    @include('landing.partials.tracking-legs')

    @include('landing.partials.tracking-milestones')

    <section class="fc-glass-panel rounded-2xl border border-cyan-glow/30 bg-surface-1 p-5 sm:p-6">
      <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="space-y-1 max-w-2xl">
          <h2 class="font-display text-base font-bold text-ink-primary">{{ __('tracking.commercial_docs_title') }}</h2>
          <p class="text-xs sm:text-sm text-ink-secondary">
            {{ __('tracking.commercial_docs_desc') }}
          </p>
        </div>
        <x-ui.button variant="primary" href="{{ $customerPortalUrl }}/login" class="shrink-0 w-full sm:w-auto">
          {{ __('tracking.sign_in_customer') }} &rarr;
        </x-ui.button>
      </div>
    </section>
  </div>
</div>
@endsection

@push('scripts')
<script>
  (function () {
    const bootCorridorMap = () => {
      if (!window.FastCargoLiveCorridorMap || typeof window.FastCargoLiveCorridorMap.init !== 'function') {
        return;
      }
      window.FastCargoLiveCorridorMap.init({
        mapElementId: 'shipmentMap',
        bookingId: @json($booking->id),
        bookingStatus: @json($booking->cargo_status),
        origin: [{{ $originLat }}, {{ $originLng }}],
        destination: [{{ $destLat }}, {{ $destLng }}],
        currentPos: [{{ $originLat }}, {{ $originLng }}],
        originCode: @json($pubOriginHub?->id ?? 'Origin'),
        destCode: @json($pubDestHub?->id ?? 'Dest'),
        originLabel: @json('Origin Hub: ' . ($pubOriginHub?->id ?? '') . ' - ' . ($pubOriginHub?->name ?? '')),
        destinationLabel: @json('Destination Hub: ' . ($pubDestHub?->id ?? '') . ' - ' . ($pubDestHub?->name ?? '')),
        legSegments: @json($publicSegments),
        routeGeometry: @json($routeGeometry ?? null),
        defaultMovingMode: @json($pubDefaultMode),
        initialSnapshot: @json($liveSnapshot),
        maskLocalCoords: true,
        pollUrl: @json(route('tracking.public.live', $booking->tracking_number, false)),
        pusherKey: @json((string) config('broadcasting.connections.pusher.key', '')),
        pusherHost: @json((string) config('broadcasting.connections.pusher.options.host', '')),
        pusherPort: @json((string) config('broadcasting.connections.pusher.options.port', '6001'))
      });
    };

    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', bootCorridorMap, { once: true });
    } else {
      bootCorridorMap();
    }
  })();
</script>
@endpush
