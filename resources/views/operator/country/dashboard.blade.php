@extends('layouts.dashboard')

@section('title', 'Country Operator Overview')
@section('spatial-mode', '1')

@section('spatial-canvas')
  <x-cockpit-map
    map-id="countryOverviewMap"
    title="{{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }} Routes & Fallback Corridors"
    :payload="$mapPayload"
    :refresh-url="route('operator.country.maps.routes.data', [], false)"
    height-class="h-full min-h-[360px]"
  />
@endsection

@section('content')
  <div class="pt-36 sm:pt-28 xl:pt-20 pb-14 space-y-5 min-w-0">
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-4 items-start min-w-0">
      <div class="xl:col-span-7 flex flex-col gap-4 min-w-0">
        <header class="pointer-events-auto fc-floating-hud px-4 py-3.5 sm:px-5 flex flex-wrap items-center justify-between gap-3">
          <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
              <h1 class="font-display text-lg sm:text-xl font-semibold tracking-tight text-ink-primary">
                National Operations Command ({{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }})
              </h1>
              <x-ui.badge :tone="$profile?->is_on_duty ? 'emerald' : 'slate'" size="xs" dot>
                {{ $profile?->is_on_duty ? 'ON DUTY' : 'OFF DUTY' }}
              </x-ui.badge>
            </div>
            <p class="mt-0.5 text-xs text-ink-secondary">
              Country Operator (ON): <strong class="text-ink-primary">{{ $user->name }}</strong>
              <span class="font-mono text-ink-muted">({{ $profile->employee_id ?? 'ON' }})</span>
            </p>
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <x-ui.button :href="route('operator.country.bookings.index')" variant="primary" size="sm" icon="box">
              Paid Bookings
            </x-ui.button>
            <x-ui.button :href="route('operator.country.maps.hubs')" variant="secondary" size="sm" icon="globe">
              Hubs &amp; PJH
            </x-ui.button>
            <x-ui.button :href="route('operator.country.fallback.index')" variant="secondary" size="sm" icon="clipboard">
              Fallback ({{ $fallbackQueueCount }})
            </x-ui.button>
          </div>
        </header>

        <div class="h-[260px] sm:h-[320px] xl:hidden pointer-events-none" aria-hidden="true"></div>
      </div>

      <aside class="xl:col-span-5 pointer-events-auto space-y-4 min-w-0" aria-label="Country metrics and active shipments">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 min-w-0">
          <x-ui.kpi
            label="Active Hubs ({{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }})"
            :value="$activeHubsCount"
            icon="globe"
            tone="cyan"
            :href="route('operator.country.maps.hubs')"
            class="bg-surface-1/85 backdrop-blur-xl"
          />
          <x-ui.kpi
            label="Pending Hub Proposals"
            :value="$pendingHubsCount"
            icon="map"
            tone="amber"
            :href="route('operator.country.maps.hubs')"
            class="bg-surface-1/85 backdrop-blur-xl"
          />
          <x-ui.kpi
            label="PJH Officers On Duty"
            :value="$pjhOnDutyCount . ' / ' . $pjhTotalCount"
            icon="users"
            tone="emerald"
            :href="route('operator.country.maps.hubs')"
            class="bg-surface-1/85 backdrop-blur-xl"
          />
          <x-ui.kpi
            label="Empty-Hub Fallback"
            :value="$fallbackQueueCount"
            icon="clipboard"
            tone="indigo"
            :href="route('operator.country.fallback.index')"
            class="bg-surface-1/85 backdrop-blur-xl"
          />
        </div>

        <x-ui.card
          title="Paid Active Shipments Involving {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }}"
          icon="route"
          padding="p-0"
          class="bg-surface-1/85 backdrop-blur-xl"
        >
          <x-slot:actions>
            <div class="flex items-center gap-2">
              <x-ui.button :href="route('operator.country.bookings.index')" variant="primary" size="sm">
                Manage All
              </x-ui.button>
              <x-ui.button :href="route('operator.country.maps.routes')" variant="secondary" size="sm">
                Full Map
              </x-ui.button>
            </div>
          </x-slot:actions>

          <x-ui.table dense card-mobile>
            <x-slot:head>
              <tr>
                <th>Consignment</th>
                <th>Corridor</th>
                <th>Status</th>
                <th class="text-right">Action</th>
              </tr>
            </x-slot:head>

            @forelse($countryActiveShipments as $booking)
              @php
                $origId = $booking->route?->originPort?->id ?? $booking->origin_hub_id ?? '-';
                $destId = $booking->route?->destinationPort?->id ?? $booking->destination_hub_id ?? '-';
              @endphp
              <tr>
                <td class="min-w-0">
                  <div class="font-mono font-semibold text-cyan-glow tabular-nums">
                    {{ $booking->tracking_number }}
                  </div>
                  <div class="text-xs text-ink-muted truncate max-w-[180px]">
                    {{ $booking->shipper?->name ?? 'Shipper' }} &middot; {{ $booking->service_tier ?? 'STANDARD' }}
                  </div>
                </td>
                <td class="font-mono text-xs font-semibold text-ink-primary whitespace-nowrap">
                  {{ $origId }} &rarr; {{ $destId }}
                </td>
                <td>
                  <div class="flex flex-wrap items-center gap-1">
                    <x-ui.badge status="paid" size="xs">PAID</x-ui.badge>
                    <x-ui.badge :status="$booking->cargo_status" size="xs" dot>
                      {{ str_replace('_', ' ', $booking->cargo_status) }}
                    </x-ui.badge>
                    @if($booking->assigned_operator_id === $profile?->id)
                      <x-ui.badge tone="amber" size="xs">FALLBACK</x-ui.badge>
                    @endif
                    @if($booking->shipmentLegs->contains('sla_status', 'BREACHED'))
                      <x-ui.badge tone="crimson" size="xs" dot pulse>SLA BREACHED</x-ui.badge>
                    @elseif($booking->shipmentLegs->contains('sla_status', 'WARNING'))
                      <x-ui.badge tone="amber" size="xs" dot>SLA WARNING</x-ui.badge>
                    @endif
                  </div>
                </td>
                <td class="text-right">
                  <div class="inline-flex items-center justify-end gap-1.5">
                    <button
                      type="button"
                      class="min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-lg border border-border-hairline bg-surface-2/90 text-cyan-glow hover:border-border-strong hover:bg-surface-3 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
                      data-cockpit-focus-map="countryOverviewMap"
                      data-cockpit-layer="cargo"
                      data-cockpit-item-id="{{ $booking->id }}"
                      title="Locate {{ $booking->tracking_number }}"
                      aria-label="Locate {{ $booking->tracking_number }}"
                    >
                      <x-icon name="crosshair" :size="16" />
                    </button>
                    <a
                      href="{{ route('operator.country.bookings.show', $booking->id) }}"
                      class="min-h-[44px] inline-flex items-center gap-1 rounded-lg border border-border-subtle bg-surface-2/90 px-3 py-2 text-xs font-semibold text-ink-primary hover:border-border-strong hover:text-cyan-glow transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
                    >
                      <span>Manage</span>
                    </a>
                  </div>
                </td>
              </tr>
            @empty
              <tr>
                <td colspan="4" class="py-6">
                  <x-ui.empty-state
                    icon="route"
                    title="No active country shipments"
                    description="No active shipments involving {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }} at the moment."
                  />
                </td>
              </tr>
            @endforelse
          </x-ui.table>
        </x-ui.card>
      </aside>
    </div>

    <div class="pointer-events-auto grid grid-cols-1 lg:grid-cols-2 gap-4 min-w-0">
      <x-ui.card title="Hub Quality Scorecard ({{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }})" icon="shield" padding="p-0" class="bg-surface-1/85 backdrop-blur-xl">
        <x-ui.table dense card-mobile>
          <x-slot:head><tr><th>Hub Station</th><th>Tier</th><th>Officers</th><th>Status</th></tr></x-slot:head>
          @forelse($countryHubs ?? [] as $hub)
            @php $onDuty = $hub->operatorProfiles->where('is_on_duty', true)->count(); @endphp
            <tr>
              <td class="font-mono text-xs font-semibold text-cyan-glow">{{ $hub->id }} &middot; {{ $hub->city }}</td>
              <td class="text-xs text-ink-secondary">{{ str_replace('_', ' ', $hub->hub_tier) }}</td>
              <td class="font-mono text-xs tabular-nums">{{ $onDuty }} / {{ $hub->operatorProfiles->count() }} On Duty</td>
              <td><x-ui.badge :tone="$onDuty > 0 ? 'emerald' : 'amber'" size="xs">{{ $onDuty > 0 ? 'STAFFED' : 'ON FALLBACK' }}</x-ui.badge></td>
            </tr>
          @empty
            <tr><td colspan="4" class="py-4 text-center text-xs text-ink-muted">No hubs registered in {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }}.</td></tr>
          @endforelse
        </x-ui.table>
      </x-ui.card>

      <x-ui.card title="SLA &amp; Incident Escalation Queue" icon="alert" padding="p-0" class="bg-surface-1/85 backdrop-blur-xl">
        <x-ui.table dense card-mobile>
          <x-slot:head><tr><th>Waybill</th><th>Type</th><th>Approval</th></tr></x-slot:head>
          @forelse($countryIncidents ?? [] as $inc)
            <tr>
              <td class="font-mono text-xs font-semibold text-cyan-glow">{{ $inc->cargoBooking?->tracking_number ?? '-' }}</td>
              <td class="text-xs text-ink-secondary">{{ str_replace('_', ' ', $inc->incident_type) }}</td>
              <td><x-ui.badge :status="$inc->approval_status" size="xs">{{ str_replace('_', ' ', $inc->approval_status) }}</x-ui.badge></td>
            </tr>
          @empty
            <tr><td colspan="3" class="py-4 text-center text-xs text-ink-muted">No SLA or incident escalations open in {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }}.</td></tr>
          @endforelse
        </x-ui.table>
      </x-ui.card>
    </div>

    <div class="pointer-events-auto min-w-0">
      @include('operator.shipment_legs.completion-reports', [
        'completedLegReports' => $completedLegReports,
        'detailRouteName' => 'operator.country.bookings.show',
      ])
    </div>
  </div>
    <x-shipment.hub-quality :scorecard="$hubQuality" />
@endsection
