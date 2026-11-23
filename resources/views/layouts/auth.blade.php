<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#02040A">
  <link rel="manifest" href="/manifest.webmanifest">
  <link rel="icon" type="image/svg+xml" href="/assets/icons/fastcargo-icon.svg">
  <link rel="apple-touch-icon" href="/assets/icons/icon-192.png">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <meta name="apple-mobile-web-app-title" content="FastCargo">
  <title>@yield('title', 'FastCargo Enterprise')</title>

  @vite(['resources/css/app.css', 'resources/js/app.js'])
  <link rel="stylesheet" href="/assets/vendor/fontawesome/css/all.min.css">
  @stack('styles')
</head>

<body data-global-starfield class="fc-orbital-grid fc-radar-mesh bg-canvas text-ink-primary min-h-dvh flex flex-col justify-center relative overflow-x-clip antialiased selection:bg-cyan-glow/30 selection:text-ink-primary">
  <a
    href="#main"
    class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:bg-surface-0 focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-cyan-glow focus:ring-2 focus:ring-cyan-glow"
  >
    Skip to content
  </a>

  <div class="pointer-events-none fixed inset-0 z-[1] flex items-center justify-center overflow-hidden" aria-hidden="true">
    <svg class="fc-orbit-ring h-[540px] w-[540px] sm:h-[680px] sm:w-[680px] opacity-35 animate-[fc-radar-sweep_68s_linear_infinite]" viewBox="0 0 600 600" fill="none">
      <circle cx="300" cy="300" r="260" stroke="rgba(56,189,248,0.28)" stroke-width="1" stroke-dasharray="6 10" />
      <circle cx="300" cy="300" r="205" stroke="rgba(129,140,248,0.24)" stroke-width="1" stroke-dasharray="2 8" />
    </svg>
    <svg class="fc-orbit-ring absolute h-[380px] w-[380px] sm:h-[480px] sm:w-[480px] opacity-30 animate-[fc-radar-sweep_44s_linear_infinite_reverse]" viewBox="0 0 400 400" fill="none">
      <circle cx="200" cy="200" r="176" stroke="rgba(56,189,248,0.34)" stroke-width="1" stroke-dasharray="14 14" />
      <circle cx="200" cy="24" r="3" fill="#38BDF8" />
    </svg>
  </div>

  <main id="main" class="relative z-10 w-full max-w-5xl mx-auto px-4 sm:px-6 py-8 sm:py-12 min-w-0">
    @php($audience = request()->routeIs('operator.*') ? 'OPERATOR' : (request()->routeIs('admin.*') ? 'ADMIN' : 'CUSTOMER'))
    <x-governance.announcements :audience="$audience" />
    <div class="mx-auto w-full max-w-md has-[.max-w-lg]:max-w-lg has-[.max-w-2xl]:max-w-2xl">
      <div class="mb-3 flex items-center justify-between gap-2 px-1">
        <span class="fc-micro-label text-cyan-glow">CREW ACCESS // AUTHENTICATION NODE</span>
        <span class="inline-flex items-center gap-1.5 fc-micro-label text-emerald-glow shrink-0">
          <span class="ais-live-dot" aria-hidden="true"></span>
          <span>LINK READY</span>
        </span>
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
</html>
