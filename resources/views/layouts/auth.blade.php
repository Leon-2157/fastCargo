<!DOCTYPE html>
<html lang="en" class="dark">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#050811">
  <title>@yield('title', 'FastCargo Enterprise')</title>

  @vite(['resources/css/app.css', 'resources/js/app.js'])
  <link rel="stylesheet" href="/assets/vendor/fontawesome/css/all.min.css">
  @stack('styles')
</head>

<body data-global-starfield class="fc-orbital-grid fc-radar-mesh bg-canvas text-ink-primary min-h-dvh flex flex-col justify-center antialiased selection:bg-cyan-glow/30 selection:text-ink-primary">
  <a
    href="#main"
    class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:bg-surface-0 focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-cyan-glow focus:ring-2 focus:ring-cyan-glow"
  >
    Skip to content
  </a>

  <main id="main" class="w-full max-w-5xl mx-auto px-4 sm:px-6 py-8 sm:py-12 min-w-0">
    @yield('content')
  </main>

  @stack('scripts')
</body>
</html>
