@props([
    'user' => null,
])

@php
  $resolvedUser = $user ?? auth('admin')->user();
  $homeRoute = 'admin.dashboard';

  $menuGroups = [
      [
          'heading' => __('OPERATIONAL'),
          'items' => [
              [
                  'label' => __('nav.governance_cockpit'),
                  'route' => 'admin.dashboard',
                  'active' => 'admin.dashboard',
                  'icon' => 'dashboard',
              ],
              [
                  'label' => __('nav.maps'),
                  'id' => 'adminMapsSubmenu',
                  'active' => ['admin.maps.*', 'admin.shipments.*'],
                  'icon' => 'map',
                  'children' => [
                      [
                          'label' => __('nav.routes_cargo'),
                          'route' => 'admin.maps.routes',
                          'active' => ['admin.maps.routes', 'admin.shipments.*'],
                          'icon' => 'route',
                      ],
                      [
                          'label' => __('nav.network_hubs'),
                          'route' => 'admin.maps.network',
                          'active' => 'admin.maps.network',
                          'icon' => 'globe',
                      ],
                  ],
              ],
              [
                  'label' => __('nav.operator_applications'),
                  'route' => 'admin.invitations.index',
                  'active' => 'admin.invitations.*',
                  'icon' => 'file',
              ],
              [
                  'label' => __('nav.escalation_review'),
                  'route' => 'admin.incidents.index',
                  'active' => 'admin.incidents.*',
                  'icon' => 'alert',
              ],
          ],
      ],
      [
          'heading' => __('GOVERNANCE'),
          'items' => [
              [
                  'label' => __('nav.user_directory'),
                  'route' => 'admin.users.index',
                  'active' => 'admin.users.*',
                  'icon' => 'users',
              ],
              [
                  'label' => __('Corridors & Tariffs'),
                  'route' => 'admin.corridors.index',
                  'active' => 'admin.corridors.*',
                  'icon' => 'route',
              ],
              [
                  'label' => __('Customs & Compliance'),
                  'route' => 'admin.customs.index',
                  'active' => 'admin.customs.*',
                  'icon' => 'shield',
              ],
              [
                  'label' => __('Promo & Content'),
                  'route' => 'admin.governance.index',
                  'params' => ['catalog' => 'promos'],
                  'active' => 'admin.governance.*',
                  'icon' => 'clipboard',
              ],
          ],
      ],
      [
          'heading' => __('FINANCE & AUDIT'),
          'items' => [
              [
                  'label' => __('nav.escrow_revenue'),
                  'route' => 'admin.finance.index',
                  'active' => 'admin.finance.*',
                  'icon' => 'box',
              ],
              [
                  'label' => __('nav.all_invoices'),
                  'route' => 'admin.invoices.index',
                  'active' => 'admin.invoices.*',
                  'icon' => 'clipboard',
              ],
              [
                  'label' => __('nav.reports_export'),
                  'route' => 'admin.reports.index',
                  'active' => 'admin.reports.*',
                  'icon' => 'file',
              ],
              [
                  'label' => __('nav.audit_trail'),
                  'route' => 'admin.audit.index',
                  'active' => 'admin.audit.*',
                  'icon' => 'shield',
              ],
          ],
      ],
      [
          'heading' => __('SYSTEM'),
          'items' => [
              [
                  'label' => __('nav.system_settings'),
                  'route' => 'admin.settings.index',
                  'active' => ['admin.settings.*', 'admin.health.*'],
                  'icon' => 'settings',
              ],
          ],
      ],
  ];
@endphp

<div
  id="sidebarBackdrop"
  class="hidden fixed inset-0 z-40 bg-[#02040A]/75 backdrop-blur-sm lg:hidden"
  aria-hidden="true"
></div>

<aside
  id="accordionSidebar"
  aria-label="{{ __('Primary navigation') }}"
  class="group sidebar hidden [&.toggled]:flex fixed inset-y-0 left-0 z-50 w-72 max-w-[calc(100vw-1.5rem)] bg-[#02040A] border-r border-slate-400/15 lg:flex lg:w-[244px] lg:h-dvh lg:sticky lg:top-0 lg:z-20 shrink-0 flex-col overflow-hidden transition-[width] duration-200 [&.toggled]:lg:w-[72px]"
>
  <div class="flex shrink-0 items-center justify-between gap-2 px-4 py-3.5 border-b border-slate-400/15">
    <a
      href="{{ route($homeRoute) }}"
      class="flex items-center gap-3 min-w-0 min-h-[44px] rounded-xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
    >
      <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-sky-400/35 bg-sky-400/10 text-sky-400">
        <x-icon name="globe" :size="20" />
      </span>
      <span class="min-w-0 group-[.toggled]:lg:hidden">
        <span class="block font-display text-base font-bold tracking-tight text-slate-50 truncate">FastCargo</span>
        <span class="block text-[10px] font-mono font-semibold uppercase tracking-[0.12em] text-sky-400 truncate">{{ __('ADMIN PORTAL') }}</span>
      </span>
    </a>

    <button
      id="sidebarToggle"
      type="button"
      aria-label="{{ __('Toggle sidebar') }}"
      class="min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-xl border border-slate-400/15 bg-[#0B1222] text-slate-300 hover:text-slate-50 hover:border-sky-400/40 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
    >
      <x-icon name="close" :size="18" class="lg:hidden" />
      <x-icon name="chevron-down" :size="16" class="hidden lg:block rotate-90 group-[.toggled]:-rotate-90 transition-transform" />
    </button>
  </div>

  <nav class="flex-1 min-h-0 overflow-y-auto adm-thin-scroll px-3 py-4 space-y-5" aria-label="{{ __('Portal sections') }}">
    @foreach ($menuGroups as $group)
      <div class="space-y-1.5">
        <p class="px-3 text-[10px] font-semibold uppercase tracking-[0.14em] text-slate-400 group-[.toggled]:lg:hidden">
          {{ $group['heading'] }}
        </p>
        <ul class="space-y-1" role="list">
          @foreach ($group['items'] as $item)
            @if (! empty($item['children']))
              @php $submenuActive = request()->routeIs($item['active']); @endphp
              <li class="space-y-1">
                <a
                  href="#{{ $item['id'] }}"
                  data-bs-toggle="collapse"
                  data-fc-toggle="collapse"
                  data-bs-target="#{{ $item['id'] }}"
                  data-fc-target="#{{ $item['id'] }}"
                  data-adm-flyout-trigger="{{ $item['id'] }}Flyout"
                  data-adm-flyout-default-href="{{ route($item['children'][0]['route']) }}"
                  role="button"
                  aria-expanded="{{ $submenuActive ? 'true' : 'false' }}"
                  aria-controls="{{ $item['id'] }}"
                  title="{{ $item['label'] }}"
                  class="min-h-[44px] w-full flex items-center justify-between gap-2 px-3 rounded-xl text-sm transition group-[.toggled]:lg:justify-center group-[.toggled]:lg:px-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 {{ $submenuActive ? 'bg-sky-400/15 border border-sky-400/40 text-sky-300 font-semibold shadow-[inset_2px_0_0_#38BDF8]' : 'collapsed border border-transparent text-slate-300 hover:bg-[#0B1222] hover:text-slate-50 font-medium' }}"
                >
                  <span class="flex items-center gap-2.5 min-w-0">
                    <x-icon :name="$item['icon']" :size="18" class="shrink-0 {{ $submenuActive ? 'text-sky-400' : 'text-slate-400' }}" />
                    <span class="truncate group-[.toggled]:lg:hidden">{{ $item['label'] }}</span>
                  </span>
                  <x-icon name="chevron-down" :size="15" class="shrink-0 opacity-75 transition-transform duration-150 group-[.toggled]:lg:hidden" />
                </a>

                <div
                  id="{{ $item['id'] }}"
                  class="collapse {{ $submenuActive ? 'show' : '' }} pl-3 group-[.toggled]:lg:hidden"
                  data-bs-parent="#accordionSidebar"
                  data-fc-parent="#accordionSidebar"
                >
                  <ul class="space-y-1 border-l border-slate-400/15 pl-2.5 py-1" role="list">
                    @foreach ($item['children'] as $child)
                      @php $childActive = request()->routeIs($child['active']); @endphp
                      <li>
                        <a
                          href="{{ route($child['route']) }}"
                          title="{{ $child['label'] }}"
                          @if ($childActive) aria-current="page" @endif
                          class="min-h-[44px] flex items-center gap-2.5 px-3 rounded-xl text-xs transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 {{ $childActive ? 'bg-sky-400/15 border border-sky-400/40 text-sky-300 font-semibold shadow-[inset_2px_0_0_#38BDF8]' : 'border border-transparent text-slate-300 hover:bg-[#0B1222] hover:text-slate-50 font-medium' }}"
                        >
                          <x-icon :name="$child['icon']" :size="16" class="shrink-0 {{ $childActive ? 'text-sky-400' : 'text-slate-400' }}" />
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
                  title="{{ $item['label'] }}"
                  @if ($isActive) aria-current="page" @endif
                  class="min-h-[44px] flex items-center gap-2.5 px-3 rounded-xl text-sm transition group-[.toggled]:lg:justify-center group-[.toggled]:lg:px-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 {{ $isActive ? 'bg-sky-400/15 border border-sky-400/40 text-sky-300 font-semibold shadow-[inset_2px_0_0_#38BDF8]' : 'border border-transparent text-slate-300 hover:bg-[#0B1222] hover:text-slate-50 font-medium' }}"
                >
                  <x-icon :name="$item['icon']" :size="18" class="shrink-0 {{ $isActive ? 'text-sky-400' : 'text-slate-400' }}" />
                  <span class="truncate group-[.toggled]:lg:hidden">{{ $item['label'] }}</span>
                </a>
              </li>
            @endif
          @endforeach
        </ul>
      </div>
    @endforeach
  </nav>
</aside>

@foreach ($menuGroups as $group)
  @foreach ($group['items'] as $item)
    @if (! empty($item['children']))
      <div
        id="{{ $item['id'] }}Flyout"
        data-adm-flyout
        role="region"
        aria-label="{{ $item['label'] }}"
        class="hidden fixed z-[60] w-56 rounded-2xl border border-sky-400/30 bg-[#0B1222] p-2 shadow-2xl"
      >
        <p class="px-3 py-1.5 text-[10px] font-semibold uppercase tracking-[0.14em] text-slate-400 border-b border-slate-400/15 mb-1">
          {{ $item['label'] }}
        </p>
        <ul class="space-y-1" role="list">
          @foreach ($item['children'] as $child)
            @php $childActive = request()->routeIs($child['active']); @endphp
            <li>
              <a
                href="{{ route($child['route']) }}"
                @if ($childActive) aria-current="page" @endif
                class="min-h-[44px] flex items-center gap-2.5 px-3 rounded-xl text-xs transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 {{ $childActive ? 'bg-sky-400/15 border border-sky-400/40 text-sky-300 font-semibold shadow-[inset_2px_0_0_#38BDF8]' : 'border border-transparent text-slate-200 hover:bg-[#111B33] hover:text-white font-medium' }}"
              >
                <x-icon :name="$child['icon']" :size="16" class="shrink-0 {{ $childActive ? 'text-sky-400' : 'text-slate-400' }}" />
                <span class="truncate">{{ $child['label'] }}</span>
              </a>
            </li>
          @endforeach
        </ul>
      </div>
    @endif
  @endforeach
@endforeach

<script>
  (() => {
    const sidebar = document.getElementById('accordionSidebar');
    if (!sidebar || sidebar.dataset.admFlyoutBound === '1') return;
    sidebar.dataset.admFlyoutBound = '1';

    const triggers = Array.from(sidebar.querySelectorAll('[data-adm-flyout-trigger]'));
    const flyouts = Array.from(document.querySelectorAll('[data-adm-flyout]'));
    if (!triggers.length || !flyouts.length) return;

    const isCollapsedDesktop = () => window.innerWidth >= 1024 && sidebar.classList.contains('toggled');

    const closeAllFlyouts = () => {
      flyouts.forEach((panel) => panel.classList.add('hidden'));
      triggers.forEach((btn) => {
        const collapseEl = document.getElementById(btn.getAttribute('aria-controls') || '');
        if (isCollapsedDesktop() || !collapseEl?.classList.contains('show')) {
          btn.setAttribute('aria-expanded', 'false');
        }
      });
    };

    const positionFlyout = (trigger, panel) => {
      const rect = trigger.getBoundingClientRect();
      panel.style.left = `${Math.round(rect.right + 10)}px`;
      panel.classList.remove('hidden');
      const panelHeight = panel.offsetHeight || 132;
      const clampedTop = Math.max(12, Math.min(rect.top, window.innerHeight - panelHeight - 12));
      panel.style.top = `${Math.round(clampedTop)}px`;
    };

    triggers.forEach((trigger) => {
      trigger.addEventListener('keydown', (event) => {
        if (event.key === ' ' && isCollapsedDesktop()) {
          event.preventDefault();
          trigger.click();
        }
      });

      trigger.addEventListener('click', (event) => {
        if (!isCollapsedDesktop()) return;

        event.preventDefault();
        event.stopPropagation();

        const targetId = trigger.getAttribute('data-adm-flyout-trigger');
        const panel = targetId ? document.getElementById(targetId) : null;
        if (!panel) {
          const fallbackHref = trigger.getAttribute('data-adm-flyout-default-href');
          if (fallbackHref) window.location.assign(fallbackHref);
          return;
        }

        const wasOpen = !panel.classList.contains('hidden');
        closeAllFlyouts();
        if (!wasOpen) {
          positionFlyout(trigger, panel);
          trigger.setAttribute('aria-expanded', 'true');
          if (event.detail === 0) {
            panel.querySelector('a')?.focus();
          }
        }
      });
    });

    document.addEventListener('click', (event) => {
      if (event.target.closest('[data-adm-flyout]') || event.target.closest('[data-adm-flyout-trigger]')) {
        return;
      }
      closeAllFlyouts();
    });

    document.addEventListener('keydown', (event) => {
      if (event.key !== 'Escape') return;
      const openFlyout = flyouts.find((panel) => !panel.classList.contains('hidden'));
      if (!openFlyout) return;
      const trigger = triggers.find((btn) => btn.getAttribute('data-adm-flyout-trigger') === openFlyout.id);
      closeAllFlyouts();
      trigger?.focus();
    });

    document.getElementById('sidebarToggle')?.addEventListener('click', () => {
      closeAllFlyouts();
    });
    window.addEventListener('resize', closeAllFlyouts);
  })();
</script>
