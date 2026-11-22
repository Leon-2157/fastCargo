@extends('layouts.dashboard')

@section('title', 'Country Consignment ' . $booking->tracking_number)

@section('content')
@php
  $originHub = $booking->originHub ?? $booking->route?->originPort;
  $destHub = $booking->destinationHub ?? $booking->route?->destinationPort;
  $countryLatestInvoice = $booking->invoices->first();
  $countryPayStatus = $countryLatestInvoice?->payment_status ?? 'PAID_SETTLED';
  $countryPayTone = match ($countryPayStatus) {
    'PAID_SETTLED' => 'emerald',
    'REFUNDED' => 'cyan',
    'PARTIALLY_REFUNDED' => 'indigo',
    'CANCELLED' => 'crimson',
    default => 'amber',
  };
  $showHud = in_array($booking->cargo_status, ['SAILING', 'IN_TRANSIT', 'OUT_FOR_DELIVERY'], true) || ! empty($liveSnapshot['live']);
@endphp

<div class="space-y-5 min-w-0">
  <x-layout.page-header
    :title="'Consignment ' . $booking->tracking_number"
    :subtitle="'Country Desk: ' . $countryCode . ' · Corridor: ' . ($originHub?->id ?? '-') . ' → ' . ($destHub?->id ?? '-')"
  >
    <x-slot:breadcrumbs>
      <a href="{{ route('operator.country.bookings.index') }}" class="inline-flex min-h-[44px] sm:min-h-0 items-center text-cyan-glow hover:underline">
        &larr; Back to Paid Bookings
      </a>
      <span aria-hidden="true">/</span>
      <span class="font-mono text-ink-primary">{{ $booking->tracking_number }}</span>
    </x-slot:breadcrumbs>

    <x-slot:actions>
      <x-ui.badge :tone="$countryPayTone" size="md">{{ $countryPayStatus }}</x-ui.badge>
      <x-ui.badge id="liveBookingStatusBadge" :status="$booking->cargo_status" size="md" dot>
        {{ str_replace('_', ' ', $booking->cargo_status) }}
      </x-ui.badge>
    </x-slot:actions>
  </x-layout.page-header>

  <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start min-w-0">
    <div class="lg:col-span-8 space-y-5 min-w-0">
      <x-maps.corridor-map
        map-id="countryBookingMap"
        title="Live Corridor Telemetry Map"
        height-class="min-h-[380px] sm:min-h-[460px]"
        :show-hud="$showHud"
        :initial-status="$booking->cargo_status"
      >
        <x-slot:headerActions>
          <span class="hidden sm:inline font-mono text-[11px] text-ink-muted">
            Local mile: 5s &middot; Linehaul: 10s
          </span>
        </x-slot:headerActions>
      </x-maps.corridor-map>

      @include('operator.country.cargo_bookings.partials.leg-execution-table')
    </div>

    <div class="lg:col-span-4 space-y-5 min-w-0">
      @include('operator.country.cargo_bookings.partials.sidebar-summary')
    </div>
  </div>
</div>
@endsection

@push('scripts')
  @include('operator.country.cargo_bookings.partials.corridor-map-script')
@endpush
