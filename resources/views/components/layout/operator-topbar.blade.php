@props([
    'isCountryOperator' => true,
    'user' => null,
    'pageTitle' => '',
    'asHeading' => true,
])

@php
  $resolvedUser = $user ?? auth('operator')->user();
  $opProfile = $resolvedUser?->operatorProfile;
  $isOnDuty = (bool) ($opProfile?->is_on_duty ?? true);
  $countryCode = strtoupper((string) ($opProfile?->country_code ?? 'ID'));
  $hasCountryHandover = $isOnDuty && $countryCode !== '';
  $displayName = $resolvedUser?->name ?? __('Operator');
  $displayEmail = $resolvedUser?->email ?? '';

  $nameParts = preg_split('/\s+/', trim($displayName)) ?: [];
  $firstInitial = mb_substr($nameParts[0] ?? 'O', 0, 1);
  $secondInitial = isset($nameParts[1])
      ? mb_substr($nameParts[1], 0, 1)
      : (mb_strlen($nameParts[0] ?? '') > 1 ? mb_substr($nameParts[0], 1, 1) : 'P');
  $initials = strtoupper($firstInitial . $secondInitial);

  $scopeLabel = __('COUNTRY DESK') . ' · ' . $countryCode;
  $profileRoute = 'operator.profile.show';
  $profileLabel = __('nav.country_profile');
  $dutyRoute = 'operator.profile.duty';
  $searchRoute = 'operator.bookings.index';
@endphp

<header class="sticky top-0 z-30 h-16 w-full bg-[#06070A] border-b border-white/[0.06] px-3 sm:px-5 lg:px-6 flex items-center justify-between gap-2 sm:gap-3">
  <div class="flex items-center gap-2.5 min-w-0">
    <button
      id="sidebarToggleTop"
      type="button"
      aria-label="{{ __('Toggle navigation menu') }}"
      class="lg:hidden min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-xl border border-white/[0.08] bg-[#13161B] text-[#F3F4F6] hover:border-white/[0.18] transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
    >
      <x-icon name="menu" :size="20" />
    </button>

    @if (filled($pageTitle))
      <div class="sr-only sm:not-sr-only min-w-0 max-w-[180px] md:max-w-[260px]" data-topbar-page-title>
        @if ($asHeading)
          <h1 class="truncate text-sm font-semibold text-[#F3F4F6] m-0">{{ $pageTitle }}</h1>
        @else
          <span class="truncate text-sm font-semibold text-[#F3F4F6]">{{ $pageTitle }}</span>
        @endif
      </div>
    @endif
  </div>

  <div class="hidden md:flex flex-1 max-w-md min-w-0">
    <div class="flex items-center w-full h-10 rounded-full bg-[#13161B] border border-white/[0.08] focus-within:border-[#1A73FF] transition px-1.5 gap-1">
      <form method="GET" action="{{ route($searchRoute) }}" class="flex-1 flex items-center min-w-0">
        <label for="operatorTopbarSearch" class="sr-only">{{ __('Search waybill') }}</label>
        <input
          id="operatorTopbarSearch"
          type="search"
          name="search"
          value="{{ request('search') }}"
          placeholder="{{ __('Search waybill') }}"
          autocomplete="off"
          class="w-full min-w-0 bg-transparent border-0 px-1.5 text-xs text-[#F3F4F6] placeholder-[#7C8494] focus:outline-none focus:ring-0"
        >
        <button
          type="submit"
          aria-label="{{ __('Search') }}"
          class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-[#A1A7B3] hover:bg-white/[0.06] hover:text-[#F3F4F6] transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
        >
          <x-icon name="search" :size="14" />
        </button>
      </form>
    </div>
  </div>

  <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
    @if ($hasCountryHandover)
      <button
        type="button"
        data-bs-toggle="modal"
        data-bs-target="#hubShiftHandoverModal"
        aria-describedby="operatorTopbarDutyAction"
        class="min-h-[44px] [@media(pointer:fine)]:min-h-[38px] rounded-full px-3 inline-flex items-center gap-1.5 text-xs font-semibold bg-[#22C55E]/15 text-[#4ADE80] border border-[#22C55E]/35 hover:bg-[#22C55E]/25 transition cursor-pointer whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
      >
        <span class="h-2 w-2 rounded-full bg-[#22C55E] shrink-0" aria-hidden="true"></span>
        <span>{{ __('On Duty') }}</span>
      </button>
      <span id="operatorTopbarDutyAction" class="sr-only">{{ __('Go Off Duty') }}</span>
    @else
      <form
        method="POST"
        action="{{ route($dutyRoute) }}"
        class="inline-flex"
      >
        @csrf
        <input type="hidden" name="duty_target" value="on">
        <button
          type="submit"
          class="min-h-[44px] [@media(pointer:fine)]:min-h-[38px] rounded-full px-3 inline-flex items-center gap-1.5 text-xs font-semibold transition cursor-pointer whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF] bg-[#13161B] text-[#A1A7B3] border border-white/[0.12] hover:border-white/[0.24] hover:text-[#F3F4F6]"
        >
          <span class="h-2 w-2 rounded-full shrink-0 bg-[#7C8494]" aria-hidden="true"></span>
          <span>{{ __('Off Duty') }}</span>
        </button>
      </form>
    @endif

    <button
      type="button"
      data-bs-toggle="modal"
      data-bs-target="#operatorQrScannerModal"
      aria-label="{{ __('Scan QR') }}"
      class="min-h-[44px] min-w-[44px] [@media(pointer:fine)]:min-h-[38px] rounded-full bg-[#13161B] border border-white/[0.12] hover:border-[#1A73FF] px-2.5 sm:px-3.5 inline-flex items-center gap-1.5 text-xs font-semibold text-[#F3F4F6] transition cursor-pointer whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
    >
      <x-icon name="radar" :size="15" class="text-[#3B82F6] shrink-0" />
      <span class="hidden sm:inline">{{ __('Scan QR') }}</span>
    </button>

    <div class="hidden sm:inline-flex items-center gap-1.5">
      <x-ui.currency-switcher />
      <x-ui.locale-switcher />
    </div>

    <x-ui.notification-bell role="operator" :user="$resolvedUser" />

    <button
      type="button"
      data-ai-launcher
      aria-label="{{ __('Open FastCargo AI Copilot') }}"
      aria-expanded="false"
      aria-haspopup="dialog"
      aria-controls="aiDialog"
      title="{{ __('FastCargo AI Copilot') }}"
      class="min-h-[44px] min-w-[44px] [@media(pointer:fine)]:min-h-[36px] [@media(pointer:fine)]:min-w-[36px] inline-flex items-center justify-center gap-1.5 rounded-full border border-[#1A73FF] bg-[#1461DB] px-2 sm:px-3 text-xs font-semibold text-white hover:bg-[#124FB1] transition cursor-pointer whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF] focus-visible:ring-offset-2 focus-visible:ring-offset-[#06070A]"
    >
      <x-icon name="sparkle" :size="15" class="shrink-0" />
      <span class="hidden xl:inline">{{ __('AI Copilot') }}</span>
    </button>

    <div class="relative flex items-center shrink-0" data-fc-dropdown>
      <button
        type="button"
        data-bs-toggle="dropdown"
        data-fc-toggle="dropdown"
        aria-expanded="false"
        aria-haspopup="menu"

        class="min-h-[40px] inline-flex items-center gap-2 rounded-full border border-white/[0.10] bg-[#13161B] px-1.5 sm:px-2.5 py-1 text-sm font-medium text-[#F3F4F6] hover:border-white/[0.22] transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
      >
        <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#1A73FF]/20 border border-[#1A73FF]/45 text-[11px] font-bold text-[#F3F4F6]">
          {{ $initials }}
        </span>
        <span class="hidden 2xl:inline max-w-[140px] truncate text-xs font-semibold text-[#F3F4F6]">
          {{ $displayName }}
        </span>
        <x-icon name="chevron-down" :size="14" class="text-[#A1A7B3] shrink-0" />
        <span class="sr-only">{{ __('Account menu') }}</span>
      </button>

      <div
        role="menu"
        class="dropdown-menu absolute right-0 top-full mt-2 w-64 max-w-[calc(100vw-2rem)] rounded-2xl bg-[#0B0D10] border border-white/[0.10] p-2 shadow-2xl z-50"
      >
        <div class="px-3 py-2.5 border-b border-white/[0.07]">
          <p class="text-[11px] font-semibold uppercase tracking-wider text-[#7C8494]">{{ __('nav.signed_in_as') }}</p>
          <p class="mt-0.5 text-sm font-semibold text-[#F3F4F6] truncate">{{ $displayName }}</p>
          @if ($displayEmail !== '')
            <p class="text-xs font-mono text-[#A1A7B3] truncate">{{ $displayEmail }}</p>
          @endif
          <span class="mt-1.5 inline-flex items-center rounded-full bg-[#1A73FF]/15 border border-[#1A73FF]/35 px-2.5 py-0.5 font-mono text-[10px] font-semibold text-[#60A5FA]">
            {{ $scopeLabel }}
          </span>
        </div>

        <div class="flex items-center justify-between gap-2 px-2 py-2 border-b border-white/[0.07] sm:hidden">
          <x-ui.currency-switcher />
          <x-ui.locale-switcher />
        </div>

        <div class="py-1.5 border-b border-white/[0.07]">
          <a
            href="{{ route($profileRoute) }}"
            role="menuitem"
            class="w-full min-h-[44px] inline-flex items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-semibold text-[#A1A7B3] hover:bg-white/[0.06] hover:text-[#F3F4F6] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
          >
            <x-icon name="users" :size="16" class="shrink-0" />
            <span>{{ $profileLabel }}</span>
          </a>
        </div>

        <form action="{{ route('operator.logout') }}" method="POST" class="pt-1.5">
          @csrf
          <button
            type="submit"
            role="menuitem"
            aria-label="{{ __('nav.logout') }}"
            class="w-full min-h-[44px] inline-flex items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-semibold text-[#F87171] hover:bg-[#EF4444]/15 hover:text-[#FCA5A5] transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#EF4444]"
          >
            <x-icon name="logout" :size="16" class="shrink-0" />
            <span>{{ __('nav.logout') }}</span>
          </button>
        </form>
      </div>
    </div>
  </div>
</header>

