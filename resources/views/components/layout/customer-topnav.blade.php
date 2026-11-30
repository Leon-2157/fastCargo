@props([
    'user' => null,
    'pageTitle' => null,
    'asHeading' => true,
])

@php
  $resolvedUser = $user ?? auth('customer')->user();
  $displayName = $resolvedUser?->name ?? __('Customer');
  $displayEmail = $resolvedUser?->email ?? '';
  $nameParts = preg_split('/\s+/', trim($displayName)) ?: [];
  $firstInitial = mb_substr($nameParts[0] ?? 'F', 0, 1);
  $secondInitial = isset($nameParts[1])
      ? mb_substr($nameParts[1], 0, 1)
      : (mb_strlen($nameParts[0] ?? '') > 1 ? mb_substr($nameParts[0], 1, 1) : 'C');
  $initials = strtoupper($firstInitial . $secondInitial);

  $navItems = [
      [
          'label' => __('nav.overview'),
          'route' => 'customer.dashboard',
          'active' => 'customer.dashboard',
          'icon' => 'dashboard',
          'tour' => null,
      ],
      [
          'label' => __('nav.my_bookings'),
          'route' => 'customer.bookings.index',
          'active' => ['customer.bookings.*', 'customer.tracking.*'],
          'icon' => 'box',
          'tour' => 'data-tour-bookings',
      ],
      [
          'label' => __('nav.invoices_pay'),
          'route' => 'customer.invoices.index',
          'active' => 'customer.invoices.*',
          'icon' => 'file',
          'tour' => null,
      ],
      [
          'label' => __('nav.account_profile'),
          'route' => 'customer.profile.show',
          'active' => 'customer.profile.*',
          'icon' => 'users',
          'tour' => 'data-tour-profile',
      ],
  ];
  $showNewShipmentCta = ! request()->routeIs('customer.bookings.index', 'customer.bookings.create');
@endphp

<header data-customer-topnav class="sticky top-0 z-30 w-full bg-[#0F294A] text-white border-b border-white/10 shadow-sm">
  <div class="w-full px-3 h-16 flex items-center justify-between gap-2 sm:gap-3">
    <div class="flex items-center gap-3 min-w-0">
      <a
        href="{{ route('customer.dashboard') }}"
        aria-label="FastCargo"
        class="inline-flex min-h-[44px] min-w-0 items-center gap-2.5 rounded-lg pr-1 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white"
      >
        <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[#047857] text-white border border-white/15 shadow-sm">
          <x-icon name="ship" :size="18" />
        </span>
        <span class="hidden sm:block min-w-0 leading-tight">
          <span class="block font-display text-sm sm:text-base font-bold tracking-tight text-white truncate">FastCargo</span>
          <span class="hidden sm:block text-[11px] font-medium text-[#CBD5E1] truncate">{{ __('Customer') }}</span>
        </span>
      </a>

      @if (filled($pageTitle))
        @if ($asHeading)
          <h1 class="sr-only" data-topbar-page-title>{{ $pageTitle }}</h1>
        @else
          <span class="sr-only" data-topbar-page-title>{{ $pageTitle }}</span>
        @endif
      @endif
    </div>

    <nav aria-label="{{ __('Primary navigation') }}" class="hidden xl:flex items-center gap-1 min-w-0">
      @foreach ($navItems as $item)
        @php($isActive = request()->routeIs($item['active']))
        <a
          href="{{ route($item['route']) }}"
          @if($isActive) aria-current="page" @endif
          @if($item['tour']) {{ $item['tour'] }} @endif
          class="min-h-[44px] inline-flex items-center gap-2 rounded-lg px-2.5 2xl:px-3.5 text-sm font-medium transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white {{ $isActive ? 'bg-white/15 text-white shadow-[inset_0_-2px_0_0_#FFFFFF]' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}"
        >
          <x-icon :name="$item['icon']" :size="16" class="shrink-0" />
          <span>{{ $item['label'] }}</span>
        </a>
      @endforeach
    </nav>

    <div class="flex items-center gap-2 shrink-0">
      @if ($showNewShipmentCta)
        <a
          href="{{ route('customer.bookings.create') }}"
          class="bg-[#047857] hover:bg-[#065F46] text-white font-semibold text-xs sm:text-sm rounded-lg px-3.5 min-h-[40px] shadow-sm hidden sm:inline-flex items-center gap-1.5 transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white"
        >
          <x-icon name="plus" :size="15" />
          <span>{{ __('nav.new_shipment') }}</span>
        </a>
      @endif

      <div class="hidden md:flex items-center gap-2">
        <x-ui.currency-switcher />
        <x-ui.locale-switcher />
      </div>
      <x-ui.notification-bell :role="'customer'" :user="$resolvedUser" />

      <button
        type="button"
        data-ai-launcher
        aria-label="{{ __('Open FastCargo AI Copilot') }}"
        aria-expanded="false"
        aria-haspopup="dialog"
        aria-controls="aiDialog"
        title="{{ __('FastCargo AI Copilot') }}"
        class="min-h-[44px] min-w-[44px] sm:min-h-[36px] sm:min-w-[36px] inline-flex items-center justify-center gap-1.5 rounded-xl border border-white/15 bg-white/10 px-2 sm:px-2.5 text-xs font-semibold text-white hover:bg-white/15 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white"
      >
        <x-icon name="sparkle" :size="16" class="shrink-0" />
        <span class="hidden xl:inline">{{ __('AI Copilot') }}</span>
      </button>

      <div class="relative flex items-center shrink-0" data-fc-dropdown>
        <button
          type="button"
          data-bs-toggle="dropdown"
          data-fc-toggle="dropdown"
          aria-expanded="false"
          aria-haspopup="menu"
          class="min-h-[44px] inline-flex items-center gap-2 rounded-lg border border-white/15 bg-white/10 px-2.5 py-1.5 text-sm font-medium text-white hover:bg-white/15 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white"
        >
          <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#1D4ED8] text-xs font-bold text-white ring-1 ring-white/25">
            {{ $initials }}
          </span>
          <span class="hidden 2xl:inline max-w-[140px] truncate text-xs font-semibold text-white">
            {{ $displayName }}
          </span>
          <x-icon name="chevron-down" :size="14" class="text-[#CBD5E1] shrink-0" />
        </button>

        <div
          role="menu"
          class="dropdown-menu absolute right-0 top-full mt-2 w-64 max-w-[calc(100vw-2rem)] rounded-xl border border-[#DCE5F0] bg-white p-2 text-[#0F172A] shadow-lg z-50"
        >
          <div class="px-3 py-2 border-b border-[#E2E8F0]">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-[#475569]">{{ __('nav.signed_in_as') }}</p>
            <p class="mt-0.5 text-sm font-semibold text-[#0F172A] truncate">{{ $displayName }}</p>
            @if ($displayEmail !== '')
              <p class="text-xs font-mono text-[#475569] truncate">{{ $displayEmail }}</p>
            @endif
          </div>

          <div class="py-1.5 border-b border-[#E2E8F0]">
            <a
              href="{{ route('customer.profile.show') }}"
              role="menuitem"
              class="w-full min-h-[44px] inline-flex items-center gap-2.5 rounded-lg px-3 py-2 text-xs font-semibold text-[#334155] hover:bg-[#F4F7FB] hover:text-[#0F172A] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1D4ED8]"
            >
              <x-icon name="users" :size="16" class="shrink-0 text-[#475569]" />
              <span>{{ __('nav.account_profile') }}</span>
            </a>
            <a href="{{ route('customer.guides.index') }}" role="menuitem"
                class="flex min-h-11 items-center gap-2.5 rounded-lg px-3 text-sm hover:bg-slate-100 focus-visible:ring-2">
              <x-icon name="info" :size="16" />
              <span>{{ __('Shipment guides') }}</span>
            </a>
          </div>

          <form action="{{ route('customer.logout') }}" method="POST" class="pt-1.5">
            @csrf
            <button
              type="submit"
              role="menuitem"
              aria-label="{{ __('nav.logout') }}"
              class="w-full min-h-[44px] inline-flex items-center gap-2.5 rounded-lg px-3 py-2 text-xs font-semibold text-[#BE123C] hover:bg-[#FFF1F2] hover:text-[#9F1239] transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#BE123C]"
            >
              <x-icon name="logout" :size="16" class="shrink-0" />
              <span>{{ __('nav.logout') }}</span>
            </button>
          </form>
        </div>
      </div>

      <button
        id="customerMobileMenuBtn"
        type="button"
        aria-expanded="false"
        aria-controls="customerMobileNav"
        class="xl:hidden inline-flex items-center gap-1.5 min-h-[44px] px-2.5 sm:px-3 rounded-lg border border-white/15 bg-white/10 text-xs font-semibold text-white hover:bg-white/15 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white"
      >
        <x-icon name="menu" :size="18" />
        <span>{{ __('nav.menu') }}</span>
      </button>
    </div>
  </div>

  <nav id="customerMobileNav" aria-label="{{ __('Mobile navigation') }}" class="hidden xl:hidden border-t border-white/10 bg-[#0B203B] px-3 py-3 space-y-1.5">
    @foreach ($navItems as $item)
      @php($isActive = request()->routeIs($item['active']))
      <a
        href="{{ route($item['route']) }}"
        @if($isActive) aria-current="page" @endif
        class="min-h-[44px] flex items-center gap-2.5 rounded-lg px-3.5 text-sm font-medium transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white {{ $isActive ? 'bg-white/15 text-white' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}"
      >
        <x-icon :name="$item['icon']" :size="17" class="shrink-0" />
        <span>{{ $item['label'] }}</span>
      </a>
    @endforeach

    <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-white/10 md:hidden">
      <x-ui.currency-switcher />
      <x-ui.locale-switcher />
    </div>

    @if ($showNewShipmentCta)
      <div class="pt-2 border-t border-white/10">
        <a
          href="{{ route('customer.bookings.create') }}"
          class="min-h-[44px] w-full inline-flex items-center justify-center gap-1.5 rounded-lg bg-[#047857] hover:bg-[#065F46] px-4 text-sm font-semibold text-white shadow-sm transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white"
        >
          <x-icon name="plus" :size="16" />
          <span>{{ __('nav.new_shipment') }}</span>
        </a>
      </div>
    @endif
  </nav>
</header>

@once
<script>
  (() => {
    const toggleBtn = document.getElementById('customerMobileMenuBtn');
    const drawer = document.getElementById('customerMobileNav');
    if (!toggleBtn || !drawer || toggleBtn.dataset.fcBound === '1') return;
    toggleBtn.dataset.fcBound = '1';

    const setOpen = (open) => {
      drawer.classList.toggle('hidden', !open);
      toggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    };

    toggleBtn.addEventListener('click', () => {
      setOpen(drawer.classList.contains('hidden'));
    });

    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && !drawer.classList.contains('hidden')) {
        setOpen(false);
        toggleBtn.focus();
      }
    });

    window.addEventListener('resize', () => {
      if (!toggleBtn.getClientRects().length && !drawer.classList.contains('hidden')) {
        setOpen(false);
      }
    });
  })();
</script>
@endonce
