@props([
    'role' => 'customer',
    'isCountryOperator' => false,
    'user' => null,
    'pageTitle' => null,
    'asHeading' => true,
])

@php
  $safeRole = in_array($role ?? null, ['customer', 'operator', 'admin'], true) ? $role : 'customer';
  $resolvedUser = $user ?? auth($safeRole)->user();
  $displayName = $resolvedUser?->name ?? __('Operator / User');
  $displayEmail = $resolvedUser?->email ?? '';
  $roleStatus = match ($safeRole) {
      'operator' => 'country_operator',
      'admin' => 'admin',
      default => 'customer',
  };
  $operatorScopeLabel = null;
  if ($safeRole === 'operator') {
      $opProf = $resolvedUser?->operatorProfile;
      if ($opProf) {
          $operatorScopeLabel = __('COUNTRY DESK').' · '.strtoupper((string) ($opProf->country_code ?? 'ID'));
      }
  }
@endphp

<header class="fc-topbar-hud fc-spacex-frame sticky top-3 z-30 mx-3 mt-3 rounded-xl px-4 sm:px-5">
  <span class="fc-corner-tl" aria-hidden="true"></span>
  <span class="fc-corner-tr" aria-hidden="true"></span>
  <span class="fc-corner-bl" aria-hidden="true"></span>
  <span class="fc-corner-br" aria-hidden="true"></span>

  <div class="flex items-center justify-between gap-3 min-h-[60px]">
    <div class="flex items-center gap-2.5 min-w-0">
      <button
        id="sidebarToggleTop"
        type="button"
        aria-label="{{ __('Toggle navigation menu') }}"
        class="lg:hidden min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-lg border border-border-hairline bg-surface-2 text-ink-primary hover:border-border-strong transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
      >
        <x-icon name="menu" :size="20" />
      </button>

      <x-ui.badge :status="$roleStatus" size="sm">
        {{ match ($safeRole) { 'admin' => __('ADMIN'), 'operator' => __('OPERATOR'), default => __('CUSTOMER') } }}
      </x-ui.badge>

      @if ($operatorScopeLabel)
        <span class="hidden md:inline-flex items-center rounded-md border border-border-hairline bg-surface-2/85 px-2 py-1 font-mono text-[11px] font-semibold tracking-wider text-cyan-glow">
          {{ $operatorScopeLabel }}
        </span>
      @endif

      @if (filled($pageTitle))
        <div class="hidden sm:inline-flex items-center gap-2 fc-badge fc-badge-emerald min-w-0 max-w-[200px] md:max-w-sm lg:max-w-md" data-topbar-page-title>
          <span class="ais-live-dot shrink-0" aria-hidden="true"></span>
          @if ($asHeading)
            <h1 class="truncate font-mono text-[0.65rem] font-semibold uppercase tracking-[0.12em] leading-none m-0">{{ $pageTitle }}</h1>
          @else
            <span class="truncate">{{ $pageTitle }}</span>
          @endif
        </div>
      @endif
    </div>

    <div class="flex items-center gap-2 shrink-0">
      <x-ui.currency-switcher />
      <x-ui.locale-switcher />
      <x-ui.notification-bell :role="$safeRole" :user="$resolvedUser" />

      <div class="relative flex items-center gap-2 shrink-0" data-fc-dropdown>
        <button
          type="button"
          data-bs-toggle="dropdown"
          data-fc-toggle="dropdown"
          aria-expanded="false"
          aria-haspopup="menu"
          class="min-h-[44px] inline-flex items-center gap-2.5 rounded-xl border border-border-hairline bg-surface-2/80 px-3 py-1.5 text-sm font-medium text-ink-primary hover:border-border-strong hover:bg-surface-3 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
        >
          <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-cyan-glow/15 border border-border-strong text-cyan-glow">
            <x-icon name="users" :size="16" />
          </span>
          <span class="hidden lg:inline max-w-[160px] truncate text-xs font-semibold text-ink-primary">
            {{ $displayName }}
          </span>
          <x-icon name="chevron-down" :size="14" class="text-ink-muted shrink-0" />
        </button>

        <div
          role="menu"
          class="dropdown-menu fc-spacex-frame absolute right-0 top-full mt-2 w-64 max-w-[calc(100vw-2rem)] rounded-xl p-2 z-50"
        >
          <div class="px-3 py-2 border-b border-border-subtle">
            <p class="fc-micro-label">{{ __('nav.signed_in_as') }}</p>
            <p class="mt-0.5 text-xs font-semibold text-ink-primary truncate">{{ $displayName }}</p>
            @if ($displayEmail !== '')
              <p class="text-xs font-mono text-ink-muted truncate">{{ $displayEmail }}</p>
            @endif
          </div>

          <form action="{{ route($safeRole . '.logout') }}" method="POST" class="mt-1.5">
            @csrf
            <button
              type="submit"
              role="menuitem"
              aria-label="{{ __('Sign out') }}"
              class="w-full min-h-[44px] inline-flex items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-semibold text-[#FDA4AF] hover:bg-crimson-glow/15 hover:text-white transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-crimson-glow"
            >
              <x-icon name="logout" :size="16" class="shrink-0" />
              <span>{{ __('nav.logout') }}</span>
            </button>
          </form>
        </div>
      </div>
    </div>
  </div>
</header>
