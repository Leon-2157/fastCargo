<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark scroll-smooth">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('title', __('landing.title'))</title>
  <meta name="description" content="FastCargo is the modern freight & multi-modal logistics operating system across countries worldwide. Multi-currency, escrow settlement, and real-time fleet telemetry.">
  <meta name="theme-color" content="#050811">
  <link rel="manifest" href="/manifest.webmanifest">
  <link rel="icon" type="image/svg+xml" href="/assets/icons/fastcargo-icon.svg">
  <link rel="apple-touch-icon" href="/assets/icons/icon-192.png">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <meta name="apple-mobile-web-app-title" content="FastCargo">

  <script>
    window.__fcLocale = @js(app()->getLocale());
    window.__fcI18n = @js(trans('js'));
    window.__fcCountryStates = @js(app(\App\Modules\Shared\Services\ActiveServiceCountryService::class)->mapCountryStatesPayload());
  </script>
  {{ Vite::fonts() }}
  @vite(['resources/css/app.css', 'resources/js/app.js'])
  <link rel="stylesheet" href="/assets/vendor/fontawesome/css/all.min.css">
  @stack('styles')
</head>

@php
  $customerPortalUrl = rtrim((string) config('app.portal_urls.customer', 'http://customer.fastcargo.local:8080'), '/');
@endphp

<body id="top" @yield('body-attrs') class="bg-canvas text-ink-primary min-h-dvh flex flex-col antialiased selection:bg-cyan-glow/30 selection:text-ink-primary @yield('body-class')">
  <a class="skip-link sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:bg-surface-0 focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-cyan-glow focus:ring-2 focus:ring-cyan-glow" href="#main">
    {{ __('Skip to content') }}
  </a>

  <header id="siteHeader" data-header class="site-header fc-spacex-frame sticky top-0 z-40 border-b border-border-hairline before:pointer-events-none before:absolute before:inset-0 before:-z-10 before:bg-surface-0/75 before:backdrop-blur-xl @yield('header-class')">
    <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8 min-h-[68px]">
      <a href="/" aria-label="FastCargo home" class="inline-flex min-h-[44px] items-center gap-2.5 rounded-lg pr-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow">
        <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-border-strong bg-cyan-glow/10 text-cyan-glow shadow-glow-cyan" aria-hidden="true">
          <x-icon name="globe" :size="20" />
        </span>
        <span class="font-display text-lg font-bold tracking-tight text-ink-primary">FastCargo</span>
      </a>

      <nav id="primary-menu" aria-label="Primary" class="hidden [&.is-open]:flex fixed inset-0 z-50 overflow-y-auto md:overflow-visible flex-col justify-between bg-canvas/95 backdrop-blur-xl p-6 md:static md:inset-auto md:z-auto md:flex md:flex-row md:items-center md:gap-6 md:bg-transparent md:backdrop-blur-none md:p-0">
        <div class="flex items-center justify-between border-b border-border-hairline pb-4 md:hidden">
          <span class="font-display text-base font-bold text-ink-primary">{{ __('nav.navigation') }}</span>
          <button
            type="button"
            aria-label="{{ __('nav.close_menu') }}"
            data-nav-close
            class="min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-xl border border-border-hairline bg-surface-2 text-ink-primary hover:border-border-strong focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
          >
            <x-icon name="close" :size="20" />
          </button>
        </div>

        <ul class="flex flex-col gap-2 py-6 md:flex-row md:items-center md:gap-1 md:py-0" role="list">
          <li>
            <a href="/#track" class="min-h-[44px] inline-flex w-full items-center rounded-lg px-3 py-2 text-sm font-medium text-ink-secondary hover:bg-surface-2 hover:text-ink-primary transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow">
              {{ __('nav.track_shipment') }}
            </a>
          </li>
          <li>
            <a href="{{ route('landing.help') }}" class="min-h-[44px] inline-flex w-full items-center rounded-lg px-3 py-2 text-sm font-medium text-ink-secondary hover:bg-surface-2 hover:text-ink-primary transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow">{{ __('Help Center') }}</a>
          </li>
          <li>
            <a href="/#services" class="min-h-[44px] inline-flex w-full items-center rounded-lg px-3 py-2 text-sm font-medium text-ink-secondary hover:bg-surface-2 hover:text-ink-primary transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow">
              {{ __('nav.asean_routes') }}
            </a>
          </li>
          <li>
            <a href="/#operator-apply" class="min-h-[44px] inline-flex w-full items-center rounded-lg px-3 py-2 text-sm font-medium text-ink-secondary hover:bg-surface-2 hover:text-ink-primary transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow">
              {{ __('nav.join_operator') }}
            </a>
          </li>
        </ul>

        <div class="flex flex-col gap-2.5 border-t border-border-hairline pt-4 md:flex-row md:items-center md:border-t-0 md:pt-0">
          <x-ui.locale-switcher />
          <a
            href="{{ $customerPortalUrl }}/login"
            class="min-h-[44px] inline-flex items-center justify-center rounded-xl border border-border-hairline bg-surface-2 px-4 py-2 text-sm font-semibold text-ink-primary hover:border-border-strong hover:bg-surface-3 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
          >
            {{ __('nav.sign_in') }}
          </a>
          <a
            href="{{ $customerPortalUrl }}/register"
            class="fc-btn fc-btn-primary min-h-[44px] inline-flex items-center justify-center px-4 py-2 text-sm font-semibold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
          >
            {{ __('nav.register_customer') }}
          </a>
        </div>
      </nav>

      <button
        type="button"
        aria-label="{{ __('nav.open_menu') }}"
        aria-expanded="false"
        aria-controls="primary-menu"
        data-nav-toggle
        class="md:hidden min-h-[44px] min-w-[44px] inline-flex items-center gap-2 rounded-xl border border-border-hairline bg-surface-2 px-3 py-2 text-xs font-semibold text-ink-primary hover:border-border-strong transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
      >
        <x-icon name="menu" :size="18" />
        <span>{{ __('nav.menu') }}</span>
      </button>
    </div>
  </header>

  <main id="main" class="flex-1 min-w-0">
    <x-governance.announcements audience="LANDING" />
    @yield('content')
  </main>

  @unless(View::hasSection('hide-footer'))
  <footer class="site-footer border-t border-border-hairline bg-surface-0/90">
    <div class="mx-auto flex max-w-7xl flex-col items-start justify-between gap-3 px-4 py-6 text-xs text-ink-muted sm:flex-row sm:items-center sm:px-6 lg:px-8">
      <span>© 2026 FastCargo Enterprise. {{ __('World Freight & Multi-Modal Logistics Operating System.') }}</span>
      <div class="flex flex-wrap items-center gap-4">
        <a href="/#top" class="min-h-[44px] inline-flex items-center text-ink-secondary hover:text-cyan-glow transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow rounded-md px-1">
          {{ __('nav.back_to_top') }}
        </a>
        <a href="/#operator-apply" class="min-h-[44px] inline-flex items-center text-ink-secondary hover:text-cyan-glow transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow rounded-md px-1">
          {{ __('nav.operator_program') }}
        </a>
        @foreach (['help' => __('Help Center'), 'privacy' => __('Privacy'), 'terms' => __('Terms')] as $page => $label)
          <a href="{{ route('landing.'.$page) }}" class="min-h-[44px] inline-flex items-center text-ink-secondary hover:text-cyan-glow">{{ $label }}</a>
        @endforeach
      </div>
    </div>
  </footer>
  @endunless

  <script>
    (function () {
      const menu = document.getElementById('primary-menu');
      const toggle = document.querySelector('[data-nav-toggle]');
      const closeBtn = document.querySelector('[data-nav-close]');
      if (!menu || !toggle) return;
      const setOpen = (open) => {
        menu.classList.toggle('is-open', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        document.body.style.overflow = open ? 'hidden' : '';
        if (open) closeBtn?.focus({ preventScroll: true });
        else toggle.focus({ preventScroll: true });
      };
      toggle.addEventListener('click', () => setOpen(!menu.classList.contains('is-open')));
      closeBtn?.addEventListener('click', () => setOpen(false));
      menu.querySelectorAll('a').forEach((link) => link.addEventListener('click', () => setOpen(false)));
      document.addEventListener('keydown', (ev) => {
        if (ev.key === 'Escape' && menu.classList.contains('is-open')) setOpen(false);
      });
    })();
  </script>
  @stack('scripts')
</body>
</html>
