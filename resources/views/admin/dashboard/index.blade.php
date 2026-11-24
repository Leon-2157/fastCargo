@extends('layouts.dashboard')

@section('title', 'Administrative Governance Cockpit')
@section('spatial-mode', '1')

@section('spatial-canvas')
  <x-cockpit-map
    map-id="adminCockpitMap"
    title="Network Spatial Operations Map"
    :payload="$mapPayload"
    :refresh-url="route('admin.dashboard.map', [], false)"
    height-class="h-full min-h-[380px]"
  />
@endsection

@section('content')
  <div class="pt-36 sm:pt-28 xl:pt-20 pb-14 space-y-4 min-w-0">
    <div class="flex flex-col xl:flex-row xl:items-start xl:justify-between gap-4 min-w-0">
      <header class="pointer-events-auto fc-floating-hud px-4 py-3.5 sm:px-5 flex flex-wrap items-center justify-between gap-3 max-w-2xl">
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-2">
            <h1 class="font-display text-lg sm:text-xl font-semibold tracking-tight text-ink-primary">Executive Governance Cockpit</h1>
            <x-ui.badge status="admin" size="xs" dot>{{ $user->admin_role ?? 'SUPER_ADMIN' }}</x-ui.badge>
          </div>
          <p class="mt-0.5 text-xs text-ink-secondary">Master Control: ASEAN cross-border corridor &amp; escrow oversight.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 shrink-0">
          <x-ui.button :href="route('admin.invitations.index')" variant="primary" size="sm" icon="users">Applications</x-ui.button>
          <x-ui.button :href="route('admin.settings.index')" variant="secondary" size="sm" icon="settings">Config</x-ui.button>
        </div>
      </header>

      <div class="pointer-events-auto grid grid-cols-2 sm:grid-cols-3 gap-2.5 xl:w-[680px] shrink-0">
        <x-ui.kpi label="Network Users" :value="$totalUsersCount" icon="users" tone="cyan" :href="route('admin.users.index')" class="bg-surface-1/85 backdrop-blur-xl" />
        <x-ui.kpi label="Active Shipments" :value="$activeShipmentsCount ?? 0" icon="route" tone="indigo" :href="route('admin.maps.routes')" class="bg-surface-1/85 backdrop-blur-xl" />
        <x-ui.kpi label="Pending Apps / Hubs" :value="($pendingOperatorApplications ?? 0) + ($pendingHubsCount ?? 0)" icon="shield" tone="amber" :href="route('admin.invitations.index')" class="bg-surface-1/85 backdrop-blur-xl" />
        <x-ui.kpi label="Open Incidents" :value="$openIncidentsCount ?? 0" icon="alert" tone="crimson" :href="route('admin.incidents.index')" class="bg-surface-1/85 backdrop-blur-xl" />
        <x-ui.kpi label="Locked Escrow" :value="'IDR ' . number_format($totalEscrowLocked, 0, ',', '.')" icon="clipboard" tone="indigo" :href="route('admin.finance.escrow')" class="bg-surface-1/85 backdrop-blur-xl" />
        <x-ui.kpi label="Settled Revenue" :value="'IDR ' . number_format($totalRevenueInvoiced, 0, ',', '.')" icon="check" tone="emerald" :href="route('admin.finance.index')" class="bg-surface-1/85 backdrop-blur-xl" />
      </div>
    </div>

    <div class="pointer-events-auto grid grid-cols-1 lg:grid-cols-12 gap-4 items-start min-w-0">
      <div class="lg:col-span-5 min-w-0">
        <x-ui.card title="Pending Governance Actions" icon="shield" padding="p-0" class="bg-surface-1/88 backdrop-blur-xl">
          <x-slot:actions>
            <x-ui.badge tone="amber" size="xs">{{ ($pendingInvitations->count() ?? 0) + ($openIncidents->count() ?? 0) }} Queued</x-ui.badge>
          </x-slot:actions>
          <div class="divide-y divide-border-subtle text-xs">
            @foreach($pendingInvitations ?? [] as $inv)
              <div class="p-3.5 flex items-center justify-between gap-2">
                <div class="min-w-0">
                  <div class="font-semibold text-ink-primary truncate">{{ $inv->applicant_name ?? $inv->email }}</div>
                  <div class="text-ink-muted">Operator Application &middot; {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($inv->assigned_country_code) ?: 'ASEAN' }}</div>
                </div>
                <x-ui.button :href="route('admin.invitations.show', $inv->id)" variant="secondary" size="sm">Review</x-ui.button>
              </div>
            @endforeach
            @foreach($openIncidents ?? [] as $inc)
              <div class="p-3.5 flex items-center justify-between gap-2">
                <div class="min-w-0">
                  <div class="font-mono font-semibold text-crimson-glow">{{ $inc->cargoBooking?->tracking_number ?? '-' }}</div>
                  <div class="text-ink-muted">{{ str_replace('_', ' ', $inc->incident_type) }}</div>
                </div>
                <x-ui.button :href="route('admin.incidents.show', $inc->id)" variant="danger" size="sm">Adjudicate</x-ui.button>
              </div>
            @endforeach
            @if(($pendingInvitations->isEmpty() ?? true) && ($openIncidents->isEmpty() ?? true))
              <div class="p-5 text-center text-ink-muted">All governance queues are clear.</div>
            @endif
          </div>
        </x-ui.card>
      </div>

      <div class="lg:col-span-7 min-w-0">
        <x-ui.card title="Live ASEAN Shipments" icon="route" padding="p-0" class="bg-surface-1/88 backdrop-blur-xl">
          <x-slot:actions><x-ui.badge tone="emerald" size="xs" dot>AUDIT COMPLIANT</x-ui.badge></x-slot:actions>
          <x-ui.table dense card-mobile>
            <x-slot:head><tr><th>Consignment</th><th>Corridor &amp; Value</th><th>Status</th><th class="text-right">Action</th></tr></x-slot:head>
            @forelse($recentBookings as $b)
              @php
                $isRunning = ! in_array($b->cargo_status, ['DELIVERED', 'CANCELLED'], true);
                $bOrigin = $b->originHub?->id ?? $b->route?->originPort?->id ?? '-';
                $bDest = $b->destinationHub?->id ?? $b->route?->destinationPort?->id ?? '-';
              @endphp
              <tr>
                <td class="min-w-0">
                  <button type="button" class="font-mono font-semibold text-cyan-glow hover:underline cursor-pointer" data-cockpit-focus-map="adminCockpitMap" data-cockpit-layer="cargo" data-cockpit-item-id="{{ $b->id }}">
                    {{ $b->tracking_number }}
                  </button>
                  <div class="text-xs text-ink-muted truncate max-w-[180px]">{{ $b->shipper->name ?? 'Shipper' }} &bull; {{ $b->booking_type }}</div>
                </td>
                <td class="tabular-nums">
                  <div class="font-mono text-xs font-semibold text-ink-primary">{{ $bOrigin }} &rarr; {{ $bDest }}</div>
                  <div class="font-mono text-xs text-ink-muted">IDR {{ number_format($b->declared_goods_value, 0, ',', '.') }}</div>
                </td>
                <td><x-ui.badge :status="$b->cargo_status" size="xs" dot>{{ str_replace('_', ' ', $b->cargo_status) }}</x-ui.badge></td>
                <td class="text-right">
                  <div class="inline-flex items-center gap-1.5">
                    @if($isRunning)
                      <button type="button" class="min-h-[40px] min-w-[40px] inline-flex items-center justify-center rounded-lg border border-border-hairline bg-surface-2 text-cyan-glow cursor-pointer" data-cockpit-focus-map="adminCockpitMap" data-cockpit-layer="cargo" data-cockpit-item-id="{{ $b->id }}" aria-label="Locate {{ $b->tracking_number }}">
                        <x-icon name="crosshair" :size="15" />
                      </button>
                    @endif
                    <a href="{{ route('tracking.public', ['trackingNumber' => $b->tracking_number], false) }}" class="min-h-[40px] inline-flex items-center gap-1 rounded-lg border border-border-subtle bg-surface-2 px-3 text-xs font-semibold text-ink-primary hover:text-cyan-glow">
                      <x-icon name="route" :size="14" /><span>Track</span>
                    </a>
                  </div>
                </td>
              </tr>
            @empty
              <tr><td colspan="4" class="py-6"><x-ui.empty-state icon="box" title="No active bookings recorded" description="Cross-border cargo shipments will appear here as shippers confirm bookings." /></td></tr>
            @endforelse
          </x-ui.table>
        </x-ui.card>
      </div>
    </div>
  </div>
    <x-shipment.hub-quality :scorecard="$hubQuality" />
@endsection
