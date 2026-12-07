@props([
    'isCountryOperator' => true,
    'user' => null,
])

@php
  $resolvedUser = $user ?? auth('operator')->user();
  $opProfile = $resolvedUser?->operatorProfile;
  $isOnDuty = (bool) ($opProfile?->is_on_duty ?? true);
  $scopeCode = strtoupper((string) ($opProfile?->country_code ?? 'ID'));
  $homeRoute = 'operator.dashboard';
  $portalSubtitle = __('Country Ops');

  $operationalItems = [
      [
          'label' => __('nav.ops_overview'),
          'route' => 'operator.dashboard',
          'active' => ['operator.dashboard', 'operator.hub.dashboard'],
          'icon' => 'dashboard',
      ],
      [
          'label' => __('nav.paid_bookings'),
          'route' => 'operator.bookings.index',
          'active' => 'operator.bookings.*',
          'icon' => 'box',
      ],
      [
          'label' => __('nav.manifest_builder'),
          'route' => 'operator.manifests.index',
          'active' => 'operator.manifests.*',
          'icon' => 'clipboard',
      ],
      [
          'label' => __('nav.routes_cargo'),
          'route' => 'operator.maps.routes',
          'active' => 'operator.maps.routes',
          'icon' => 'route',
      ],
      [
          'label' => __('nav.country_hubs'),
          'route' => 'operator.maps.hubs',
          'active' => 'operator.maps.hubs',
          'icon' => 'globe',
      ],
      [
          'label' => __('nav.milestone_events'),
          'route' => 'operator.tracking.index',
          'active' => 'operator.tracking.*',
          'icon' => 'check',
      ],
      [
          'label' => __('nav.fleet_telemetry'),
          'route' => 'operator.fleet.index',
          'active' => 'operator.fleet.*',
          'icon' => 'radar',
      ],
      [
          'label' => __('nav.incident_logs'),
          'route' => 'operator.incidents.index',
          'active' => 'operator.incidents.*',
          'icon' => 'alert',
      ],
  ];

  $financeAccountItems = [
      [
          'label' => __('nav.earnings_payouts'),
          'route' => 'operator.earnings.index',
          'active' => 'operator.earnings.*',
          'icon' => 'file',
      ],
      [
          'label' => __('nav.country_profile'),
          'route' => 'operator.profile.show',
          'active' => 'operator.profile.*',
          'icon' => 'users',
      ],
  ];

  $menuGroups = [
      ['heading' => __('OPERATIONAL'), 'items' => $operationalItems],
      ['heading' => __('FINANCE & ACCOUNT'), 'items' => $financeAccountItems],
  ];
@endphp

<div
  id="sidebarBackdrop"
  class="hidden fixed inset-0 z-40 bg-black/75 backdrop-blur-sm lg:hidden"
  aria-hidden="true"
></div>

<aside
  id="accordionSidebar"
  aria-label="{{ __('Primary navigation') }}"
  class="group sidebar hidden [&.toggled]:flex fixed inset-y-0 left-0 z-50 w-64 bg-[#06070A] border-r border-white/[0.06] lg:flex lg:w-[240px] lg:h-dvh lg:sticky lg:top-0 lg:z-20 shrink-0 flex-col overflow-hidden transition-[width] duration-200 [&.toggled]:lg:w-[72px]"
>
  <div class="flex shrink-0 items-center justify-between gap-2 px-4 py-4 border-b border-white/[0.06]">
    <a
      href="{{ route($homeRoute) }}"
      class="flex items-center gap-3 min-w-0 min-h-[44px] rounded-xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
    >
      <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#1461DB] text-white shadow-[0_6px_18px_-6px_rgba(26,115,255,0.6)]">
        <x-icon name="globe" :size="20" />
      </span>
      <span class="min-w-0 group-[.toggled]:lg:hidden">
        <span class="block font-display text-base font-bold tracking-tight text-[#F3F4F6] truncate">FastCargo</span>
        <span class="block text-[11px] font-medium text-[#A1A7B3] truncate">{{ $portalSubtitle }}</span>
      </span>
    </a>

    <button
      id="sidebarToggle"
      type="button"
      aria-label="{{ __('Toggle sidebar') }}"
      class="min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-xl border border-white/[0.08] bg-[#13161B] text-[#A1A7B3] hover:text-[#F3F4F6] hover:border-white/[0.18] transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
    >
      <x-icon name="close" :size="18" class="lg:hidden" />
      <x-icon name="chevron-down" :size="16" class="hidden lg:block rotate-90 group-[.toggled]:-rotate-90 transition-transform" />
    </button>
  </div>

  <div class="px-4 py-3.5 border-b border-white/[0.06] group-[.toggled]:lg:hidden">
    <p class="text-xs text-[#A1A7B3]">{{ __('Welcome,') }}</p>
    <p class="mt-0.5 text-base font-bold tracking-tight text-[#F3F4F6] truncate">
      {{ $resolvedUser?->name ?? __('Operator') }}
    </p>
    <div class="mt-1.5 flex items-center gap-2 text-xs text-[#A1A7B3]">
      <span
        class="h-2 w-2 rounded-full shrink-0 {{ $isOnDuty ? 'bg-[#22C55E]' : 'bg-[#7C8494]' }}"
        aria-hidden="true"
      ></span>
      <span class="truncate font-medium">
        {{ $isOnDuty ? __('On Duty') : __('Off Duty') }} &middot; <span class="font-mono text-[#F3F4F6]">{{ $scopeCode }}</span>
      </span>
    </div>
  </div>

  <nav class="flex-1 min-h-0 overflow-y-auto px-3 py-4 space-y-5" aria-label="{{ __('Portal sections') }}">
    @foreach ($menuGroups as $group)
      <div class="space-y-1.5">
        <p class="px-3 text-[10px] font-semibold uppercase tracking-[0.14em] text-[#7C8494] group-[.toggled]:lg:hidden">
          {{ $group['heading'] }}
        </p>
        <ul class="space-y-1" role="list">
          @foreach ($group['items'] as $item)
            @php
              $isActive = request()->routeIs($item['active']);
            @endphp
            <li>
              <a
                href="{{ route($item['route']) }}"
                title="{{ $item['label'] }}"
                @if ($isActive) aria-current="page" @endif
                class="min-h-[44px] flex items-center gap-3 px-3 rounded-xl text-sm transition group-[.toggled]:lg:justify-center group-[.toggled]:lg:px-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF] {{ $isActive ? 'bg-[#1461DB] text-white shadow-[0_6px_18px_-6px_rgba(26,115,255,0.6)] font-semibold' : 'text-[#A1A7B3] hover:bg-white/[0.06] hover:text-[#F3F4F6] font-medium' }}"
              >
                <x-icon :name="$item['icon']" :size="18" class="shrink-0" />
                <span class="truncate group-[.toggled]:lg:hidden">{{ $item['label'] }}</span>
              </a>
            </li>
          @endforeach
        </ul>
      </div>
    @endforeach
  </nav>
</aside>
