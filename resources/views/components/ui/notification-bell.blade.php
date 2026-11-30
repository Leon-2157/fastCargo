@props([
    'role' => 'customer',
    'user' => null,
])

@php
  $safeRole = in_array($role ?? null, ['customer', 'operator', 'admin'], true) ? $role : 'customer';
  $resolvedUser = $user ?? auth($safeRole)->user();
  $unreadCount = $resolvedUser ? $resolvedUser->unreadNotifications()->count() : 0;
  $listUrl = route($safeRole . '.notifications.index', [], false);
  $readAllUrl = route($safeRole . '.notifications.read-all', [], false);
@endphp

<div
  class="relative inline-flex items-center"
  data-fc-dropdown
  data-notification-bell-root
  data-notifications-url="{{ $listUrl }}"
  data-read-all-url="{{ $readAllUrl }}"
  data-user-id="{{ $resolvedUser?->id ?? '' }}"
  data-pusher-key="{{ config('broadcasting.connections.pusher.key', '') }}"
  data-pusher-host="{{ config('broadcasting.connections.pusher.options.host', '') }}"
  data-pusher-port="{{ config('broadcasting.connections.pusher.options.port', '6001') }}"
>
  <button
    type="button"
    data-bs-toggle="dropdown"
    data-fc-toggle="dropdown"
    data-notification-bell-trigger
    aria-expanded="false"
    aria-haspopup="menu"
    aria-label="{{ __('notifications.title') }}"
    class="relative min-h-[44px] min-w-[44px] sm:min-h-[36px] sm:min-w-[36px] inline-flex items-center justify-center rounded-xl border border-border-hairline bg-surface-2/85 text-ink-primary hover:border-border-strong hover:text-cyan-glow transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
  >
    <x-icon name="bell" :size="17" />
    <span
      data-notification-badge
      class="{{ $unreadCount > 0 ? 'inline-flex' : 'hidden' }} absolute -top-1 -right-1 min-w-[18px] h-[18px] items-center justify-center rounded-full bg-crimson-deep px-1 font-mono text-[10px] font-bold text-white shadow-hud tabular-nums"
    >
      {{ $unreadCount > 99 ? '99+' : $unreadCount }}
    </span>
  </button>

  <div
    role="menu"
    class="dropdown-menu absolute right-0 top-full mt-2 w-80 sm:w-96 max-w-[calc(100vw-2rem)] rounded-xl p-3 z-50 space-y-2.5"
  >
    <div class="flex items-center justify-between gap-2 border-b border-border-subtle pb-2">
      <div class="flex items-center gap-2">
        <x-icon name="bell" :size="15" class="text-cyan-glow" />
        <span class="font-display text-xs font-semibold uppercase tracking-wider text-ink-primary">{{ __('notifications.title') }}</span>
      </div>
      <button
        type="button"
        data-notification-read-all
        class="min-h-[32px] rounded-lg px-2 text-[11px] font-semibold text-cyan-glow hover:bg-cyan-glow/12 transition cursor-pointer"
      >
        {{ __('notifications.mark_all_read') }}
      </button>
    </div>

    <div data-notification-list class="max-h-72 overflow-y-auto space-y-2 pr-0.5 text-xs">
      <p class="py-4 text-center text-ink-muted">{{ __('notifications.empty') }}</p>
    </div>

    <div class="flex items-center justify-between gap-2 border-t border-border-subtle pt-2 text-[11px]">
      <a href="{{ route($safeRole . '.notifications.index') }}" class="font-semibold text-ink-secondary hover:text-cyan-glow transition">
        {{ __('View All') }}
      </a>
      <a href="{{ route($safeRole . '.profile.show') }}#notification-preferences" class="font-semibold text-cyan-glow hover:underline transition">
        {{ __('Manage Notification Preferences') }} &rarr;
      </a>
    </div>
  </div>
</div>

