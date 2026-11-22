@props([
    'role' => 'customer',
    'isCountryOperator' => false,
    'user' => null,
])

@php
  $safeRole = in_array($role ?? null, ['customer', 'operator', 'admin'], true) ? $role : 'customer';
  $resolvedUser = $user ?? auth($safeRole)->user();
  $displayName = $resolvedUser?->name ?? 'Operator / User';
  $displayEmail = $resolvedUser?->email ?? '';
  $roleStatus = match ($safeRole) {
      'operator' => $isCountryOperator ? 'country_operator' : 'hub_operator',
      'admin' => 'admin',
      default => 'customer',
  };
@endphp

<header class="fc-topbar-hud sticky top-0 z-30 w-full px-4 sm:px-6">
  <div class="flex items-center justify-between gap-3 min-h-[64px]">
    <div class="flex items-center gap-2.5 min-w-0">
      <button
        id="sidebarToggleTop"
        type="button"
        aria-label="Toggle navigation menu"
        class="md:hidden min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-lg border border-border-hairline bg-surface-2 text-ink-primary hover:border-border-strong transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
      >
        <x-icon name="menu" :size="20" />
      </button>

      <x-ui.badge :status="$roleStatus" size="sm">
        {{ strtoupper($safeRole) }}
      </x-ui.badge>

      <div class="hidden sm:inline-flex items-center gap-2 rounded-full border border-emerald-glow/30 bg-emerald-glow/10 px-3 py-1 text-xs font-medium text-ink-secondary min-w-0">
        <span class="ais-live-dot shrink-0" aria-hidden="true"></span>
        <span class="truncate">ASEAN Multi-Modal Network Connected</span>
      </div>
    </div>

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
        class="dropdown-menu absolute right-0 top-full mt-2 w-64 max-w-[calc(100vw-2rem)] rounded-2xl border border-border-strong bg-surface-0/95 backdrop-blur-xl p-2 shadow-hud z-50"
      >
        <div class="px-3 py-2 border-b border-border-subtle">
          <p class="text-[11px] uppercase tracking-wider text-ink-muted">Signed in as</p>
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
            aria-label="Sign out"
            class="w-full min-h-[44px] inline-flex items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-semibold text-[#FDA4AF] hover:bg-crimson-glow/15 hover:text-white transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-crimson-glow"
          >
            <x-icon name="logout" :size="16" class="shrink-0" />
            <span>Logout</span>
          </button>
        </form>
      </div>
    </div>
  </div>
</header>
