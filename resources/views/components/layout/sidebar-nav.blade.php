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
          ['label' => 'Overview', 'route' => 'customer.dashboard', 'active' => 'customer.dashboard', 'icon' => 'dashboard'],
          ['label' => 'My Bookings', 'route' => 'customer.bookings.index', 'active' => 'customer.bookings.*', 'icon' => 'box'],
          ['label' => 'Live Tracking', 'route' => 'customer.tracking.index', 'active' => 'customer.tracking.*', 'icon' => 'map'],
          ['label' => 'Invoices & Pay', 'route' => 'customer.invoices.index', 'active' => 'customer.invoices.*', 'icon' => 'file'],
          ['label' => 'Account Profile', 'route' => 'customer.profile.show', 'active' => 'customer.profile.*', 'icon' => 'users'],
      ],
      $role === 'operator' && $isCountryOperator => [
          ['label' => 'Country Overview', 'route' => 'operator.country.dashboard', 'active' => 'operator.country.dashboard', 'icon' => 'dashboard'],
          ['label' => 'Paid Bookings', 'route' => 'operator.country.bookings.index', 'active' => 'operator.country.bookings.*', 'icon' => 'box'],
          [
              'label' => 'Maps',
              'id' => 'operatorCountryMapsSubmenu',
              'active' => 'operator.country.maps.*',
              'icon' => 'map',
              'children' => [
                  ['label' => 'Routes & Cargo', 'route' => 'operator.country.maps.routes', 'active' => 'operator.country.maps.routes', 'icon' => 'route'],
                  ['label' => 'Hubs & PJH', 'route' => 'operator.country.maps.hubs', 'active' => 'operator.country.maps.hubs', 'icon' => 'globe'],
              ],
          ],
          ['label' => 'Fallback Queue', 'route' => 'operator.country.fallback.index', 'active' => 'operator.country.fallback.*', 'icon' => 'clipboard'],
          ['label' => 'Country Profile', 'route' => 'operator.country.profile.show', 'active' => 'operator.country.profile.*', 'icon' => 'users'],
      ],
      $role === 'operator' => [
          ['label' => 'Ops Overview', 'route' => 'operator.dashboard', 'active' => 'operator.dashboard', 'icon' => 'dashboard'],
          ['label' => 'Manifest Builder', 'route' => 'operator.manifests.index', 'active' => 'operator.manifests.*', 'icon' => 'clipboard'],
          ['label' => 'Booking Approvals', 'route' => 'operator.bookings.index', 'active' => 'operator.bookings.*', 'icon' => 'check'],
          ['label' => 'Milestone Events', 'route' => 'operator.tracking.index', 'active' => 'operator.tracking.*', 'icon' => 'route'],
          ['label' => 'Fleet Telemetry', 'route' => 'operator.fleet.index', 'active' => 'operator.fleet.*', 'icon' => 'radar'],
          ['label' => 'Incident Logs', 'route' => 'operator.incidents.index', 'active' => 'operator.incidents.*', 'icon' => 'alert'],
          ['label' => 'Hub Duty Profile', 'route' => 'operator.profile.show', 'active' => 'operator.profile.*', 'icon' => 'users'],
      ],
      $role === 'admin' => [
          ['label' => 'Governance Cockpit', 'route' => 'admin.dashboard', 'active' => 'admin.dashboard', 'icon' => 'dashboard'],
          [
              'label' => 'Maps',
              'id' => 'adminMapsSubmenu',
              'active' => 'admin.maps.*',
              'icon' => 'map',
              'children' => [
                  ['label' => 'Routes & Cargo', 'route' => 'admin.maps.routes', 'active' => 'admin.maps.routes', 'icon' => 'route'],
                  ['label' => 'Network & Hubs', 'route' => 'admin.maps.network', 'active' => 'admin.maps.network', 'icon' => 'globe'],
              ],
          ],
          ['label' => 'User Directory', 'route' => 'admin.users.index', 'active' => 'admin.users.*', 'icon' => 'users'],
          ['label' => 'Operator Applications', 'route' => 'admin.invitations.index', 'active' => 'admin.invitations.*', 'icon' => 'file'],
          ['label' => 'Escrow & Revenue', 'route' => 'admin.finance.index', 'active' => 'admin.finance.*', 'icon' => 'box'],
          ['label' => 'All Invoices', 'route' => 'admin.invoices.index', 'active' => 'admin.invoices.*', 'icon' => 'clipboard'],
          ['label' => 'Escalation Review', 'route' => 'admin.incidents.index', 'active' => 'admin.incidents.*', 'icon' => 'alert'],
          ['label' => 'Reports & Data Export', 'route' => 'admin.reports.index', 'active' => 'admin.reports.*', 'icon' => 'file'],
          ['label' => 'Immutable Audit Trail', 'route' => 'admin.audit.index', 'active' => 'admin.audit.*', 'icon' => 'shield'],
          ['label' => 'System & AI Settings', 'route' => 'admin.settings.index', 'active' => 'admin.settings.*', 'icon' => 'settings'],
      ],
      default => [],
  };
@endphp

<aside
  id="accordionSidebar"
  aria-label="Primary navigation"
  class="group sidebar fc-sidebar-dock hidden [&.toggled]:flex fixed md:sticky md:top-0 inset-y-0 left-0 z-40 md:z-20 w-64 md:flex md:w-64 md:h-dvh shrink-0 flex-col overflow-y-auto transition-[width] duration-200 [&.toggled]:md:w-20"
>
  <div class="flex items-center justify-between gap-2 px-4 py-4 border-b border-border-hairline">
    <a
      href="{{ route($homeRoute) }}"
      class="flex items-center gap-3 min-w-0 min-h-[44px] rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
    >
      <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border-strong bg-cyan-glow/10 text-cyan-glow shadow-glow-cyan">
        <x-icon name="globe" :size="20" />
      </span>
      <span class="min-w-0 group-[.toggled]:md:hidden">
        <span class="block font-display text-base font-bold tracking-tight text-ink-primary truncate">FastCargo</span>
        <span class="block font-mono text-[10px] tracking-widest text-cyan-glow uppercase truncate">{{ $portalLabel }}</span>
      </span>
    </a>

    <button
      id="sidebarToggle"
      type="button"
      aria-label="Toggle sidebar"
      class="min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-lg border border-border-subtle bg-surface-2/60 text-ink-secondary hover:text-ink-primary hover:border-border-strong transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
    >
      <x-icon name="menu" :size="18" class="md:hidden" />
      <x-icon name="chevron-down" :size="16" class="hidden md:block rotate-90 group-[.toggled]:-rotate-90 transition-transform" />
    </button>
  </div>

  <nav class="flex-1 px-3 py-4" aria-label="Portal sections">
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
                <span class="truncate group-[.toggled]:md:hidden">{{ $item['label'] }}</span>
              </span>
              <x-icon name="chevron-down" :size="15" class="shrink-0 opacity-75 group-[.toggled]:md:hidden" />
            </a>

            <div
              id="{{ $item['id'] }}"
              class="collapse {{ $submenuActive ? 'show' : '' }} pl-3 group-[.toggled]:md:hidden"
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
              href="{{ route($item['route']) }}"
              class="fc-nav-item min-h-[44px] text-sm font-medium group-[.toggled]:md:justify-center focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $isActive ? 'is-active' : '' }}"
              @if($isActive) aria-current="page" @endif
            >
              <x-icon :name="$item['icon']" :size="18" class="shrink-0" />
              <span class="truncate group-[.toggled]:md:hidden">{{ $item['label'] }}</span>
            </a>
          </li>
        @endif
      @endforeach
    </ul>
  </nav>
</aside>
