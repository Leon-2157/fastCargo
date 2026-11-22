@extends('layouts.dashboard')

@section('title', 'Operator Field Terminal')
@section('spatial-mode', '1')

@section('spatial-canvas')
  <x-cockpit-map
    map-id="operatorCockpitMap"
    title="Station Dispatch & Fleet Map"
    :payload="$mapPayload"
    :refresh-url="route('operator.dashboard.map', [], false)"
    height-class="h-full min-h-[calc(100dvh-4rem)]"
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
                Station Dispatch Terminal
              </h1>
              <x-ui.badge :tone="($profile?->is_on_duty ?? true) ? 'emerald' : 'slate'" size="xs" dot>
                {{ ($profile?->is_on_duty ?? true) ? 'ON DUTY' : 'OFF DUTY' }}
              </x-ui.badge>
            </div>
            <p class="mt-0.5 text-xs text-ink-secondary">
              Assigned Hub: <strong class="text-ink-primary">{{ $assignedHub->name ?? 'Regional Terminal' }} ({{ $profile->assigned_hub_id ?? 'IDJKT' }})</strong>
            </p>
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <x-ui.button :href="route('operator.manifests.create')" variant="amber" size="sm" icon="plus">
              New Voyage Manifest
            </x-ui.button>
            <x-ui.button :href="route('operator.fleet.index')" variant="primary" size="sm" icon="radar">
              Live AIS Fleet Map
            </x-ui.button>
          </div>
        </header>

        <div class="h-[260px] sm:h-[320px] xl:hidden pointer-events-none" aria-hidden="true"></div>
      </div>

      <aside class="xl:col-span-5 pointer-events-auto space-y-4 min-w-0" aria-label="Station metrics and active manifests">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 min-w-0">
          <x-ui.kpi label="Pending Bookings" :value="$pendingApprovalsCount" icon="box" tone="amber" :href="route('operator.bookings.index', ['status' => 'DRAFT'])" class="bg-surface-1/85 backdrop-blur-xl" />
          <x-ui.kpi label="Active Manifests" :value="$activeManifestsCount" icon="clipboard" tone="cyan" :href="route('operator.manifests.index')" class="bg-surface-1/85 backdrop-blur-xl" />
          <x-ui.kpi label="Open Incident Tickets" :value="$openIncidentsCount" icon="alert" tone="crimson" :href="route('operator.incidents.index')" class="bg-surface-1/85 backdrop-blur-xl" />
          <x-ui.kpi label="Station KPI Rating" :value="($profile->kpi_rating ?? '5.00') . ' / 5.00'" icon="shield" tone="emerald" :href="route('operator.profile.show')" class="bg-surface-1/85 backdrop-blur-xl" />
        </div>

        <x-ui.card title="Active Station Manifests" icon="ship" padding="p-0" class="bg-surface-1/85 backdrop-blur-xl">
          <x-slot:actions>
            <x-ui.button :href="route('operator.manifests.index')" variant="secondary" size="sm">All Manifests</x-ui.button>
          </x-slot:actions>

          <x-ui.table dense card-mobile>
            <x-slot:head>
              <tr>
                <th>Manifest &amp; Carrier</th>
                <th>Corridor &amp; ETA</th>
                <th>Status</th>
                <th class="text-right">Action</th>
              </tr>
            </x-slot:head>

            @forelse ($recentManifests as $m)
              <tr>
                <td class="min-w-0">
                  <div class="font-mono font-semibold text-cyan-glow tabular-nums">{{ $m->manifest_number }}</div>
                  <div class="text-xs text-ink-muted truncate max-w-[180px]">{{ $m->vessel_or_vehicle_name }} &bull; {{ $m->voyage_number }}</div>
                </td>
                <td class="min-w-0 tabular-nums">
                  <div class="font-mono text-xs font-semibold text-ink-primary">{{ $m->originPort->id ?? '-' }} &rarr; {{ $m->destinationPort->id ?? '-' }}</div>
                  <div class="text-xs text-ink-muted">ETD {{ \Carbon\Carbon::parse($m->departure_eta)->format('d M Y, H:i') }}</div>
                </td>
                <td>
                  <x-ui.badge :status="$m->status" size="xs" dot>{{ str_replace('_', ' ', $m->status) }}</x-ui.badge>
                </td>
                <td class="text-right">
                  <div class="inline-flex items-center justify-end gap-1.5">
                    <button
                      type="button"
                      class="min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-lg border border-border-hairline bg-surface-2/90 text-cyan-glow hover:border-border-strong hover:bg-surface-3 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
                      data-cockpit-focus-map="operatorCockpitMap"
                      data-cockpit-layer="manifest"
                      data-cockpit-item-id="{{ $m->id }}"
                      title="Locate {{ $m->manifest_number }} on map"
                      aria-label="Locate {{ $m->manifest_number }} on map"
                    >
                      <x-icon name="crosshair" :size="16" />
                    </button>
                    <x-ui.button :href="route('operator.manifests.show', $m->id, false)" variant="secondary" size="sm">Manage</x-ui.button>
                  </div>
                </td>
              </tr>
            @empty
              <tr>
                <td colspan="4" class="py-6">
                  <x-ui.empty-state icon="ship" title="No active voyage manifests" description="Create a new voyage manifest to prepare station departure." />
                </td>
              </tr>
            @endforelse
          </x-ui.table>
        </x-ui.card>
      </aside>
    </div>

    <section class="pointer-events-auto space-y-5 min-w-0" aria-label="Station leg dispatch queue and completion reports">
      <x-ui.card
        :title="'Station Leg Dispatch & Handover Queue (' . $stationLegs->count() . ')'"
        subtitle="First-mile & linehaul dispatches unlock automatically upon invoice settlement."
        icon="route"
        padding="p-0"
        class="bg-surface-1/85 backdrop-blur-xl"
      >
        <x-ui.table dense card-mobile>
          <x-slot:head>
            <tr>
              <th>Waybill &amp; Leg</th>
              <th>Segment</th>
              <th>Payment &amp; Status</th>
              <th class="text-right">Action</th>
            </tr>
          </x-slot:head>

          @forelse ($stationLegs as $leg)
            @php
              $booking = $leg->cargoBooking;
              $isPaid = $booking?->invoices?->contains('payment_status', 'PAID_SETTLED') ?? false;
              $isOriginHub = $leg->from_hub_id === ($profile?->assigned_hub_id);
              $isDestHub = $leg->to_hub_id === ($profile?->assigned_hub_id);
            @endphp
            <tr>
              <td class="min-w-0">
                <div class="font-mono font-semibold text-cyan-glow tabular-nums">{{ $booking?->tracking_number ?? '-' }}</div>
                <div class="text-xs text-ink-muted tabular-nums">Leg #{{ $leg->sequence_order }} &middot; {{ str_replace('_', ' ', $leg->leg_type) }} ({{ $leg->transport_mode }})</div>
              </td>
              <td class="font-mono text-xs font-semibold text-ink-primary whitespace-nowrap">
                {{ $leg->from_hub_id ?? 'PIN' }} &rarr; {{ $leg->to_hub_id ?? 'PIN' }}
              </td>
              <td>
                <div class="flex flex-wrap items-center gap-1.5">
                  <x-ui.badge :tone="$isPaid ? 'emerald' : 'slate'" size="xs">{{ $isPaid ? 'PAID_SETTLED' : 'UNPAID' }}</x-ui.badge>
                  <x-ui.badge :status="$leg->status" size="xs">{{ str_replace('_', ' ', $leg->status) }}</x-ui.badge>
                </div>
              </td>
              <td class="text-right">
                @if (in_array($leg->status, ['PENDING', 'ASSIGNED'], true) && ($isOriginHub || $leg->assigned_operator_id === $profile?->id))
                  @if ($isPaid)
                    <form method="POST" action="{{ route('operator.legs.dispatch', $leg->id) }}" class="inline-block">
                      @csrf
                      <x-ui.button type="submit" variant="primary" size="sm" icon="send">Dispatch</x-ui.button>
                    </form>
                  @else
                    <x-ui.badge tone="amber" size="xs">Awaiting Payment</x-ui.badge>
                  @endif
                @elseif (in_array($leg->status, ['IN_TRANSIT', 'ARRIVED_HUB'], true) && $leg->leg_type === 'LAST_MILE' && ($isDestHub || $leg->assigned_operator_id === $profile?->id))
                  <x-ui.button :href="route('operator.epod.form', $leg->cargo_booking_id)" variant="emerald" size="sm" icon="check">Sign ePOD</x-ui.button>
                @elseif (in_array($leg->status, ['IN_TRANSIT', 'ARRIVED_HUB'], true) && ($isDestHub || ($leg->from_hub_id === $leg->to_hub_id && $leg->assigned_operator_id === $profile?->id)))
                  <form method="POST" action="{{ route('operator.legs.handover', $leg->id) }}" class="inline-block">
                    @csrf
                    <x-ui.button type="submit" variant="emerald" size="sm" icon="check">Confirm Handover</x-ui.button>
                  </form>
                @else
                  <x-ui.badge :status="$leg->status" size="xs">{{ $leg->status }}</x-ui.badge>
                @endif
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="4" class="py-6">
                <x-ui.empty-state icon="route" title="No pending multi-leg dispatches" description="Station leg dispatch and handover tasks appear here once paid consignments enter your hub." />
              </td>
            </tr>
          @endforelse
        </x-ui.table>
      </x-ui.card>

      @include('operator.shipment_legs.completion-reports', [
        'completedLegReports' => $completedLegReports,
        'detailRouteName' => 'operator.bookings.show',
      ])
    </section>
  </div>
@endsection
