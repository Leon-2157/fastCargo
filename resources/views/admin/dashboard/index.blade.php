@extends('layouts.dashboard')

@section('title', 'Administrative Governance Cockpit')
@section('spatial-mode', '1')

@section('spatial-canvas')
  <x-cockpit-map
    map-id="adminCockpitMap"
    title="Network Spatial Operations Map"
    :payload="$mapPayload"
    :refresh-url="route('admin.dashboard.map', [], false)"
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
                Executive Governance Cockpit
              </h1>
              <x-ui.badge status="admin" size="xs" dot>
                {{ $user->admin_role ?? 'SUPER_ADMIN' }}
              </x-ui.badge>
            </div>
            <p class="mt-0.5 text-xs text-ink-secondary">
              Master Control: FastCargo Enterprise System &bull; ASEAN cross-border corridor &amp; escrow oversight.
            </p>
          </div>

          <div class="flex flex-wrap items-center gap-2 shrink-0">
            <x-ui.button :href="route('admin.invitations.index')" variant="primary" size="sm" icon="users">
              Review Applications
            </x-ui.button>
            <x-ui.button :href="route('admin.settings.index')" variant="secondary" size="sm" icon="settings">
              System Config
            </x-ui.button>
          </div>
        </header>

        <div class="h-[260px] sm:h-[320px] xl:hidden pointer-events-none" aria-hidden="true"></div>
      </div>

      <aside class="xl:col-span-5 pointer-events-auto space-y-4 min-w-0" aria-label="Governance KPIs and live network cargo">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 min-w-0">
          <x-ui.kpi
            label="Total Network Users"
            :value="$totalUsersCount"
            icon="users"
            tone="cyan"
            :href="route('admin.users.index')"
            class="bg-surface-1/85 backdrop-blur-xl"
          />
          <x-ui.kpi
            label="Pending Operator Apps"
            :value="$pendingOperatorApplications"
            icon="shield"
            tone="amber"
            :trend="$pendingOperatorApplications > 0 ? 'Needs Review' : null"
            trend-tone="crimson"
            :href="route('admin.invitations.index')"
            class="bg-surface-1/85 backdrop-blur-xl"
          />
          <x-ui.kpi
            label="Locked Escrow Funds"
            :value="'IDR ' . number_format($totalEscrowLocked, 0, ',', '.')"
            icon="clipboard"
            tone="indigo"
            :href="route('admin.finance.escrow')"
            class="bg-surface-1/85 backdrop-blur-xl"
          />
          <x-ui.kpi
            label="Total Settled Revenue"
            :value="'IDR ' . number_format($totalRevenueInvoiced, 0, ',', '.')"
            icon="check"
            tone="emerald"
            :href="route('admin.finance.index')"
            class="bg-surface-1/85 backdrop-blur-xl"
          />
        </div>

        <x-ui.card
          title="Live Network Cargo Operations (Cross-Border)"
          icon="route"
          padding="p-0"
          class="bg-surface-1/85 backdrop-blur-xl"
        >
          <x-slot:actions>
            <x-ui.badge tone="emerald" size="xs" dot>AUDIT COMPLIANT</x-ui.badge>
          </x-slot:actions>

          <x-ui.table dense card-mobile>
            <x-slot:head>
              <tr>
                <th>Consignment</th>
                <th>Corridor &amp; Value</th>
                <th>Status</th>
                <th class="text-right">Action</th>
              </tr>
            </x-slot:head>

            @forelse($recentBookings as $b)
              @php
                $isRunning = ! in_array($b->cargo_status, ['DELIVERED', 'CANCELLED'], true);
                $bOrigin = $b->originHub?->id ?? $b->route?->originPort?->id ?? '-';
                $bDest = $b->destinationHub?->id ?? $b->route?->destinationPort?->id ?? '-';
              @endphp
              <tr>
                <td class="min-w-0">
                  <div class="font-mono font-semibold text-cyan-glow tabular-nums">
                    {{ $b->tracking_number }}
                  </div>
                  <div class="text-xs text-ink-muted truncate max-w-[180px]">
                    {{ $b->shipper->name ?? 'Shipper' }} &bull; {{ $b->booking_type }}
                  </div>
                </td>
                <td class="min-w-0 tabular-nums">
                  <div class="font-mono text-xs font-semibold text-ink-primary">
                    {{ $bOrigin }} &rarr; {{ $bDest }}
                  </div>
                  <div class="font-mono text-xs text-ink-muted">
                    IDR {{ number_format($b->declared_goods_value, 0, ',', '.') }}
                  </div>
                </td>
                <td>
                  <x-ui.badge :status="$b->cargo_status" size="xs" dot>
                    {{ str_replace('_', ' ', $b->cargo_status) }}
                  </x-ui.badge>
                </td>
                <td class="text-right">
                  <div class="inline-flex items-center justify-end gap-1.5">
                    @if($isRunning)
                      <button
                        type="button"
                        class="min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-lg border border-border-hairline bg-surface-2/90 text-cyan-glow hover:border-border-strong hover:bg-surface-3 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
                        data-cockpit-focus-map="adminCockpitMap"
                        data-cockpit-layer="cargo"
                        data-cockpit-item-id="{{ $b->id }}"
                        title="Locate {{ $b->tracking_number }} on map"
                        aria-label="Locate {{ $b->tracking_number }} on map"
                      >
                        <x-icon name="crosshair" :size="16" />
                      </button>
                    @endif
                    <a
                      href="{{ route('tracking.public', ['trackingNumber' => $b->tracking_number], false) }}"
                      class="min-h-[44px] min-w-[44px] inline-flex items-center justify-center gap-1.5 rounded-lg border border-border-subtle bg-surface-2/90 px-3 py-2 text-xs font-semibold text-ink-primary hover:border-border-strong hover:text-cyan-glow transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
                      title="Open public tracking for {{ $b->tracking_number }}"
                      aria-label="Open tracking for {{ $b->tracking_number }}"
                    >
                      <x-icon name="route" :size="14" />
                      <span class="sr-only sm:not-sr-only">Track</span>
                    </a>
                  </div>
                </td>
              </tr>
            @empty
              <tr>
                <td colspan="4" class="py-6">
                  <x-ui.empty-state
                    icon="box"
                    title="No active bookings recorded"
                    description="Cross-border cargo shipments will appear here as shippers confirm bookings."
                  />
                </td>
              </tr>
            @endforelse
          </x-ui.table>
        </x-ui.card>
      </aside>
    </div>
  </div>
@endsection
