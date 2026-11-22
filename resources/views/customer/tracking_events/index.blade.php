@extends('layouts.dashboard')

@section('title', 'Live Cargo Fleet Tracking')

@section('content')
  <x-layout.page-header
    title="Active Fleet & Consignment Tracking"
    subtitle="Live telemetry across your paid multi-modal consignments in transit."
  >
    <x-slot:actions>
      <button
        type="button"
        id="btnShowAllShipments"
        class="d-none min-h-[44px] inline-flex items-center gap-2 rounded-xl border border-border-strong bg-cyan-glow/15 px-3.5 py-2 text-xs font-semibold text-cyan-glow hover:bg-cyan-glow/25 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
      >
        <x-icon name="globe" :size="15" />
        <span>Show All Shipments</span>
      </button>

      <span
        id="customerTrackingStreamBadge"
        class="fc-badge fc-badge-amber min-h-[44px] px-3"
        role="status"
        aria-live="polite"
      >
        <span class="h-2 w-2 rounded-full bg-amber-glow" aria-hidden="true"></span>
        <span>Reconnecting Telemetry Stream...</span>
      </span>
    </x-slot:actions>
  </x-layout.page-header>

  <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-stretch min-w-0">
    <div class="lg:col-span-4 flex flex-col min-w-0">
      <x-ui.card title="Paid Active Consignments" icon="box" padding="p-0" class="flex-1 flex flex-col">
        <x-slot:actions>
          <x-ui.badge tone="cyan" size="xs">{{ $activeShipments->count() }} Paid</x-ui.badge>
        </x-slot:actions>

        <div class="max-h-[380px] lg:max-h-[600px] overflow-y-auto divide-y divide-border-subtle">
          @forelse($activeShipments as $shipment)
            @php
              $origHub = $shipment->originHub ?? $shipment->route?->originPort;
              $destHub = $shipment->destinationHub ?? $shipment->route?->destinationPort;
              $latestEvent = $shipment->trackingEvents->first();
            @endphp
            <div
              class="p-4 cursor-pointer transition hover:bg-surface-2/80 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-cyan-glow [&.is-selected]:bg-cyan-glow/12 [&.is-selected]:ring-1 [&.is-selected]:ring-inset [&.is-selected]:ring-cyan-glow/50"
              role="button"
              tabindex="0"
              aria-label="Focus shipment {{ $shipment->tracking_number }}"
              data-shipment-card="{{ $shipment->id }}"
              onclick="selectShipment('{{ $shipment->id }}')"
              onkeydown="if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); selectShipment('{{ $shipment->id }}'); }"
            >
              <div class="flex items-start justify-between gap-2">
                <span class="font-mono text-sm font-semibold text-cyan-glow tabular-nums">
                  {{ $shipment->tracking_number }}
                </span>
                <x-ui.badge
                  :status="$shipment->cargo_status"
                  size="xs"
                  dot
                  data-list-status="{{ $shipment->id }}"
                >
                  {{ str_replace('_', ' ', $shipment->cargo_status) }}
                </x-ui.badge>
              </div>

              <div class="mt-1.5 text-xs font-medium text-ink-primary">
                <span class="font-mono">{{ $origHub?->id ?? '-' }}</span>
                <span class="text-ink-muted">({{ $origHub?->city ?? '-' }})</span>
                <span class="text-cyan-glow mx-1">&rarr;</span>
                <span class="font-mono">{{ $destHub?->id ?? '-' }}</span>
                <span class="text-ink-muted">({{ $destHub?->city ?? '-' }})</span>
              </div>

              <div class="mt-1.5 flex items-center gap-1.5 text-xs text-ink-muted">
                <x-icon name="radar" :size="13" class="text-crimson-glow shrink-0" />
                <span class="truncate">{{ $latestEvent->event_name ?? 'Paid & Scheduled for Transit' }}</span>
              </div>

              <div class="mt-3 flex justify-end">
                <a
                  href="{{ route('customer.tracking.show', $shipment->id) }}"
                  onclick="event.stopPropagation();"
                  onkeydown="event.stopPropagation();"
                  class="min-h-[44px] inline-flex items-center gap-1.5 rounded-lg border border-border-hairline bg-surface-2 px-3 py-2 text-xs font-semibold text-ink-primary hover:border-border-strong hover:text-cyan-glow transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
                >
                  <span>Detailed Telemetry</span>
                  <x-icon name="route" :size="14" />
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
        </div>
      </x-ui.card>
    </div>

    <div class="lg:col-span-8 flex flex-col min-w-0">
      <x-ui.card title="ASEAN Maritime, Air & Road Corridors" icon="globe" padding="p-0" class="flex-1 flex flex-col overflow-hidden">
        <x-slot:actions>
          <x-ui.badge id="focusedShipmentBanner" tone="slate" size="sm">
            {{ $activeShipments->count() }} Active Vehicles
          </x-ui.badge>
        </x-slot:actions>

        <div
          id="trackingMap"
          class="fc-globe-canvas w-full min-h-[380px] sm:min-h-[480px] lg:min-h-[600px]"
          tabindex="0"
          aria-label="Active shipments 3D satellite globe"
        ></div>
      </x-ui.card>
    </div>
  </div>
@endsection

@push('scripts')
  @include('customer.tracking_events.partials.fleet-map-script')
@endpush
