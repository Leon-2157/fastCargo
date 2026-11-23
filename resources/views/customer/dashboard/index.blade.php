@extends('layouts.dashboard')

@section('title', 'Customer Cargo Cockpit')
@section('spatial-mode', '1')

@section('spatial-canvas')
  <x-cockpit-map
    map-id="customerCockpitMap"
    title="My Consignment Corridor Map"
    :payload="$mapPayload"
    :refresh-url="route('customer.dashboard.map', [], false)"
    height-class="h-full min-h-[420px]"
  />
@endsection

@section('content')
  @php
    $focusBooking = $recentBookings->first();
    $focusOrigin = $focusBooking?->originHub ?? $focusBooking?->route?->originPort;
    $focusDest = $focusBooking?->destinationHub ?? $focusBooking?->route?->destinationPort;
    $focusLayer = $focusBooking && in_array($focusBooking->cargo_status, ['DELIVERED', 'CANCELLED'], true) ? 'all' : 'active';
  @endphp

  <div class="pt-36 sm:pt-28 xl:pt-20 pb-8 min-w-0 pointer-events-none">
    <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-3 min-w-0">
      <header class="pointer-events-auto fc-floating-hud px-4 py-3 sm:px-5 flex flex-wrap items-center justify-between gap-3 max-w-2xl">
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-2">
            <h1 class="font-display text-base sm:text-lg font-semibold tracking-tight text-ink-primary">
              Customer Cargo Cockpit
            </h1>
            <x-ui.badge status="customer" size="xs" dot>
              {{ $activeBookingsCount }} Active
            </x-ui.badge>
            @if ($unpaidInvoices > 0)
              <a href="{{ route('customer.invoices.index') }}" class="inline-flex items-center">
                <x-ui.badge tone="amber" size="xs" dot>
                  Unpaid IDR {{ number_format($unpaidInvoices, 0, ',', '.') }}
                </x-ui.badge>
              </a>
            @endif
          </div>
          <p class="mt-0.5 text-xs text-ink-secondary">
            Live 3D ASEAN corridor tracking &middot; {{ $deliveredBookingsCount }} completed deliveries.
          </p>
        </div>

        <x-ui.button :href="route('customer.bookings.create')" variant="primary" size="sm" icon="plus">
          + New Booking
        </x-ui.button>
      </header>

      @if ($focusBooking)
        <div class="pointer-events-auto fc-floating-hud px-4 py-3 flex flex-wrap items-center gap-3 max-w-md">
          <div class="min-w-0 flex-1">
            <div class="flex items-center gap-2">
              <span class="font-mono text-xs font-bold text-cyan-glow tabular-nums">{{ $focusBooking->tracking_number }}</span>
              <x-ui.badge :status="$focusBooking->cargo_status" size="xs" dot>
                {{ str_replace('_', ' ', $focusBooking->cargo_status) }}
              </x-ui.badge>
            </div>
            <div class="mt-0.5 font-mono text-[11px] text-ink-muted truncate">
              {{ $focusOrigin?->id ?? '-' }} &rarr; {{ $focusDest?->id ?? '-' }} &middot; {{ $focusBooking->service_tier ?: 'REGULAR' }}
            </div>
          </div>

          <div class="flex items-center gap-1.5 shrink-0">
            <button
              type="button"
              class="min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-lg border border-border-hairline bg-surface-2/90 text-cyan-glow hover:border-border-strong transition cursor-pointer"
              data-cockpit-focus-map="customerCockpitMap"
              data-cockpit-layer="{{ $focusLayer }}"
              data-cockpit-item-id="{{ $focusBooking->id }}"
              aria-label="Locate {{ $focusBooking->tracking_number }}"
            >
              <x-icon name="crosshair" :size="16" />
            </button>
            <x-ui.button :href="route('customer.tracking.show', $focusBooking->id, false)" variant="secondary" size="sm" icon="map">
              Track
            </x-ui.button>
          </div>
        </div>
      @endif
    </div>
  </div>
@endsection
