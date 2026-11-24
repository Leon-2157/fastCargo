<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="theme-color" content="#050811">
  <link rel="manifest" href="/manifest.webmanifest">
  <link rel="icon" type="image/svg+xml" href="/assets/icons/fastcargo-icon.svg">
  <link rel="apple-touch-icon" href="/assets/icons/icon-192.png">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <meta name="apple-mobile-web-app-title" content="FastCargo">
  <title>@yield('title', 'Dashboard') — FastCargo Enterprise</title>

  <script>window.__fcCountryStates = @js(app(\App\Modules\Shared\Services\ActiveServiceCountryService::class)->mapCountryStatesPayload());</script>
  @vite(['resources/css/app.css', 'resources/js/app.js'])
  <link rel="stylesheet" href="/assets/vendor/fontawesome/css/all.min.css">
  @livewireStyles
  @stack('styles')
</head>

@php
  $currentRole = in_array($role ?? null, ['customer', 'operator', 'admin'], true) ? $role : 'customer';
  $currentUser = auth($currentRole)->user();
  $successMessage = session('success') ?? session('status');
  $isCountryOperator = $currentRole === 'operator'
      ? ($currentUser?->operatorProfile?->isCountryOperator() ?? false)
      : false;
  $rawPageTitle = html_entity_decode(trim($__env->yieldContent('title', 'Dashboard')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
  $activePageTitle = trim((string) preg_replace('/\s+[—|-]\s+FastCargo.*$/u', '', $rawPageTitle)) ?: 'Dashboard';
  $topbarHeading = ! $__env->hasSection('spatial-mode');
@endphp

<body data-portal-role="{{ $currentRole }}" id="page-top" data-global-starfield class="bg-canvas text-ink-primary min-h-dvh antialiased selection:bg-cyan-glow/30 selection:text-ink-primary">
  <a
    href="#main"
    class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:bg-surface-0 focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-cyan-glow focus:ring-2 focus:ring-cyan-glow"
  >
    Skip to main content
  </a>

  <div id="wrapper" class="relative z-10 flex min-h-dvh w-full overflow-x-clip">
    <x-layout.sidebar-nav :role="$currentRole" :is-country-operator="$isCountryOperator" />

    <div id="content-wrapper" class="@yield('cockpit-viewport') flex-1 flex flex-col min-w-0 min-h-dvh">
      <div id="content" class="min-h-0 flex-1 flex flex-col min-w-0">
        <x-layout.topbar :role="$currentRole" :is-country-operator="$isCountryOperator" :user="$currentUser" :page-title="$activePageTitle" :as-heading="$topbarHeading" />
        <x-governance.announcements :audience="strtoupper($currentRole)" />

        <main id="main" class="min-h-0 flex-1 flex flex-col min-w-0">
          @hasSection('spatial-mode')
            <div class="relative flex-1 min-h-[calc(100dvh-4rem)] fc-orbital-grid">
              <div class="absolute inset-0 z-0 pointer-events-none">
                <div class="sticky top-16 h-[calc(100dvh-4rem)] w-full pointer-events-auto">
                  @yield('spatial-canvas')
                </div>
              </div>

              <div class="relative z-10 pointer-events-none px-4 sm:px-6 lg:px-8 py-5 space-y-4">
                @if ($successMessage || session('error') || session('warning'))
                  <div class="pointer-events-auto space-y-3">
                    @if ($successMessage)
                      <x-ui.alert type="success">{{ $successMessage }}</x-ui.alert>
                    @endif
                    @if (session('error'))
                      <x-ui.alert type="danger">{{ session('error') }}</x-ui.alert>
                    @endif
                    @if (session('warning'))
                      <x-ui.alert type="warning">{{ session('warning') }}</x-ui.alert>
                    @endif
                  </div>
                @endif

                <div class="pointer-events-none min-w-0">
                  @hasSection('content')
                    @yield('content')
                  @else
                    {{ $slot ?? '' }}
                  @endif
                </div>
              </div>
            </div>
          @else
            <div @class([
              'flex-1 fc-orbital-grid min-w-0 min-h-0',
              'flex flex-col gap-3 p-3' => $__env->hasSection('align-dashboard-content'),
              'px-3 py-3 sm:py-4 space-y-4' => ! $__env->hasSection('align-dashboard-content'),
            ])>
              @if ($successMessage)
                <x-ui.alert type="success">{{ $successMessage }}</x-ui.alert>
              @endif
              @if (session('error'))
                <x-ui.alert type="danger">{{ session('error') }}</x-ui.alert>
              @endif
              @if (session('warning'))
                <x-ui.alert type="warning">{{ session('warning') }}</x-ui.alert>
              @endif

              @hasSection('content')
                @yield('content')
              @else
                {{ $slot ?? '' }}
              @endif
            </div>
          @endif
        </main>
      </div>
    </div>
  </div>

  @livewire('ai-chat-widget', ['role' => $currentRole, 'pageContext' => $pageContext ?? []])

  @if ($currentRole === 'customer' && $currentUser)
    <x-governance.onboarding-tour :user="$currentUser" />
  @endif
  @livewireScripts
  @stack('scripts')
</body>
</html>
