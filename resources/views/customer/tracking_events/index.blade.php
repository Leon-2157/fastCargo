@extends('layouts.dashboard')

@section('title', 'Live Cargo Fleet Tracking')
@section('align-dashboard-content', '1')
@section('cockpit-viewport', 'lg:h-dvh lg:overflow-hidden')

@php
  $modeTabs = [
    'ALL' => __('tracking.all_modes'),
    'SEA' => __('dashboard.sea'),
    'AIR' => __('dashboard.air'),
    'TRUCK' => __('dashboard.truck'),
  ];
@endphp

@section('content')
  <div class="grid min-h-0 flex-1 grid-cols-1 items-stretch gap-3 lg:grid-cols-12 lg:grid-rows-[minmax(0,2.35fr)_minmax(0,1fr)]">
    <div class="flex min-h-0 min-w-0 flex-col lg:col-span-4">
      <x-ui.card :title="__('tracking.paid_consignments')" icon="box" padding="p-0 flex flex-1 flex-col min-h-0 overflow-hidden" class="flex h-full min-h-0 flex-col">
        <x-slot:actions>
          <x-ui.badge tone="cyan" size="xs">{{ $activeShipments->count() }} Paid</x-ui.badge>
        </x-slot:actions>

        @if (count($shipmentsMapData) > 0)
          <div class="shrink-0 space-y-2 border-b border-border-subtle px-3 py-2.5">
            <div class="flex flex-wrap items-center gap-1 rounded-lg border border-border-subtle bg-surface-0/70 p-0.5" role="group" aria-label="{{ __('tracking.fleet_overview') }}">
              @foreach ($modeTabs as $modeKey => $modeLabel)
                <button
                  type="button"
                  data-tracking-mode-filter="{{ $modeKey }}"
                  aria-pressed="{{ $modeKey === 'ALL' ? 'true' : 'false' }}"
                  class="fc-dashboard-choice flex-1 gap-1 tabular-nums"
                >
                  <span>{{ $modeLabel }}</span>
                  <span class="text-[11px] opacity-75">{{ $fleetSummary['modes'][$modeKey] ?? 0 }}</span>
                </button>
              @endforeach
            </div>

            <input
              type="search"
              data-tracking-search
              class="fc-input min-h-9 py-1.5 text-xs"
              aria-label="{{ __('tracking.search_placeholder') }}"
              placeholder="{{ __('tracking.search_placeholder') }}"
            >
          </div>
        @endif

        <div class="min-h-0 flex-1 divide-y divide-border-subtle overflow-y-auto">
          @forelse ($shipmentsMapData as $item)
            <div
              class="cursor-pointer px-3.5 py-3 transition hover:bg-surface-2/80 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-cyan-glow [&.is-selected]:bg-cyan-glow/12 [&.is-selected]:ring-1 [&.is-selected]:ring-inset [&.is-selected]:ring-cyan-glow/55"
              role="button"
              tabindex="0"
              aria-label="Focus shipment {{ $item['tracking_number'] }}"
              data-shipment-card="{{ $item['id'] }}"
              data-mode="{{ $item['mode_key'] }}"
              onclick="selectShipment('{{ $item['id'] }}')"
              onkeydown="if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); selectShipment('{{ $item['id'] }}'); }"
            >
              <div class="flex items-center justify-between gap-2">
                <div class="flex min-w-0 items-center gap-1.5">
                  <span class="truncate font-mono text-sm font-bold text-cyan-glow tabular-nums">{{ $item['tracking_number'] }}</span>
                  <x-ui.badge :tone="$item['service_tier'] === 'EXPRESS' ? 'indigo' : 'cyan'" size="xs">{{ $item['service_tier'] }}</x-ui.badge>
                </div>
                <x-ui.badge :status="$item['cargo_status']" size="xs" dot data-list-status="{{ $item['id'] }}">
                  {{ str_replace('_', ' ', $item['cargo_status']) }}
                </x-ui.badge>
              </div>

              <div class="mt-1.5 flex items-center gap-1.5 text-[13px] font-medium text-ink-primary">
                <x-icon :name="['SEA' => 'ship', 'AIR' => 'plane', 'TRUCK' => 'truck'][$item['mode_key']]" :size="14" class="shrink-0 text-cyan-300" />
                <span class="truncate">{{ $item['route_label'] }}</span>
              </div>

              <div class="mt-2 flex items-center justify-between gap-2">
                <div class="flex min-w-0 flex-1 items-center gap-2">
                  <span class="h-1.5 w-16 shrink-0 overflow-hidden rounded-full bg-surface-3" aria-hidden="true">
                    <span class="block h-full rounded-full bg-cyan-400" style="width: {{ $item['progress_pct'] }}%"></span>
                  </span>
                  <span class="shrink-0 font-mono text-[11px] font-semibold text-ink-secondary tabular-nums">{{ $item['progress_pct'] }}%</span>
                  <span class="truncate text-xs text-ink-muted">{{ $item['latest_event'] }}</span>
                </div>

                <a
                  href="{{ $item['detail_url'] }}"
                  onclick="event.stopPropagation();"
                  onkeydown="event.stopPropagation();"
                  class="fc-dashboard-pill-btn min-h-8 px-2.5 text-[11px]"
                >
                  {{ __('dashboard.detail') }}
                </a>
              </div>
            </div>
          @empty
            <div class="p-6">
              <x-ui.empty-state
                icon="radar"
                title="No paid active shipments"
                description="No paid active shipments currently in transit."
              />
            </div>
          @endforelse

          <div hidden data-tracking-empty class="p-6 text-center text-xs text-ink-secondary">
            <p>{{ __('tracking.no_matching') }}</p>
            <button type="button" data-tracking-reset class="fc-dashboard-pill-btn mt-2">{{ __('tracking.reset_filter') }}</button>
          </div>
        </div>
      </x-ui.card>
    </div>

    <div class="flex min-h-0 min-w-0 flex-col lg:col-span-8">
      <x-ui.card :title="__('tracking.active_corridors')" icon="globe" padding="p-0 flex flex-1 flex-col min-h-0 overflow-hidden" class="flex h-full min-h-0 flex-col">
        <x-slot:actions>
          <button
            type="button"
            id="btnShowAllShipments"
            class="d-none inline-flex min-h-8 items-center gap-1.5 rounded-lg border border-border-strong bg-cyan-glow/15 px-3 py-1 text-xs font-semibold text-cyan-glow transition hover:bg-cyan-glow/25 cursor-pointer"
          >
            <x-icon name="globe" :size="14" />
            <span>{{ __('tracking.show_all') }}</span>
          </button>
          <x-ui.badge id="focusedShipmentBanner" tone="slate" size="sm">
            {{ __('tracking.active_vehicles', ['count' => $activeShipments->count()]) }}
          </x-ui.badge>
        </x-slot:actions>

        <div
          id="trackingMap"
          class="fc-globe-canvas min-h-[340px] w-full flex-1 lg:min-h-0"
          tabindex="0"
          aria-label="Active shipments map"
        ></div>
      </x-ui.card>
    </div>

    <div class="min-h-0 min-w-0 lg:col-span-12">
      @include('customer.tracking_events.partials.telemetry-strip')
    </div>
  </div>
@endsection

@push('scripts')
  @include('customer.tracking_events.partials.fleet-map-script')
@endpush
