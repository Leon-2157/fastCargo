@extends('layouts.dashboard')

@section('title', __('Tracking') . ' · ' . $booking->tracking_number)
@section('align-dashboard-content', '1')
@section('cockpit-viewport', 'lg:h-dvh lg:overflow-hidden')

@php
  $directory = app(\App\Modules\Shared\Services\CountryDirectoryService::class);
  $tz = app(\App\Modules\Shared\Services\UserTimezoneService::class);
  $activity = app(\App\Modules\Customer\Services\CustomerDashboardActivity::class);
  $currentUser = auth('customer')->user();
  $originHub = $booking->originHub ?? $booking->route?->originPort;
  $destHub = $booking->destinationHub ?? $booking->route?->destinationPort;
  $originLabel = $directory->formatHubLabel($originHub) ?: ($originHub?->name ?? __('Origin'));
  $destLabel = $directory->formatHubLabel($destHub) ?: ($destHub?->name ?? __('Destination'));
  $carrierName = $booking->carrier?->name;
  $showHud = in_array($booking->cargo_status, ['SAILING', 'IN_TRANSIT', 'OUT_FOR_DELIVERY'], true) || ! empty($liveSnapshot['live']);
@endphp

@section('content')
  <div class="flex min-h-0 flex-1 flex-col gap-3">
    <div class="shrink-0">
      <x-layout.page-header :title="__('Tracking') . ' · ' . $booking->tracking_number">
        <x-slot:breadcrumbs>
          <a href="{{ route('customer.bookings.index') }}" class="inline-flex min-h-[36px] sm:min-h-0 items-center text-blue-700 hover:underline">
            {{ __('nav.my_bookings') }}
          </a>
          <span aria-hidden="true">/</span>
          <span aria-current="page" class="font-mono text-ink-primary">{{ $booking->tracking_number }}</span>
        </x-slot:breadcrumbs>

        <x-slot:actions>
          @if ($booking->total_distance_km !== null)
            <x-ui.badge tone="slate" size="sm" class="font-mono tabular-nums">
              {{ __('booking.total_distance', ['km' => number_format((float) $booking->total_distance_km, 2)]) }}
            </x-ui.badge>
          @endif
          <x-ui.button :href="route('customer.bookings.show', $booking->id)" variant="secondary" size="sm" icon="box">
            {{ __('Consignment Details') }}
          </x-ui.button>
        </x-slot:actions>
      </x-layout.page-header>
    </div>

    <div class="grid min-h-0 flex-1 grid-cols-1 items-stretch gap-3 lg:grid-cols-12">
      <div class="flex min-h-0 min-w-0 flex-col gap-3 lg:col-span-8">
        <x-maps.corridor-map
          map-id="shipmentMap"
          :title="__('Live Corridor Position')"
          class="min-h-0 flex-1"
          height-class="h-full! min-h-[300px]! lg:min-h-0!"
          :show-hud="$showHud"
          :initial-status="$booking->cargo_status"
        />

        @include('components.shipment.arrival-estimate')

        <x-ui.card :title="__('Door-to-Door Endpoints & Transit Summary')" icon="map" class="shrink-0" padding="p-3.5">
          <div class="grid grid-cols-1 gap-3 text-xs md:grid-cols-3">
            <div class="rounded-xl border border-slate-200 bg-slate-50 space-y-1 p-3">
              <div class="font-semibold uppercase tracking-wider text-emerald-700">{{ __('Origin Pickup') }}</div>
              <div class="line-clamp-2 font-semibold text-ink-primary break-words">{{ $booking->origin_address ?: ($originHub?->name ?? $originLabel) }}</div>
              <p class="truncate text-ink-secondary">{{ __('Origin Hub') }} &middot; {{ $originLabel }}</p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-slate-50 space-y-1 p-3">
              <div class="font-semibold uppercase tracking-wider text-rose-700">{{ __('Destination Delivery') }}</div>
              <div class="line-clamp-2 font-semibold text-ink-primary break-words">{{ $booking->destination_address ?: ($destHub?->name ?? $destLabel) }}</div>
              <p class="truncate text-ink-secondary">{{ __('Destination Hub') }} &middot; {{ $destLabel }}</p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-slate-50 space-y-1.5 p-3">
              <div class="flex items-center justify-between gap-2">
                <span class="font-semibold uppercase tracking-wider text-blue-700">{{ __('Transit Summary') }}</span>
                <x-ui.badge :tone="$booking->service_tier === 'EXPRESS' ? 'indigo' : 'cyan'" size="xs">{{ __(str_replace('_', ' ', $booking->service_tier ?: 'REGULAR')) }}</x-ui.badge>
              </div>
              <div class="flex justify-between gap-2 text-ink-secondary">
                <span>{{ __('Carrier') }}</span>
                <strong class="truncate text-ink-primary">{{ $carrierName ?: __('Carrier not assigned') }}</strong>
              </div>
              <div class="flex justify-between gap-2 text-ink-secondary tabular-nums">
                <span>{{ __('Load') }}</span>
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
          <x-ui.card :title="__('Multi-Leg Chain')" icon="route" class="flex shrink-0 flex-col lg:max-h-[40%]" padding="p-3.5 min-h-0 overflow-y-auto">
            <x-slot:actions>
              <x-ui.badge tone="indigo" size="xs">{{ $booking->shipmentLegs->count() }} {{ __('Legs') }}</x-ui.badge>
            </x-slot:actions>

            <div class="divide-y divide-border-subtle">
              @foreach ($booking->shipmentLegs as $leg)
                @php
                  $legFromLabel = $leg->leg_type === 'FIRST_MILE' ? __('Pickup') : ($directory->formatHubLabel($leg->fromHub) ?: __('Pickup'));
                  $legToLabel = $leg->leg_type === 'LAST_MILE' ? __('Delivery') : ($directory->formatHubLabel($leg->toHub) ?: __('Delivery'));
                @endphp
                <button
                  type="button"
                  data-corridor-focus-leg="{{ $leg->id }}"
                  aria-pressed="false"
                  title="{{ __('Focus this leg on the map') }}"
                  class="flex w-full items-start justify-between gap-2.5 rounded-lg px-2 py-2.5 text-left transition hover:bg-slate-100/80 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                >
                  <div class="min-w-0">
                    <div class="text-xs font-semibold text-ink-primary">
                      {{ __('Leg') }} #{{ $leg->sequence_order }} &middot; {{ __(ucwords(strtolower(str_replace('_', ' ', (string) $leg->leg_type)))) }}
                    </div>
                    <div class="mt-0.5 text-xs text-ink-secondary truncate">
                      {{ $legFromLabel }} &rarr; {{ $legToLabel }}
                    </div>
                    <div class="mt-0.5 font-mono text-[11px] text-ink-muted tabular-nums">
                      {{ __(str_replace('_', ' ', (string) $leg->transport_mode)) }}{{ $leg->distance_km === null ? '' : ' · ' . number_format((float) $leg->distance_km, 2) . ' km' }}
                    </div>
                  </div>
                  <x-ui.badge :status="$leg->status" size="xs" :dot="true" data-leg-status-id="{{ $leg->id }}">
                    {{ __(str_replace('_', ' ', $leg->status)) }}
                  </x-ui.badge>
                </button>
              @endforeach
            </div>
          </x-ui.card>
        @endif

        <x-ui.card :title="__('Corridor Milestone Feed')" icon="clipboard" class="flex min-h-0 flex-1 flex-col" padding="p-3.5 flex-1 min-h-0 overflow-y-auto">
          <div class="space-y-2.5" data-milestone-feed="customer">
            @forelse ($booking->trackingEvents as $event)
              <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 space-y-1">
                <div class="flex items-center justify-between gap-2">
                  <x-ui.badge :status="$event->current_status" size="xs" :dot="true">
                    {{ __(str_replace('_', ' ', $event->current_status)) }}
                  </x-ui.badge>
                  <span class="font-mono text-[11px] tabular-nums text-ink-muted">
                    {{ $tz->format($event->effectiveTimestamp(), $currentUser, 'd M, H:i T') }}
                  </span>
                </div>
                <h4 class="text-xs font-semibold text-ink-primary">{{ $activity->localizeNotificationText($event->description()) }}</h4>
                @if ($metadata = $event->displayMetadata())
                  <p class="text-[11px] text-ink-muted">{{ $metadata }}</p>
                @endif
                @if ($event->hasPositionEvidence())
                  <div class="font-mono text-[11px] tabular-nums text-ink-muted">
                    {{ number_format($event->latitude, 4) }}, {{ number_format($event->longitude, 4) }}
                  </div>
                @endif
              </div>
            @empty
              <x-ui.empty-state
                icon="clipboard"
                :title="__('No events logged yet')"
                :description="__('Tracking milestones will appear as your cargo clears each corridor checkpoint.')"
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
