@extends('layouts.landing')

@section('title', __('Shipment Tracking #:tracking - FastCargo', ['tracking' => $booking->tracking_number]))
@section('body-attrs', 'data-global-starfield')
@section('body-class', 'page-dark')
@section('header-class', 'site-header--solid')

@php
  $pubOriginHub = $booking->originHub ?? $booking->route?->originPort;
  $pubDestHub = $booking->destinationHub ?? $booking->route?->destinationPort;
  $isSailingStatus = in_array(strtoupper($booking->cargo_status ?? ''), ['SAILING', 'IN_TRANSIT', 'OUT_FOR_DELIVERY'], true);
  $customerPortalUrl = rtrim((string) config('app.portal_urls.customer', 'http://customer.fastcargo.local:8080'), '/');

@endphp

@section('content')
<div class="fc-orbital-grid min-h-[75vh] py-8 sm:py-12">
  <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8 space-y-6">
    <nav aria-label="{{ __('Breadcrumb') }}">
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
  @php
    $directory = app(\App\Modules\Shared\Services\CountryDirectoryService::class);
    $origin = [(float) ($pubOriginHub?->latitude ?? 0), (float) ($pubOriginHub?->longitude ?? 0)];
    $destination = [(float) ($pubDestHub?->latitude ?? $origin[0]), (float) ($pubDestHub?->longitude ?? $origin[1])];
    $live = $liveSnapshot['live'];
    $activeLeg = $booking->shipmentLegs->firstWhere('status', 'IN_TRANSIT')
        ?? $booking->shipmentLegs->firstWhere('status', 'ARRIVED_HUB');
    $mapOptions = [
        'mapElementId' => 'shipmentMap',
        'trackingNumber' => $booking->tracking_number,
        'bookingStatus' => $booking->cargo_status,
        'origin' => $origin,
        'destination' => $destination,
        'currentPos' => [(float) ($live['latitude'] ?? $origin[0]), (float) ($live['longitude'] ?? $origin[1])],
        'originLabel' => $directory->formatHubLabel($pubOriginHub),
        'destinationLabel' => $directory->formatHubLabel($pubDestHub),
        'routeGeometry' => $routeGeometry,
        'defaultMovingMode' => $activeLeg?->transport_mode ?? $booking->shipmentLegs->first()?->transport_mode ?? $booking->route?->transport_mode ?? 'TRUCK',
        'initialSnapshot' => $liveSnapshot,
        'maskLocalCoords' => true,
        'pollUrl' => route('tracking.public.live', $booking->tracking_number, false),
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
@endpush
