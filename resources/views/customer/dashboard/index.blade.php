@extends('layouts.dashboard')

@section('title', 'Customer Cargo Cockpit')
@section('spatial-mode', '1')

@section('spatial-canvas')
  <x-cockpit-map
    map-id="customerCockpitMap"
    title="My Consignment Corridor Map"
    :payload="$mapPayload"
    :refresh-url="route('customer.dashboard.map', [], false)"
    height-class="h-full min-h-[calc(100dvh-4rem)]"
  />
@endsection

@section('content')
  <div class="pt-36 sm:pt-28 xl:pt-20 pb-14 min-w-0">
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-4 items-start min-w-0">
      <div class="xl:col-span-7 flex flex-col gap-4 min-w-0">
        <header class="pointer-events-auto fc-floating-hud px-4 py-3.5 sm:px-5 flex flex-wrap items-center justify-between gap-3">
          <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
              <h1 class="font-display text-lg sm:text-xl font-semibold tracking-tight text-ink-primary">
                Customer Cargo Cockpit
              </h1>
              <x-ui.badge status="customer" size="xs" dot>
                {{ str_replace('_', ' ', $user->user_type) }}
              </x-ui.badge>
            </div>
            <p class="mt-0.5 text-xs text-ink-secondary">
              Live ASEAN satellite corridor overview and active consignment telemetry.
            </p>
          </div>

          <x-ui.button
            :href="route('customer.bookings.create')"
            variant="primary"
            size="sm"
            icon="plus"
          >
            New Cargo Booking
          </x-ui.button>
        </header>

        <div class="h-[260px] sm:h-[320px] xl:hidden pointer-events-none" aria-hidden="true"></div>
      </div>

      <aside class="xl:col-span-5 pointer-events-auto space-y-4 min-w-0" aria-label="Customer metrics and recent consignments">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 min-w-0">
          <x-ui.kpi
            label="Active Shipments"
            :value="$activeBookingsCount"
            icon="box"
            tone="cyan"
            :href="route('customer.tracking.index')"
            class="bg-surface-1/85 backdrop-blur-xl"
          />
          <x-ui.kpi
            label="Completed Delivery"
            :value="$deliveredBookingsCount"
            icon="check"
            tone="emerald"
            class="bg-surface-1/85 backdrop-blur-xl"
          />
          <x-ui.kpi
            label="Outstanding Invoices"
            :value="'IDR ' . number_format($unpaidInvoices, 0, ',', '.')"
            icon="file"
            tone="amber"
            :href="route('customer.invoices.index')"
            class="bg-surface-1/85 backdrop-blur-xl"
          />
          <x-ui.kpi
            label="Account Tier"
            :value="str_replace('_', ' ', $user->user_type)"
            icon="shield"
            tone="indigo"
            :href="route('customer.profile.show')"
            class="bg-surface-1/85 backdrop-blur-xl"
          />
        </div>

        <x-ui.card
          title="Recent Consignments & Waybills"
          icon="route"
          padding="p-0"
          class="bg-surface-1/85 backdrop-blur-xl"
        >
          <x-slot:actions>
            <x-ui.button :href="route('customer.bookings.index')" variant="secondary" size="sm">
              View All
            </x-ui.button>
          </x-slot:actions>

          <x-ui.table dense card-mobile>
            <x-slot:head>
              <tr>
                <th>Waybill &amp; Cargo</th>
                <th>Corridor</th>
                <th>Status</th>
                <th class="text-right">Action</th>
              </tr>
            </x-slot:head>

            @forelse($recentBookings as $b)
              @php
                $targetLayer = in_array($b->cargo_status, ['DELIVERED', 'CANCELLED'], true) ? 'all' : 'active';
                $bOrigin = $b->originHub ?? $b->route?->originPort;
                $bDest = $b->destinationHub ?? $b->route?->destinationPort;
              @endphp
              <tr>
                <td class="min-w-0">
                  <div class="font-mono font-semibold text-cyan-glow tabular-nums">
                    {{ $b->tracking_number }}
                  </div>
                  <div class="text-xs text-ink-muted tabular-nums">
                    {{ $b->service_tier ?: $b->booking_type }} &middot; {{ $b->total_weight_kg }} kg / {{ $b->total_volume_cbm }} cbm
                  </div>
                </td>
                <td class="min-w-0">
                  <div class="font-mono text-xs font-semibold text-ink-primary">
                    {{ $bOrigin?->id ?? '-' }} &rarr; {{ $bDest?->id ?? '-' }}
                  </div>
                  <div class="text-xs text-ink-muted truncate max-w-[160px]">
                    {{ $bOrigin?->city ?? '-' }} to {{ $bDest?->city ?? '-' }}
                  </div>
                </td>
                <td>
                  <x-ui.badge :status="$b->cargo_status" size="xs" dot>
                    {{ str_replace('_', ' ', $b->cargo_status) }}
                  </x-ui.badge>
                </td>
                <td class="text-right">
                  <div class="inline-flex items-center justify-end gap-1.5">
                    <button
                      type="button"
                      class="min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-lg border border-border-hairline bg-surface-2/90 text-cyan-glow hover:border-border-strong hover:bg-surface-3 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
                      data-cockpit-focus-map="customerCockpitMap"
                      data-cockpit-layer="{{ $targetLayer }}"
                      data-cockpit-item-id="{{ $b->id }}"
                      title="Locate {{ $b->tracking_number }} on map"
                      aria-label="Locate {{ $b->tracking_number }} on map"
                    >
                      <x-icon name="crosshair" :size="16" />
                    </button>
                    <a
                      href="{{ route('customer.tracking.show', $b->id, false) }}"
                      class="min-h-[44px] inline-flex items-center gap-1.5 rounded-lg border border-border-subtle bg-surface-2/90 px-3 py-2 text-xs font-semibold text-ink-primary hover:border-border-strong hover:text-cyan-glow transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
                    >
                      <x-icon name="map" :size="14" />
                      <span>Track</span>
                    </a>
                  </div>
                </td>
              </tr>
            @empty
              <tr>
                <td colspan="4" class="py-6">
                  <x-ui.empty-state
                    icon="box"
                    title="No cargo shipments yet"
                    description="Create a new consignment booking to track vessels, flights, and trucks on the 3D globe."
                  >
                    <x-slot:actions>
                      <x-ui.button :href="route('customer.bookings.create')" variant="primary" size="sm" icon="plus">
                        New Cargo Booking
                      </x-ui.button>
                    </x-slot:actions>
                  </x-ui.empty-state>
                </td>
              </tr>
            @endforelse
          </x-ui.table>
        </x-ui.card>
      </aside>
    </div>
  </div>
@endsection
