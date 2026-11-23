@extends('layouts.dashboard')

@section('title', 'Operator Field Terminal')
@section('spatial-mode', '1')

@section('spatial-canvas')
  <x-cockpit-map
    map-id="operatorCockpitMap"
    title="Station Dispatch & Fleet Map"
    :payload="$mapPayload"
    :refresh-url="route('operator.dashboard.map', [], false)"
    height-class="h-full min-h-[380px]"
  />
@endsection

@section('content')
  <div class="pt-36 sm:pt-28 xl:pt-20 pb-12 space-y-4 min-w-0">
    <div class="flex flex-col xl:flex-row xl:items-start xl:justify-between gap-4 min-w-0">
      <header class="pointer-events-auto fc-floating-hud px-4 py-3.5 sm:px-5 flex flex-wrap items-center justify-between gap-3 max-w-3xl">
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-2">
            <h1 class="font-display text-lg sm:text-xl font-semibold tracking-tight text-ink-primary">Station Dispatch Terminal</h1>
            <x-ui.badge :tone="($profile?->is_on_duty ?? true) ? 'emerald' : 'slate'" size="xs" dot>
              {{ ($profile?->is_on_duty ?? true) ? 'ON DUTY' : 'OFF DUTY' }}
            </x-ui.badge>
          </div>
          <p class="mt-0.5 text-xs text-ink-secondary">
            Assigned Hub: <strong class="text-ink-primary">{{ $assignedHub->name ?? 'Regional Terminal' }} ({{ $profile->assigned_hub_id ?? 'IDJKT' }})</strong>
          </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <form method="POST" action="{{ route('operator.profile.duty') }}">
            @csrf
            <x-ui.button type="submit" variant="secondary" size="sm">
              {{ ($profile?->is_on_duty ?? true) ? 'Go Off Duty' : 'Go On Duty' }}
            </x-ui.button>
          </form>
          <x-ui.button :href="route('operator.manifests.create')" variant="amber" size="sm" icon="plus">New Manifest</x-ui.button>
          <x-ui.button type="button" variant="secondary" size="sm" icon="search" data-bs-toggle="modal" data-bs-target="#operatorQrScannerModal">Scan QR Waybill</x-ui.button>
          <x-ui.button :href="route('operator.fleet.index')" variant="primary" size="sm" icon="radar">Live Fleet</x-ui.button>
        </div>
      </header>

      <div class="pointer-events-auto grid grid-cols-2 sm:grid-cols-4 gap-2.5 xl:w-[560px] shrink-0">
        <x-ui.kpi label="Pending Bookings" :value="$pendingApprovalsCount" icon="box" tone="amber" :href="route('operator.bookings.index', ['status' => 'DRAFT'])" class="bg-surface-1/85 backdrop-blur-xl" />
        <x-ui.kpi label="Active Manifests" :value="$activeManifestsCount" icon="clipboard" tone="cyan" :href="route('operator.manifests.index')" class="bg-surface-1/85 backdrop-blur-xl" />
        <x-ui.kpi label="Open Incidents" :value="$openIncidentsCount" icon="alert" tone="crimson" :href="route('operator.incidents.index')" class="bg-surface-1/85 backdrop-blur-xl" />
        <x-ui.kpi label="Station KPI" :value="($profile->kpi_rating ?? '5.00') . '/5'" icon="shield" tone="emerald" :href="route('operator.profile.show')" class="bg-surface-1/85 backdrop-blur-xl" />
      </div>
    </div>

    <x-warehouse.departures :departures="$upcomingDepartures" />

    <section class="pointer-events-auto fc-glass-panel bg-surface-1/88 backdrop-blur-xl overflow-hidden min-w-0" aria-label="Actionable queue strip">
      <div class="px-4 py-2.5 border-b border-border-hairline flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-1.5" role="tablist">
          <button type="button" role="tab" data-op-tab="legs" aria-selected="true" class="min-h-[38px] rounded-lg border border-cyan-glow bg-cyan-glow/15 px-3 text-xs font-semibold text-cyan-glow cursor-pointer">
            Leg Dispatch Queue ({{ $stationLegs->count() }})
          </button>
          <button type="button" role="tab" data-op-tab="manifests" aria-selected="false" class="min-h-[38px] rounded-lg border border-border-hairline bg-surface-2 px-3 text-xs font-semibold text-ink-secondary cursor-pointer">
            Active Manifests ({{ $recentManifests->count() }})
          </button>
          <button type="button" role="tab" data-op-tab="reports" aria-selected="false" class="min-h-[38px] rounded-lg border border-border-hairline bg-surface-2 px-3 text-xs font-semibold text-ink-secondary cursor-pointer">
            Completed Reports ({{ $completedLegReports->count() }})
          </button>
        </div>
        <x-ui.button :href="route('operator.manifests.index')" variant="secondary" size="sm">All Manifests</x-ui.button>
      </div>

      <div data-op-panel="legs">
        <x-ui.table dense card-mobile>
          <x-slot:head>
            <tr>
              <th class="w-10"><input id="bulkSelectAllLegs" type="checkbox" aria-label="Select all legs" class="h-4 w-4 rounded border-border-strong bg-surface-0 text-cyan-glow focus:ring-cyan-glow"></th>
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
              <td>
                <input type="checkbox" value="{{ $leg->id }}" data-bulk-leg-checkbox aria-label="Select leg {{ $booking?->tracking_number }}" class="h-4 w-4 rounded border-border-strong bg-surface-0 text-cyan-glow focus:ring-cyan-glow">
              </td>
              <td class="min-w-0">
                <button type="button" class="font-mono font-semibold text-cyan-glow hover:underline cursor-pointer" data-cockpit-focus-map="operatorCockpitMap" data-cockpit-layer="cargo" data-cockpit-item-id="{{ $booking?->id }}">
                  {{ $booking?->tracking_number ?? '-' }}
                </button>
                <div class="text-xs text-ink-muted">Leg #{{ $leg->sequence_order }} &middot; {{ str_replace('_', ' ', $leg->leg_type) }} ({{ $leg->transport_mode }})</div>
              </td>
              <td class="font-mono text-xs font-semibold text-ink-primary whitespace-nowrap">{{ $leg->from_hub_id ?? 'PIN' }} &rarr; {{ $leg->to_hub_id ?? 'PIN' }}</td>
              <td>
                <div class="flex flex-wrap items-center gap-1.5">
                  <x-ui.badge :tone="$isPaid ? 'emerald' : 'slate'" size="xs">{{ $isPaid ? 'PAID_SETTLED' : 'UNPAID' }}</x-ui.badge>
                  <x-ui.badge :status="$leg->status" size="xs">{{ str_replace('_', ' ', $leg->status) }}</x-ui.badge>
                  @if (($leg->sla_status ?? 'ON_TRACK') === 'BREACHED')
                    <x-ui.badge tone="crimson" size="xs" dot pulse>SLA BREACHED</x-ui.badge>
                  @elseif (($leg->sla_status ?? 'ON_TRACK') === 'WARNING')
                    <x-ui.badge tone="amber" size="xs" dot>SLA {{ $leg->sla_due_at?->diffForHumans(short: true) ?? 'WARNING' }}</x-ui.badge>
                  @endif
                </div>
              </td>
              <td class="text-right">
                <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                  @if ($leg->status === 'IN_TRANSIT')
                    <span class="inline-flex items-center gap-1.5">
                      <span data-gps-live-indicator class="hidden h-2 w-2 rounded-full bg-emerald-glow ais-live-dot" aria-hidden="true"></span>
                      <x-ui.button type="button" variant="secondary" size="sm" icon="crosshair" data-gps-push-url="{{ route('operator.legs.gps-push', $leg->id, false) }}" aria-pressed="false">
                        <span data-gps-btn-label>Broadcast My GPS</span>
                      </x-ui.button>
                    </span>
                  @endif
                  <button type="button" class="min-h-[40px] min-w-[40px] inline-flex items-center justify-center rounded-lg border border-border-hairline bg-surface-2 text-cyan-glow cursor-pointer" data-cockpit-focus-map="operatorCockpitMap" data-cockpit-layer="cargo" data-cockpit-item-id="{{ $booking?->id }}" aria-label="Focus {{ $booking?->tracking_number }}">
                    <x-icon name="crosshair" :size="15" />
                  </button>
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
                </div>
              </td>
            </tr>
          @empty
            <tr><td colspan="5" class="py-5"><x-ui.empty-state icon="route" title="No pending multi-leg dispatches" description="Station leg dispatch and handover tasks appear here once paid consignments enter your hub." /></td></tr>
          @endforelse
        </x-ui.table>
      </div>

      <div data-op-panel="manifests" class="hidden">
        <x-ui.table dense card-mobile>
          <x-slot:head><tr><th>Manifest &amp; Carrier</th><th>Corridor &amp; ETA</th><th>Status</th><th class="text-right">Action</th></tr></x-slot:head>
          @forelse ($recentManifests as $m)
            <tr>
              <td><div class="font-mono font-semibold text-cyan-glow">{{ $m->manifest_number }}</div><div class="text-xs text-ink-muted">{{ $m->vessel_or_vehicle_name }} &bull; {{ $m->voyage_number }}</div></td>
              <td class="font-mono text-xs">{{ $m->originPort->id ?? '-' }} &rarr; {{ $m->destinationPort->id ?? '-' }} <span class="text-ink-muted">({{ \Carbon\Carbon::parse($m->departure_eta)->format('d M H:i') }})</span></td>
              <td><x-ui.badge :status="$m->status" size="xs" dot>{{ str_replace('_', ' ', $m->status) }}</x-ui.badge></td>
              <td class="text-right">
                <div class="inline-flex items-center gap-1.5">
                  <button type="button" class="min-h-[40px] min-w-[40px] inline-flex items-center justify-center rounded-lg border border-border-hairline bg-surface-2 text-cyan-glow cursor-pointer" data-cockpit-focus-map="operatorCockpitMap" data-cockpit-layer="manifest" data-cockpit-item-id="{{ $m->id }}" aria-label="Locate {{ $m->manifest_number }}">
                    <x-icon name="crosshair" :size="15" />
                  </button>
                  <x-ui.button :href="route('operator.manifests.show', $m->id, false)" variant="secondary" size="sm">Manage</x-ui.button>
                </div>
              </td>
            </tr>
          @empty
            <tr><td colspan="4" class="py-5"><x-ui.empty-state icon="ship" title="No active voyage manifests" description="Create a new voyage manifest to prepare station departure." /></td></tr>
          @endforelse
        </x-ui.table>
      </div>

      <div data-op-panel="reports" class="hidden p-4">
        @include('operator.shipment_legs.completion-reports', ['completedLegReports' => $completedLegReports, 'detailRouteName' => 'operator.bookings.show'])
      </div>
    </section>

    <div id="bulkLegActionBar" class="hidden pointer-events-auto fixed bottom-4 left-1/2 -translate-x-1/2 z-40 w-[min(92vw,760px)] fc-glass-panel fc-spacex-frame rounded-2xl border border-cyan-glow/50 bg-surface-0/95 px-4 py-3 shadow-glow-cyan backdrop-blur-xl">
      <form id="bulkLegActionForm" method="POST" action="{{ route('operator.legs.bulk-action', [], false) }}" class="flex flex-wrap items-center justify-between gap-2.5">
        @csrf
        <input type="hidden" name="action" id="bulkActionInput" value="mark_received">
        <div id="bulkLegHiddenInputs"></div>

        <div class="flex items-center gap-2 text-xs font-semibold text-ink-primary">
          <span class="fc-badge fc-badge-cyan font-mono tabular-nums"><span id="bulkSelectedCount">0</span> selected</span>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <select id="bulkManifestSelect" name="manifest_id" aria-label="Target preparing manifest" class="fc-select min-h-[40px] w-48 text-xs">
            <option value="">-- Manifest --</option>
            @foreach ($preparingManifests ?? [] as $pm)
              <option value="{{ $pm->id }}">{{ $pm->manifest_number }} ({{ $pm->origin_port_id }}&rarr;{{ $pm->destination_port_id }})</option>
            @endforeach
          </select>
          <x-ui.button type="button" variant="secondary" size="sm" data-bulk-submit-action="assign_manifest">Assign Manifest</x-ui.button>
          <x-ui.button type="button" variant="emerald" size="sm" data-bulk-submit-action="mark_received">Mark Received</x-ui.button>
          <x-ui.button type="button" variant="primary" size="sm" data-bulk-submit-action="dispatch_batch">Dispatch Batch</x-ui.button>
        </div>
      </form>
    </div>
  </div>

  @include('operator.partials.qr-scanner-modal')
@endsection

@push('scripts')
<script>
  (function () {
    const tabs = document.querySelectorAll('[data-op-tab]');
    const panels = document.querySelectorAll('[data-op-panel]');
    tabs.forEach(function (tab) {
      tab.addEventListener('click', function () {
        const key = tab.getAttribute('data-op-tab');
        tabs.forEach(function (t) {
          const on = t.getAttribute('data-op-tab') === key;
          t.setAttribute('aria-selected', String(on));
          t.className = 'min-h-[38px] rounded-lg border px-3 text-xs font-semibold cursor-pointer ' +
            (on ? 'border-cyan-glow bg-cyan-glow/15 text-cyan-glow' : 'border-border-hairline bg-surface-2 text-ink-secondary');
        });
        panels.forEach(function (p) { p.classList.toggle('hidden', p.getAttribute('data-op-panel') !== key); });
      });
    });
  })();
</script>
@endpush
