@php
  $audience = request()->routeIs('operator.*') ? 'OPERATOR' : (request()->routeIs('admin.*') ? 'ADMIN' : 'CUSTOMER');
  $isCustomerAuth = $audience === 'CUSTOMER';
  $isOperatorAuth = $audience === 'OPERATOR';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ! $isCustomerAuth])>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="{{ $isCustomerAuth ? '#0F294A' : ($isOperatorAuth ? '#07080B' : '#02040A') }}">
  <link rel="manifest" href="/manifest.webmanifest">
  <link rel="icon" type="image/svg+xml" href="/assets/icons/fastcargo-icon.svg">
  <link rel="apple-touch-icon" href="/assets/icons/icon-192.png">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <meta name="apple-mobile-web-app-title" content="FastCargo">
  <title>@yield('title', 'FastCargo Enterprise')</title>

  <script>
    window.__fcLocale = @js(app()->getLocale());
    window.__fcI18n = @js(trans('js'));
  </script>
  {{ Vite::fonts() }}
  @vite(['resources/css/app.css', 'resources/js/app.js'])
  <link rel="stylesheet" href="/assets/vendor/fontawesome/css/all.min.css">
  @stack('styles')
</head>

@if ($isCustomerAuth)
<body data-portal-role="customer" class="bg-[#F4F7FB] text-[#0F172A] min-h-dvh flex flex-col antialiased selection:bg-[#1D4ED8]/15 selection:text-[#0F172A]">
  <a
    href="#main"
    class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-[#1D4ED8] focus:ring-2 focus:ring-[#1D4ED8]"
  >
    {{ __('Skip to content') }}
  </a>

  <header class="w-full bg-[#0F294A] text-white border-b border-white/10 shadow-sm">
    <div class="w-full px-3 h-16 flex items-center justify-between gap-3">
      <a
        href="{{ config('app.portal_urls.landing', 'http://fastcargo.local:8080') }}"
        class="inline-flex min-h-[44px] items-center gap-2.5 rounded-lg pr-1 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white"
      >
        <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[#047857] text-white border border-white/15 shadow-sm">
          <x-icon name="ship" :size="18" />
        </span>
        <span class="leading-tight">
          <span class="block font-display text-sm sm:text-base font-bold tracking-tight text-white">FastCargo</span>
          <span class="block text-[11px] font-medium text-[#CBD5E1]">{{ __('Customer Portal') }}</span>
        </span>
      </a>

      <div class="flex items-center gap-2">
        <x-ui.locale-switcher />
        <a
          href="{{ config('app.portal_urls.landing', 'http://fastcargo.local:8080') }}"
          class="inline-flex min-h-[44px] items-center gap-1.5 rounded-lg px-3 text-xs sm:text-sm font-medium text-[#CBD5E1] hover:bg-white/10 hover:text-white transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white"
        >
          <span aria-hidden="true">&larr;</span>
          <span>{{ __('FastCargo Home') }}</span>
        </a>
      </div>
    </div>
  </header>

  <main id="main" class="flex-1 w-full max-w-5xl mx-auto px-4 sm:px-6 py-8 sm:py-12 flex flex-col justify-center min-w-0">
    <x-governance.announcements :audience="$audience" />
    <div class="mx-auto w-full max-w-md has-[.max-w-lg]:max-w-lg has-[.max-w-2xl]:max-w-2xl rounded-2xl">
      @yield('content')
    </div>
  </main>

  @stack('scripts')
</body>
@elseif ($audience === 'OPERATOR')
<body data-portal-role="operator" class="bg-[#07080B] text-[#F3F4F6] min-h-dvh flex flex-col relative overflow-x-clip antialiased selection:bg-[#1A73FF]/30 selection:text-[#F3F4F6]">
  <a
    href="#main"
    class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:bg-[#0D0F13] focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-[#F3F4F6] focus:ring-2 focus:ring-[#1A73FF]"
  >
    {{ __('Skip to content') }}
  </a>

  <header class="relative z-10 w-full bg-[#07080B]/95 border-b border-white/[0.06]">
    <div class="w-full px-3 sm:px-6 h-16 flex items-center justify-between gap-2 sm:gap-3">
      <a
        href="{{ config('app.portal_urls.landing', 'http://fastcargo.local:8080') }}"
        class="inline-flex min-h-[44px] items-center gap-2.5 rounded-lg pr-1 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
      >
        <span class="inline-flex h-8 w-8 sm:h-9 sm:w-9 shrink-0 items-center justify-center rounded-xl bg-[#1A73FF]/15 text-[#1A73FF] border border-[#1A73FF]/30">
          <x-icon name="ship" :size="18" />
        </span>
        <span class="flex flex-col sm:flex-row sm:items-center sm:gap-2.5 leading-tight">
          <span class="font-display text-sm sm:text-base font-bold tracking-tight text-[#F3F4F6]">FastCargo</span>
          <span class="hidden sm:inline-block h-4 w-px bg-white/15" aria-hidden="true"></span>
          <span class="text-[11px] sm:text-sm font-medium text-[#A1A7B3]">{{ __('Operator Portal') }}</span>
        </span>
      </a>

      <div class="flex items-center gap-2 shrink-0">
        <x-ui.locale-switcher />
        <span class="inline-flex min-h-[36px] items-center gap-1.5 rounded-full border border-white/[0.10] bg-[#13161B] px-2.5 sm:px-3.5 py-1.5 text-[11px] sm:text-xs font-medium text-[#F3F4F6] shrink-0">
          <span class="h-2 w-2 rounded-full bg-[#22C55E] shadow-[0_0_8px_rgba(34,197,94,0.65)]" aria-hidden="true"></span>
          <span>{{ __('VPN Verified') }}</span>
        </span>
      </div>
    </div>
  </header>

  <main id="main" class="relative flex-1 w-full px-4 sm:px-6 py-8 sm:py-12 flex flex-col justify-center min-w-0">
    <div
      class="pointer-events-none absolute inset-0 flex items-center justify-center overflow-hidden"
      aria-hidden="true"
    >
      <div class="h-[440px] w-[440px] sm:h-[580px] sm:w-[580px] rounded-full bg-[radial-gradient(circle,rgba(26,115,255,0.16)_0%,rgba(26,115,255,0.05)_42%,transparent_72%)] blur-2xl"></div>
    </div>

    <div class="relative z-10 w-full max-w-2xl mx-auto">
      <x-governance.announcements :audience="$audience" />
    </div>

    <div class="relative z-10 mx-auto w-full max-w-md has-[.max-w-lg]:max-w-lg has-[.max-w-2xl]:max-w-2xl">
      @yield('content')
    </div>
  </main>

  @stack('scripts')
</body>
@else
<body data-global-starfield class="fc-orbital-grid fc-radar-mesh bg-canvas text-ink-primary min-h-dvh flex flex-col justify-center relative overflow-x-clip antialiased selection:bg-cyan-glow/30 selection:text-ink-primary">
  <a
    href="#main"
    class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:bg-surface-0 focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-cyan-glow focus:ring-2 focus:ring-cyan-glow"
  >
    {{ __('Skip to content') }}
  </a>

  <div class="pointer-events-none fixed inset-0 z-[1] flex items-center justify-center overflow-hidden" aria-hidden="true">
    <svg aria-hidden="true" class="fc-orbit-ring h-[540px] w-[540px] sm:h-[680px] sm:w-[680px] opacity-35 animate-[fc-radar-sweep_68s_linear_infinite]" viewBox="0 0 600 600" fill="none">
      <circle cx="300" cy="300" r="260" stroke="rgba(56,189,248,0.28)" stroke-width="1" stroke-dasharray="6 10" />
      <circle cx="300" cy="300" r="205" stroke="rgba(129,140,248,0.24)" stroke-width="1" stroke-dasharray="2 8" />
    </svg>
    <svg aria-hidden="true" class="fc-orbit-ring absolute h-[380px] w-[380px] sm:h-[480px] sm:w-[480px] opacity-30 animate-[fc-radar-sweep_44s_linear_infinite_reverse]" viewBox="0 0 400 400" fill="none">
      <circle cx="200" cy="200" r="176" stroke="rgba(56,189,248,0.34)" stroke-width="1" stroke-dasharray="14 14" />
      <circle cx="200" cy="24" r="3" fill="#38BDF8" />
    </svg>
  </div>

  <main id="main" class="relative z-10 w-full max-w-5xl mx-auto px-4 sm:px-6 py-8 sm:py-12 min-w-0">
    <x-governance.announcements :audience="$audience" />
    <div class="mx-auto w-full max-w-md has-[.max-w-lg]:max-w-lg has-[.max-w-2xl]:max-w-2xl">
      <div class="mb-3 flex items-center justify-between gap-2 px-1">
        <span class="fc-micro-label text-cyan-glow">{{ __('CREW ACCESS // AUTHENTICATION NODE') }}</span>
        <div class="flex items-center gap-2 shrink-0">
          <x-ui.locale-switcher />
          <span class="inline-flex items-center gap-1.5 fc-micro-label text-emerald-glow shrink-0">
            <span class="ais-live-dot" aria-hidden="true"></span>
            <span>{{ __('LINK READY') }}</span>
          </span>
        </div>
      </div>

      <div class="relative fc-spacex-frame rounded-2xl border border-cyan-glow/20 bg-surface-0/30 p-2.5 sm:p-3.5 backdrop-blur-sm">
        <span class="fc-corner-tl" aria-hidden="true"></span>
        <span class="fc-corner-tr" aria-hidden="true"></span>
        <span class="fc-corner-bl" aria-hidden="true"></span>
        <span class="fc-corner-br" aria-hidden="true"></span>
        @yield('content')
      </div>
    </div>
  </main>

  @stack('scripts')
</body>
@endif
</html>
