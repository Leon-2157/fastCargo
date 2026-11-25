@extends('layouts.dashboard')

@section('title', 'Tracking · ' . $booking->tracking_number)
@section('align-dashboard-content', '1')
@section('cockpit-viewport', 'lg:h-dvh lg:overflow-hidden')

@php
  $directory = app(\App\Modules\Shared\Services\CountryDirectoryService::class);
  $originHub = $booking->originHub ?? $booking->route?->originPort;
  $destHub = $booking->destinationHub ?? $booking->route?->destinationPort;
  $originLabel = $directory->formatHubLabel($originHub) ?: ($originHub?->name ?? 'Origin');
  $destLabel = $directory->formatHubLabel($destHub) ?: ($destHub?->name ?? 'Destination');
  $manifest = $booking->manifests->first();
  $carrierName = $liveSnapshot['live']['carrier_name'] ?? $manifest?->vessel_or_vehicle_name;
  $etaAt = $manifest?->arrival_eta ?? $booking->shipmentLegs->last()?->sla_due_at;
  $showHud = in_array($booking->cargo_status, ['SAILING', 'IN_TRANSIT', 'OUT_FOR_DELIVERY'], true) || ! empty($liveSnapshot['live']);
@endphp

@section('content')
  <div class="flex min-h-0 flex-1 flex-col gap-3">
    <div class="shrink-0">
      <x-layout.page-header :title="'Tracking · ' . $booking->tracking_number">
        <x-slot:breadcrumbs>
          <a href="{{ route('customer.bookings.index') }}" class="inline-flex min-h-[36px] sm:min-h-0 items-center text-cyan-glow hover:underline">
            {{ __('nav.my_bookings') }}
          </a>
          <span aria-hidden="true">/</span>
          <span class="font-mono text-ink-primary">{{ $booking->tracking_number }}</span>
        </x-slot:breadcrumbs>

        <x-slot:actions>
          @if ($booking->total_distance_km !== null)
            <x-ui.badge tone="slate" size="sm" class="font-mono tabular-nums">
              {{ __('booking.total_distance', ['km' => number_format((float) $booking->total_distance_km, 2)]) }}
            </x-ui.badge>
          @endif
          <x-ui.button :href="route('customer.bookings.show', $booking->id)" variant="secondary" size="sm" icon="box">
            Consignment Details
          </x-ui.button>
        </x-slot:actions>
      </x-layout.page-header>
    </div>

    <div class="grid min-h-0 flex-1 grid-cols-1 items-stretch gap-3 lg:grid-cols-12">
      <div class="flex min-h-0 min-w-0 flex-col gap-3 lg:col-span-8">
        <x-maps.corridor-map
          map-id="shipmentMap"
          title="Live Corridor Position"
          class="min-h-0 flex-1"
          height-class="h-full! min-h-[300px]! lg:min-h-0!"
          :show-hud="$showHud"
          :initial-status="$booking->cargo_status"
        />

        <x-ui.card title="Door-to-Door Endpoints &amp; Transit Summary" icon="map" class="shrink-0" padding="p-3.5">
          <div class="grid grid-cols-1 gap-3 text-xs md:grid-cols-3">
            <div class="fc-surface-elevated space-y-1 p-3">
              <div class="font-semibold uppercase tracking-wider text-[#6EE7B7]">Origin Pickup</div>
              <div class="font-semibold text-ink-primary truncate">{{ $originLabel }}</div>
              <p class="line-clamp-2 text-ink-secondary break-words">{{ $booking->origin_address ?: ($originHub?->name ?? 'Origin Hub') }}</p>
            </div>

            <div class="fc-surface-elevated space-y-1 p-3">
              <div class="font-semibold uppercase tracking-wider text-[#FDA4AF]">Destination Delivery</div>
              <div class="font-semibold text-ink-primary truncate">{{ $destLabel }}</div>
              <p class="line-clamp-2 text-ink-secondary break-words">{{ $booking->destination_address ?: ($destHub?->name ?? 'Destination Hub') }}</p>
            </div>

            <div class="fc-surface-elevated space-y-1.5 p-3">
              <div class="flex items-center justify-between gap-2">
                <span class="font-semibold uppercase tracking-wider text-cyan-300">Transit Summary</span>
                <x-ui.badge :tone="$booking->service_tier === 'EXPRESS' ? 'indigo' : 'cyan'" size="xs">{{ $booking->service_tier ?: 'REGULAR' }}</x-ui.badge>
              </div>
              <div class="flex justify-between gap-2 text-ink-secondary">
                <span>Carrier</span>
                <strong class="truncate text-ink-primary">{{ $carrierName ?: 'Assigned on Dispatch' }}</strong>
              </div>
              <div class="flex justify-between gap-2 text-ink-secondary tabular-nums">
                <span>Est. Arrival</span>
                <strong class="font-mono text-ink-primary">{{ $etaAt ? \Carbon\Carbon::parse($etaAt)->format('d M Y, H:i') : 'Pending Schedule' }}</strong>
              </div>
              <div class="flex justify-between gap-2 text-ink-secondary tabular-nums">
                <span>Load</span>
                <strong class="font-mono text-ink-primary">{{ number_format((float) $booking->total_weight_kg, 1) }} kg · {{ number_format((float) $booking->total_volume_cbm, 3) }} cbm</strong>
              </div>
            </div>
          </div>
        </x-ui.card>
      </div>

      <div class="flex min-h-0 min-w-0 flex-col gap-3 lg:col-span-4">
        <div class="shrink-0">
          <x-shipment.share :tracking-number="$booking->tracking_number" />
        </div>

        @if ($booking->shipmentLegs->isNotEmpty())
          <x-ui.card title="Multi-Leg Chain" icon="route" class="flex shrink-0 flex-col lg:max-h-[40%]" padding="p-3.5 min-h-0 overflow-y-auto">
            <x-slot:actions>
              <x-ui.badge tone="indigo" size="xs">{{ $booking->shipmentLegs->count() }} Legs</x-ui.badge>
            </x-slot:actions>

            <div class="divide-y divide-border-subtle">
              @foreach ($booking->shipmentLegs as $leg)
                <div class="flex items-start justify-between gap-2.5 py-2.5 first:pt-0 last:pb-0">
                  <div class="min-w-0">
                    <div class="text-xs font-semibold text-ink-primary">
                      Leg #{{ $leg->sequence_order }} &middot; {{ ucwords(strtolower(str_replace('_', ' ', (string) $leg->leg_type))) }}
                    </div>
                    <div class="mt-0.5 text-xs text-ink-secondary truncate">
                      {{ $directory->formatHubLabel($leg->fromHub) ?: 'Pickup' }} &rarr; {{ $directory->formatHubLabel($leg->toHub) ?: 'Delivery' }}
                    </div>
                    <div class="mt-0.5 font-mono text-[11px] text-ink-muted tabular-nums">
                      {{ $leg->transport_mode }}{{ $leg->distance_km === null ? '' : ' · ' . number_format((float) $leg->distance_km, 2) . ' km' }}
                    </div>
                  </div>
                  <x-ui.badge :status="$leg->status" size="xs" data-leg-status-id="{{ $leg->id }}">
                    {{ str_replace('_', ' ', $leg->status) }}
                  </x-ui.badge>
                </div>
              @endforeach
            </div>
          </x-ui.card>
        @endif

        <x-ui.card title="Corridor Milestone Feed" icon="clipboard" class="flex min-h-0 flex-1 flex-col" padding="p-3.5 flex-1 min-h-0 overflow-y-auto">
          <div class="space-y-2.5">
            @forelse ($booking->trackingEvents as $event)
              <div class="rounded-xl border border-border-subtle bg-surface-2/60 p-3 space-y-1">
                <div class="flex items-center justify-between gap-2">
                  <x-ui.badge :status="$event->current_status" size="xs">
                    {{ str_replace('_', ' ', $event->current_status) }}
                  </x-ui.badge>
                  <span class="font-mono text-[11px] tabular-nums text-ink-muted">
                    {{ \Carbon\Carbon::parse($event->event_timestamp)->format('d M, H:i') }}
                  </span>
                </div>
                <h4 class="text-xs font-semibold text-ink-primary">{{ $event->event_name }}</h4>
                @if ($event->latitude && $event->longitude)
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
  </div>
@endsection

@push('scripts')
  @include('customer.tracking_events.partials.corridor-map-script')
@endpush
