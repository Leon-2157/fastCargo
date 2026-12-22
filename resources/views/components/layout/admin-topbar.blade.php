@props([
    'user' => null,
    'pageTitle' => null,
    'asHeading' => true,
])

@php
  $resolvedUser = $user ?? auth('admin')->user();
  $displayName = $resolvedUser?->name ?? __('Administrator');
  $displayEmail = $resolvedUser?->email ?? '';
  $adminRoleLabel = $resolvedUser?->admin_role ?? 'SUPER_ADMIN';

  $nameParts = preg_split('/\s+/', trim((string) $displayName)) ?: [];
  $firstInitial = mb_substr($nameParts[0] ?? 'A', 0, 1);
  $secondInitial = isset($nameParts[1])
      ? mb_substr($nameParts[1], 0, 1)
      : (mb_strlen($nameParts[0] ?? '') > 1 ? mb_substr($nameParts[0], 1, 1) : 'D');
  $initials = strtoupper($firstInitial . $secondInitial);
@endphp

<header class="sticky top-0 z-30 h-16 w-full bg-[#02040A] border-b border-slate-400/15 px-3 sm:px-5 lg:px-6 flex items-center justify-between gap-3">
  <div class="flex items-center gap-2.5 min-w-0">
    <button
      id="sidebarToggleTop"
      type="button"
      aria-label="{{ __('Toggle navigation menu') }}"
      class="lg:hidden min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-xl border border-slate-400/15 bg-[#0B1222] text-slate-100 hover:border-sky-400/40 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
    >
      <x-icon name="menu" :size="20" />
    </button>

    <x-ui.badge status="admin" size="sm">{{ __('ADMIN') }}</x-ui.badge>

    @if (filled($pageTitle))
      <div class="sr-only sm:not-sr-only sm:inline-flex items-center gap-2 min-w-0 max-w-[200px] md:max-w-sm lg:max-w-lg" data-topbar-page-title>
        <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-sky-400" aria-hidden="true"></span>
        @if ($asHeading)
          <h1 class="truncate font-display text-sm font-semibold tracking-tight text-slate-50 m-0">{{ $pageTitle }}</h1>
        @else
          <span class="truncate font-display text-sm font-semibold tracking-tight text-slate-50">{{ $pageTitle }}</span>
        @endif
      </div>
    @endif
  </div>

  <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
    <div class="hidden sm:inline-flex items-center gap-1.5">
      <x-ui.currency-switcher />
      <x-ui.locale-switcher />
    </div>

    <x-ui.notification-bell role="admin" :user="$resolvedUser" />

    <button
      type="button"
      data-ai-launcher
      aria-label="{{ __('Open FastCargo AI Copilot') }}"
      aria-expanded="false"
      aria-haspopup="dialog"
      aria-controls="aiDialog"
      title="{{ __('FastCargo AI Copilot') }}"
      class="min-h-[44px] min-w-[44px] sm:min-h-[36px] sm:min-w-[36px] inline-flex items-center justify-center gap-1.5 rounded-full border border-sky-400/45 bg-[#0B1222] px-2.5 sm:px-3 text-xs font-semibold text-sky-300 hover:bg-[#111B33] hover:border-sky-400 hover:text-slate-50 transition cursor-pointer whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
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

        class="min-h-[44px] inline-flex items-center gap-2 rounded-xl border border-slate-400/15 bg-[#0B1222] px-2 sm:px-3 py-1.5 text-sm font-medium text-slate-100 hover:border-sky-400/40 hover:bg-[#111B33] transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
      >
        <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-sky-400/15 border border-sky-400/35 text-[11px] font-mono font-bold text-sky-300">
          {{ $initials }}
        </span>
        <span class="hidden lg:inline max-w-[160px] truncate text-xs font-semibold text-slate-100">
          {{ $displayName }}
        </span>
        <x-icon name="chevron-down" :size="14" class="text-slate-400 shrink-0" />
        <span class="sr-only">{{ __('Account menu') }}</span>
      </button>

      <div
        role="menu"
        class="dropdown-menu absolute right-0 top-full mt-2 w-64 max-w-[calc(100vw-2rem)] rounded-2xl bg-[#0B1222] border border-sky-400/25 p-2 shadow-2xl z-50"
      >
        <div class="px-3 py-2.5 border-b border-slate-400/15">
          <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">{{ __('nav.signed_in_as') }}</p>
          <p class="mt-0.5 text-sm font-semibold text-slate-50 truncate">{{ $displayName }}</p>
          @if ($displayEmail !== '')
            <p class="text-xs font-mono text-slate-400 truncate">{{ $displayEmail }}</p>
          @endif
          <span class="mt-1.5 inline-flex items-center rounded-full bg-indigo-400/15 border border-indigo-400/35 px-2.5 py-0.5 font-mono text-[10px] font-semibold text-indigo-300">
            {{ $adminRoleLabel }}
          </span>
        </div>

        <div class="flex items-center justify-between gap-2 px-2 py-2 border-b border-slate-400/15 sm:hidden">
          <x-ui.currency-switcher />
          <x-ui.locale-switcher />
        </div>

        <div class="py-1.5 border-b border-slate-400/15">
          <a
            href="{{ route('admin.profile.show') }}"
            role="menuitem"
            class="w-full min-h-[44px] inline-flex items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-semibold text-slate-300 hover:bg-sky-400/10 hover:text-sky-200 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
          >
            <x-icon name="shield" :size="16" class="shrink-0 text-sky-400" />
            <span>{{ __('Account Security') }}</span>
          </a>
        </div>

        <form action="{{ route('admin.logout') }}" method="POST" class="pt-1.5">
          @csrf
          <button
            type="submit"
            role="menuitem"
            aria-label="{{ __('Sign out') }}"
            class="w-full min-h-[44px] inline-flex items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-semibold text-[#FDA4AF] hover:bg-rose-500/15 hover:text-white transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-400"
          >
            <x-icon name="logout" :size="16" class="shrink-0" />
            <span>{{ __('nav.logout') }}</span>
          </button>
        </form>
      </div>
    </div>
  </div>
</header>
