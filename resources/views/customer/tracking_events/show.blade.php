@extends('layouts.dashboard')

@section('title', 'Telemetry: ' . $booking->tracking_number)

@php
  $originHub = $booking->originHub ?? $booking->route?->originPort;
  $destHub = $booking->destinationHub ?? $booking->route?->destinationPort;
  $showHud = in_array($booking->cargo_status, ['SAILING', 'IN_TRANSIT', 'OUT_FOR_DELIVERY'], true) || ! empty($liveSnapshot['live']);
@endphp

@section('content')
@if ($booking->total_distance_km !== null)
  <p class="text-sm text-ink-primary">{{ __('booking.total_distance', ['km' => number_format((float) $booking->total_distance_km, 2)]) }}</p>
@endif
  <x-layout.page-header
    :title="'Telemetry: ' . $booking->tracking_number"
    subtitle="Live vessel coordinates, meteorological advisory, and corridor routing."
    :badge="str_replace('_', ' ', $booking->cargo_status)"
  >
    <x-slot:breadcrumbs>
      <a href="{{ route('customer.tracking.index') }}" class="inline-flex min-h-[44px] sm:min-h-0 items-center text-cyan-glow hover:underline">
        &larr; Back to Fleet Map
      </a>
      <span aria-hidden="true">/</span>
      <span class="font-mono text-ink-secondary">{{ $booking->tracking_number }}</span>
    </x-slot:breadcrumbs>

    <x-slot:actions>
      <x-ui.button :href="route('customer.bookings.show', $booking->id)" variant="primary" size="sm" icon="box">
        Consignment Details
      </x-ui.button>
    </x-slot:actions>
  </x-layout.page-header>

  <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start min-w-0">
    <div class="lg:col-span-8 space-y-5 min-w-0">
      <x-maps.corridor-map
        map-id="shipmentMap"
        title="Live Corridor Position"
        height-class="min-h-[380px] sm:min-h-[480px]"
        :show-hud="$showHud"
        :initial-status="$booking->cargo_status"
      />

      <x-ui.card title="Corridor Meteorological Advisory" icon="radar">
        <x-slot:actions>
          <x-ui.badge id="weatherStation" tone="slate" size="xs">Loading weather</x-ui.badge>
        </x-slot:actions>

        <div id="weatherContent" class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
          <div class="flex items-start gap-3 min-w-0">
            <span class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-cyan-glow/35 bg-cyan-glow/12 text-cyan-glow">
              <x-icon name="globe" :size="22" id="weatherIcon" />
            </span>
            <div class="min-w-0">
              <h4 class="font-display text-base font-semibold text-ink-primary" id="weatherTemp">
                Loading Meteorological Telemetry...
              </h4>
              <p class="mt-0.5 text-xs text-ink-muted" id="weatherDesc">
                Fetching real-time atmospheric and sea-state readings along your corridor...
              </p>
            </div>
          </div>

          <div class="grid grid-cols-3 sm:grid-cols-1 gap-2 sm:text-right text-xs shrink-0">
            <div>
              <span class="text-ink-muted">Wind Speed:</span>
              <strong class="font-mono tabular-nums text-ink-primary" id="weatherWind">—</strong>
            </div>
            <div>
              <span class="text-ink-muted">Visibility:</span>
              <strong class="font-mono tabular-nums text-ink-primary" id="weatherVis">—</strong>
            </div>
          </div>
        </div>
      </x-ui.card>

      <x-ui.card title="Door-to-Door Corridor Endpoints" icon="map">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
          <div class="fc-surface-elevated p-3.5 space-y-1">
            <div class="font-semibold uppercase tracking-wider text-[#6EE7B7]">Origin Pickup</div>
            <div class="font-mono text-sm font-semibold text-ink-primary">
              {{ $originHub?->id ?? 'ORIGIN' }} {{ $originHub?->city ? '(' . $originHub->city . ')' : '' }}
            </div>
            <p class="text-ink-secondary break-words">
              {{ $booking->origin_address ?: ($originHub?->name ?? 'Origin Hub') }}
            </p>
            @if($booking->origin_lat && $booking->origin_lng)
              <p class="font-mono tabular-nums text-ink-muted">
                {{ $booking->origin_lat }}, {{ $booking->origin_lng }}
              </p>
            @endif
          </div>

          <div class="fc-surface-elevated p-3.5 space-y-1">
            <div class="font-semibold uppercase tracking-wider text-[#FDA4AF]">Destination Delivery</div>
            <div class="font-mono text-sm font-semibold text-ink-primary">
              {{ $destHub?->id ?? 'DEST' }} {{ $destHub?->city ? '(' . $destHub->city . ')' : '' }}
            </div>
            <p class="text-ink-secondary break-words">
              {{ $booking->destination_address ?: ($destHub?->name ?? 'Destination Hub') }}
            </p>
            @if($booking->destination_lat && $booking->destination_lng)
              <p class="font-mono tabular-nums text-ink-muted">
                {{ $booking->destination_lat }}, {{ $booking->destination_lng }}
              </p>
            @endif
          </div>
        </div>
      </x-ui.card>
    </div>

    <div class="lg:col-span-4 space-y-5 min-w-0">
      @if($booking->shipmentLegs->isNotEmpty())
        <x-ui.card title="Multi-Leg Chain" icon="route" padding="p-4">
          <x-slot:actions>
            <x-ui.badge tone="indigo" size="xs">{{ $booking->service_tier ?: 'REGULAR' }}</x-ui.badge>
          </x-slot:actions>

          <div class="divide-y divide-border-subtle">
            @foreach($booking->shipmentLegs as $leg)
              <div class="py-3 first:pt-0 last:pb-0 flex items-start justify-between gap-3">
                <div class="min-w-0">
                  <div class="text-xs font-semibold text-ink-primary">
                    Leg #{{ $leg->sequence_order }} &middot; {{ $leg->leg_type }}
                  </div>
                  <div class="mt-0.5 font-mono text-xs text-ink-muted">
                    {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->formatHubLabel($leg->fromHub) ?: 'Pickup' }} &rarr; {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->formatHubLabel($leg->toHub) ?: 'Delivery' }}{{ $leg->distance_km === null ? '' : ' · '.number_format((float) $leg->distance_km, 2).' km' }} ({{ $leg->transport_mode }})
                  </div>
                </div>
                <x-ui.badge
                  :status="$leg->status"
                  size="xs"
                  data-leg-status-id="{{ $leg->id }}"
                >
                  {{ $leg->status }}
                </x-ui.badge>
              </div>
            @endforeach
          </div>
        </x-ui.card>
      @endif

      <x-ui.card title="Corridor Milestone Feed" icon="clipboard" padding="p-4">
        <div class="max-h-[540px] overflow-y-auto space-y-3 pr-1">
          @forelse($booking->trackingEvents as $event)
            <div class="rounded-xl border border-border-subtle bg-surface-2/60 p-3 space-y-1.5">
              <div class="flex items-center justify-between gap-2">
                <x-ui.badge :status="$event->current_status" size="xs">
                  {{ $event->current_status }}
                </x-ui.badge>
                <span class="font-mono text-[11px] tabular-nums text-ink-muted">
                  {{ \Carbon\Carbon::parse($event->event_timestamp)->format('d M, H:i') }}
                </span>
              </div>
              <h4 class="text-xs font-semibold text-ink-primary">
                {{ $event->event_name }}
              </h4>
              @if($event->latitude && $event->longitude)
                <div class="font-mono text-[11px] tabular-nums text-ink-muted">
                  {{ number_format($event->latitude, 4) }}, {{ number_format($event->longitude, 4) }}
                </div>
              @endif
            </div>
          @empty
            <x-ui.empty-state
              icon="clipboard"
              title="No events logged yet"
              description="Tracking milestones will appear as your cargo clears each corridor checkpoint."
            />
          @endforelse
        </div>
      </x-ui.card>
    </div>
  </div>
@endsection

@push('scripts')
  @include('customer.tracking_events.partials.corridor-map-script')
@endpush
