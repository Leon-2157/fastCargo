@props([
    'role' => 'customer',
    'isCountryOperator' => false,
])

@php
  $portalLabel = match ($role) {
      'admin' => 'ADMIN PORTAL',
      'operator' => $isCountryOperator ? 'COUNTRY OPS' : 'HUB TERMINAL',
      default => 'CUSTOMER PORTAL',
  };

  $homeRoute = match ($role) {
      'admin' => 'admin.dashboard',
      'operator' => $isCountryOperator ? 'operator.country.dashboard' : 'operator.dashboard',
      default => 'customer.dashboard',
  };

  $navItems = match (true) {
      $role === 'customer' => [
          ['label' => __('nav.overview'), 'route' => 'customer.dashboard', 'active' => 'customer.dashboard', 'icon' => 'dashboard'],
          ['label' => __('nav.my_bookings'), 'route' => 'customer.bookings.index', 'active' => 'customer.bookings.*', 'icon' => 'box'],
          ['label' => __('nav.live_tracking'), 'route' => 'customer.tracking.index', 'active' => 'customer.tracking.*', 'icon' => 'map'],
          ['label' => __('nav.invoices_pay'), 'route' => 'customer.invoices.index', 'active' => 'customer.invoices.*', 'icon' => 'file'],
          ['label' => __('nav.account_profile'), 'route' => 'customer.profile.show', 'active' => 'customer.profile.*', 'icon' => 'users'],
      ],
      $role === 'operator' && $isCountryOperator => [
          ['label' => __('nav.country_overview'), 'route' => 'operator.country.dashboard', 'active' => 'operator.country.dashboard', 'icon' => 'dashboard'],
          ['label' => __('nav.paid_bookings'), 'route' => 'operator.country.bookings.index', 'active' => 'operator.country.bookings.*', 'icon' => 'box'],
          [
              'label' => __('nav.maps'),
              'id' => 'operatorCountryMapsSubmenu',
              'active' => 'operator.country.maps.*',
              'icon' => 'map',
              'children' => [
                  ['label' => __('nav.routes_cargo'), 'route' => 'operator.country.maps.routes', 'active' => 'operator.country.maps.routes', 'icon' => 'route'],
                  ['label' => __('nav.hubs_pjh'), 'route' => 'operator.country.maps.hubs', 'active' => 'operator.country.maps.hubs', 'icon' => 'globe'],
              ],
          ],
          ['label' => __('nav.fallback_queue'), 'route' => 'operator.country.fallback.index', 'active' => 'operator.country.fallback.*', 'icon' => 'clipboard'],
          ['label' => 'Earnings & Payouts', 'route' => 'operator.earnings.index', 'active' => 'operator.earnings.*', 'icon' => 'file'],
          ['label' => __('nav.country_profile'), 'route' => 'operator.country.profile.show', 'active' => 'operator.country.profile.*', 'icon' => 'users'],
      ],
      $role === 'operator' => [
          ['label' => __('nav.ops_overview'), 'route' => 'operator.dashboard', 'active' => 'operator.dashboard', 'icon' => 'dashboard'],
          ['label' => __('nav.manifest_builder'), 'route' => 'operator.manifests.index', 'active' => 'operator.manifests.*', 'icon' => 'clipboard'],
          ['label' => __('nav.booking_approvals'), 'route' => 'operator.bookings.index', 'active' => 'operator.bookings.*', 'icon' => 'check'],
          ['label' => __('nav.milestone_events'), 'route' => 'operator.tracking.index', 'active' => 'operator.tracking.*', 'icon' => 'route'],
          ['label' => __('nav.fleet_telemetry'), 'route' => 'operator.fleet.index', 'active' => 'operator.fleet.*', 'icon' => 'radar'],
          ['label' => __('nav.incident_logs'), 'route' => 'operator.incidents.index', 'active' => 'operator.incidents.*', 'icon' => 'alert'],
          ['label' => 'Earnings & Payouts', 'route' => 'operator.earnings.index', 'active' => 'operator.earnings.*', 'icon' => 'file'],
          ['label' => __('nav.hub_duty_profile'), 'route' => 'operator.profile.show', 'active' => 'operator.profile.*', 'icon' => 'users'],
      ],
      $role === 'admin' => [
          ['label' => __('nav.governance_cockpit'), 'route' => 'admin.dashboard', 'active' => 'admin.dashboard', 'icon' => 'dashboard'],
          [
              'label' => __('nav.maps'),
              'id' => 'adminMapsSubmenu',
              'active' => 'admin.maps.*',
              'icon' => 'map',
              'children' => [
                  ['label' => __('nav.routes_cargo'), 'route' => 'admin.maps.routes', 'active' => 'admin.maps.routes', 'icon' => 'route'],
                  ['label' => __('nav.network_hubs'), 'route' => 'admin.maps.network', 'active' => 'admin.maps.network', 'icon' => 'globe'],
              ],
          ],
          ['label' => 'Customer Governance', 'route' => 'admin.governance.index', 'params' => ['catalog' => 'promos'], 'active' => 'admin.governance.*', 'icon' => 'clipboard'],
          ['label' => 'Customs Governance', 'route' => 'admin.customs.index', 'active' => 'admin.customs.*', 'icon' => 'shield'],
          ['label' => 'Corridors & Tariffs', 'route' => 'admin.corridors.index', 'active' => 'admin.corridors.*', 'icon' => 'route'],
          ['label' => __('nav.user_directory'), 'route' => 'admin.users.index', 'active' => 'admin.users.*', 'icon' => 'users'],
          ['label' => __('nav.operator_applications'), 'route' => 'admin.invitations.index', 'active' => 'admin.invitations.*', 'icon' => 'file'],
          ['label' => __('nav.escrow_revenue'), 'route' => 'admin.finance.index', 'active' => 'admin.finance.*', 'icon' => 'box'],
          ['label' => __('nav.all_invoices'), 'route' => 'admin.invoices.index', 'active' => 'admin.invoices.*', 'icon' => 'clipboard'],
          ['label' => __('nav.escalation_review'), 'route' => 'admin.incidents.index', 'active' => 'admin.incidents.*', 'icon' => 'alert'],
          ['label' => __('nav.reports_export'), 'route' => 'admin.reports.index', 'active' => 'admin.reports.*', 'icon' => 'file'],
          ['label' => __('nav.audit_trail'), 'route' => 'admin.audit.index', 'active' => 'admin.audit.*', 'icon' => 'shield'],
          ['label' => 'System Health', 'route' => 'admin.health.index', 'active' => 'admin.health.*', 'icon' => 'radar'],
          ['label' => 'Account Security', 'route' => 'admin.profile.show', 'active' => 'admin.profile.*', 'icon' => 'users'],
          ['label' => __('nav.system_settings'), 'route' => 'admin.settings.index', 'active' => 'admin.settings.*', 'icon' => 'settings'],
      ],
      default => [],
  };
@endphp

<div
  id="sidebarBackdrop"
  class="hidden fixed inset-0 z-40 bg-canvas/70 backdrop-blur-sm lg:hidden"
  aria-hidden="true"
></div>

<aside
  id="accordionSidebar"
  aria-label="Primary navigation"
  class="group sidebar fc-sidebar-dock fc-spacex-frame hidden [&.toggled]:flex fixed inset-y-3 left-3 z-50 w-72 max-w-[calc(100vw-1.5rem)] rounded-2xl lg:flex lg:m-3 lg:mr-0 lg:w-64 lg:rounded-2xl lg:h-[calc(100dvh-1.5rem)] lg:sticky lg:top-3 lg:z-20 shrink-0 flex-col overflow-hidden transition-[width] duration-200 [&.toggled]:lg:w-20"
>
  <span class="fc-corner-tl" aria-hidden="true"></span>
  <span class="fc-corner-tr" aria-hidden="true"></span>
  <span class="fc-corner-bl" aria-hidden="true"></span>
  <span class="fc-corner-br" aria-hidden="true"></span>

  <div class="flex shrink-0 items-center justify-between gap-2 px-4 py-4 border-b border-border-hairline">
    <a
      href="{{ route($homeRoute) }}"
      class="flex items-center gap-3 min-w-0 min-h-[44px] rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
    >
      <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border-strong bg-cyan-glow/10 text-cyan-glow shadow-glow-cyan">
        <x-icon name="globe" :size="20" />
      </span>
      <span class="min-w-0 group-[.toggled]:lg:hidden">
        <span class="block font-display text-base font-bold tracking-tight text-ink-primary truncate">FastCargo</span>
        <span class="block fc-micro-label text-cyan-glow truncate">{{ $portalLabel }}</span>
      </span>
    </a>

    <button
      id="sidebarToggle"
      type="button"
      aria-label="Toggle sidebar"
      class="min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-lg border border-border-subtle bg-surface-2/60 text-ink-secondary hover:text-ink-primary hover:border-border-strong transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
    >
      <x-icon name="close" :size="18" class="lg:hidden" />
      <x-icon name="chevron-down" :size="16" class="hidden lg:block rotate-90 group-[.toggled]:-rotate-90 transition-transform" />
    </button>
  </div>

  <nav class="flex-1 min-h-0 overflow-y-auto px-3 py-4" aria-label="Portal sections">
    <ul class="space-y-1.5" role="list">
      @foreach ($navItems as $item)
        @if (!empty($item['children']))
          @php $submenuActive = request()->routeIs($item['active']); @endphp
          <li class="space-y-1">
            <a
              href="#{{ $item['id'] }}"
              data-bs-toggle="collapse"
              data-fc-toggle="collapse"
              data-bs-target="#{{ $item['id'] }}"
              data-fc-target="#{{ $item['id'] }}"
              role="button"
              aria-expanded="{{ $submenuActive ? 'true' : 'false' }}"
              aria-controls="{{ $item['id'] }}"
              class="fc-nav-item min-h-[44px] w-full justify-between text-sm font-medium focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $submenuActive ? 'is-active' : 'collapsed' }}"
            >
              <span class="flex items-center gap-2.5 min-w-0">
                <x-icon :name="$item['icon']" :size="18" class="shrink-0" />
                <span class="truncate group-[.toggled]:lg:hidden">{{ $item['label'] }}</span>
              </span>
              <x-icon name="chevron-down" :size="15" class="shrink-0 opacity-75 group-[.toggled]:lg:hidden" />
            </a>

            <div
              id="{{ $item['id'] }}"
              class="collapse {{ $submenuActive ? 'show' : '' }} pl-3 group-[.toggled]:lg:hidden"
              data-bs-parent="#accordionSidebar"
              data-fc-parent="#accordionSidebar"
            >
              <ul class="space-y-1 border-l border-border-hairline pl-2.5 py-1" role="list">
                @foreach ($item['children'] as $child)
                  @php $childActive = request()->routeIs($child['active']); @endphp
                  <li>
                    <a
                      href="{{ route($child['route']) }}"
                      class="fc-nav-item min-h-[44px] text-xs font-medium focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $childActive ? 'is-active font-semibold' : '' }}"
                      @if($childActive) aria-current="page" @endif
                    >
                      <x-icon :name="$child['icon']" :size="16" class="shrink-0" />
                      <span class="truncate">{{ $child['label'] }}</span>
                    </a>
                  </li>
                @endforeach
              </ul>
            </div>
          </li>
        @else
          @php $isActive = request()->routeIs($item['active']); @endphp
          <li>
            <a
              href="{{ route($item['route'], $item['params'] ?? []) }}"
              class="fc-nav-item min-h-[44px] text-sm font-medium group-[.toggled]:lg:justify-center focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $isActive ? 'is-active' : '' }}"
              @if($isActive) aria-current="page" @endif
              @if($item['route'] === 'customer.bookings.index') data-tour-bookings @endif
              @if($item['route'] === 'customer.profile.show') data-tour-profile @endif
            >
              <x-icon :name="$item['icon']" :size="18" class="shrink-0" />
              <span class="truncate group-[.toggled]:lg:hidden">{{ $item['label'] }}</span>
            </a>
          </li>
        @endif
      @endforeach
    </ul>
  </nav>
</aside>
