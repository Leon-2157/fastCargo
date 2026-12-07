@php
  $currentRole = in_array($role ?? null, ['customer', 'operator', 'admin'], true) ? $role : 'customer';
  $isCustomer = $currentRole === 'customer';
  $isOperator = $currentRole === 'operator';
  $isAdmin = $currentRole === 'admin';
  $currentUser = auth($currentRole)->user();
  $successMessage = session('success') ?? session('status');
  $operatorProfile = $isOperator ? $currentUser?->operatorProfile : null;
  $isCountryOperator = $operatorProfile?->isCountryOperator() ?? false;
  $rawPageTitle = html_entity_decode(trim($__env->yieldContent('title', 'Dashboard')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
  $activePageTitle = trim((string) preg_replace('/\s+[\x{2014}|-]\s+FastCargo.*$/u', '', $rawPageTitle)) ?: 'Dashboard';
  $topbarHeading = ! $__env->hasSection('spatial-mode');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ! $isCustomer])>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="theme-color" content="{{ $isCustomer ? '#0F294A' : ($isOperator ? '#06070A' : '#02040A') }}">
  <link rel="manifest" href="/manifest.webmanifest">
  <link rel="icon" type="image/svg+xml" href="/assets/icons/fastcargo-icon.svg">
  <link rel="apple-touch-icon" href="/assets/icons/icon-192.png">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <meta name="apple-mobile-web-app-title" content="FastCargo">
  <title>@yield('title', 'Dashboard'){{ $isCustomer ? ' | FastCargo' : ($isOperator ? ' | FastCargo Operator' : ' - FastCargo Enterprise') }}</title>

  <script>
    window.__fcLocale = @js(app()->getLocale());
    window.__fcI18n = @js(trans('js'));
    window.__fcCountryStates = @js(app(\App\Modules\Shared\Services\ActiveServiceCountryService::class)->mapCountryStatesPayload());
  </script>
  {{ Vite::fonts() }}
  @vite(['resources/css/app.css', 'resources/js/app.js'])
  <link rel="stylesheet" href="/assets/vendor/fontawesome/css/all.min.css">
  @livewireStyles
  @stack('styles')
</head>

<body
  data-portal-role="{{ $currentRole }}"
  @if ($isOperator) data-operator-country="{{ strtoupper((string) $operatorProfile?->country_code) }}" @endif
  id="page-top"
  @if (! $isCustomer && ! $isOperator && ! $isAdmin) data-global-starfield @endif
  @class([
    'bg-canvas text-ink-primary min-h-dvh antialiased',
    'selection:bg-[#1D4ED8]/15 selection:text-[#0F172A]' => $isCustomer,
    'selection:bg-[#1A73FF]/25 selection:text-[#F3F4F6]' => $isOperator,
    'selection:bg-cyan-glow/30 selection:text-ink-primary' => ! $isCustomer && ! $isOperator,
  ])
>
  <a
    href="#main"
    class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:bg-surface-0 focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-cyan-glow focus:ring-2 focus:ring-cyan-glow"
  >
    {{ __('Skip to main content') }}
  </a>

  @if ($isCustomer)
    <div id="wrapper" class="@yield('cockpit-viewport') relative z-10 flex min-h-dvh w-full flex-col overflow-x-clip">
      <div id="content-wrapper" class="min-h-0 flex-1 flex flex-col min-w-0">
        <x-layout.customer-topnav :user="$currentUser" :page-title="$activePageTitle" :as-heading="$topbarHeading" />
        <div class="w-full shrink-0 px-3">
          <x-governance.announcements audience="CUSTOMER" />
        </div>

        <main id="main" class="min-h-0 flex-1 flex flex-col w-full min-w-0">
          <div @class([
            'flex-1 min-w-0 min-h-0',
            'px-3 py-3 flex flex-col gap-3' => $__env->hasSection('align-dashboard-content'),
            'px-3 py-3 space-y-3' => ! $__env->hasSection('align-dashboard-content'),
          ])>
            @if ($successMessage)
              <x-ui.alert type="success">{{ $successMessage }}</x-ui.alert>
            @endif
            @if (session('info'))
              <x-ui.alert type="info">{{ session('info') }}</x-ui.alert>
            @endif
            @if (session('error'))
              <x-ui.alert type="danger">{{ session('error') }}</x-ui.alert>
            @endif
            @if (session('warning'))
              <x-ui.alert type="warning">{{ session('warning') }}</x-ui.alert>
            @endif
            @if (isset($errors) && $errors->any() && ! $__env->hasSection('hide-layout-errors'))
              <x-ui.alert type="danger" :title="__('Please fix the highlighted fields:')">
                <ul class="list-disc pl-4 space-y-0.5 text-xs">
                  @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                  @endforeach
                </ul>
              </x-ui.alert>
            @endif

            @hasSection('content')
              @yield('content')
            @else
              {{ $slot ?? '' }}
            @endif
          </div>
        </main>
      </div>
    </div>
  @elseif ($isOperator)
    @php
      $operatorMainContent = trim($__env->hasSection('content') ? $__env->yieldContent('content') : (string) ($slot ?? ''));
      $hasMountedQrModal = str_contains($operatorMainContent, 'id="operatorQrScannerModal"');
      $operatorCountryCode = strtoupper((string) ($operatorProfile?->country_code ?? ''));
      $canRenderGlobalHandoverModal = (bool) ($operatorProfile?->is_on_duty)
          && $operatorCountryCode !== '';
      $globalDutyMetrics = $canRenderGlobalHandoverModal
          ? ($dutyMetrics ?? app(\App\Modules\Operator\Services\HubShiftHandoverService::class)->snapshotForCountry($operatorCountryCode))
          : [];
      $operatorViewportLock = $__env->hasSection('operator-viewport-lock');
    @endphp
    <div id="wrapper" @class([
      'relative z-10 flex w-full bg-[#06070A] overflow-x-clip',
      'min-h-dvh lg:h-dvh lg:overflow-hidden' => $operatorViewportLock,
      'min-h-dvh' => ! $operatorViewportLock,
    ])>
      <x-layout.operator-sidebar :is-country-operator="$isCountryOperator" :user="$currentUser" />

      <div id="content-wrapper" @class([
        'flex-1 flex flex-col min-w-0 bg-[#06070A]',
        'min-h-dvh lg:min-h-0 lg:h-full lg:overflow-hidden' => $operatorViewportLock,
        'min-h-dvh' => ! $operatorViewportLock,
      ])>
        <x-layout.operator-topbar :is-country-operator="$isCountryOperator" :user="$currentUser" :page-title="$activePageTitle" :as-heading="! preg_match('/<h1[\s>]/i', $operatorMainContent)" />
        <x-governance.announcements audience="OPERATOR" />

        <main id="main" @class([
          'flex-1 min-w-0 w-full bg-[#14161A] lg:rounded-tl-[24px] border-t border-l border-white/[0.06]',
          'px-3.5 py-3 sm:px-4 lg:px-5 lg:py-3.5 lg:min-h-0 lg:flex lg:flex-col lg:overflow-hidden' => $operatorViewportLock,
          'px-4 py-4 sm:px-5 sm:py-5 lg:px-6 lg:py-5' => ! $operatorViewportLock,
        ])>
          <div @class([
            'w-full min-w-0',
            'flex flex-col gap-3 lg:flex-1 lg:min-h-0' => $operatorViewportLock,
            'space-y-5' => ! $operatorViewportLock,
          ])>
            @if ($successMessage)
              <x-ui.alert type="success" class="shrink-0">{{ $successMessage }}</x-ui.alert>
            @endif
            @if (session('info'))
              <x-ui.alert type="info" class="shrink-0">{{ session('info') }}</x-ui.alert>
            @endif
            @if (session('error'))
              <x-ui.alert type="danger" class="shrink-0">{{ session('error') }}</x-ui.alert>
            @endif
            @if (session('warning'))
              <x-ui.alert type="warning" class="shrink-0">{{ session('warning') }}</x-ui.alert>
            @endif
            @if (isset($errors) && $errors->any() && ! $__env->hasSection('hide-layout-errors'))
              <x-ui.alert type="danger" :title="__('Please fix the highlighted fields:')" class="shrink-0">
                <ul class="list-disc pl-4 space-y-0.5 text-xs">
                  @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                  @endforeach
                </ul>
              </x-ui.alert>
            @endif

            @hasSection('spatial-canvas')
              <div class="w-full min-w-0">
                @yield('spatial-canvas')
              </div>
            @endif

            {!! $operatorMainContent !!}
          </div>
        </main>
      </div>
    </div>

    @if (! $hasMountedQrModal)
      @include('operator.partials.qr-scanner-modal')
    @endif

    @if ($canRenderGlobalHandoverModal)
      <x-ui.modal id="hubShiftHandoverModal" :title="__('Shift Handover')" :subtitle="$operatorCountryCode">
        <form method="POST" action="{{ route('operator.profile.duty') }}" class="grid gap-4">
          @csrf
          <input type="hidden" name="duty_target" value="off">
          <dl class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 text-sm">
            @foreach (['pending_legs_count' => __('Pending legs'), 'open_manifests_count' => __('Open manifests'), 'customs_hold_count' => __('Customs holds')] as $key => $label)
              <div class="rounded-xl border border-white/[0.08] bg-[#13161B] px-3 py-3">
                <dt class="text-xs text-[#A1A7B3]">{{ $label }}</dt>
                <dd class="mt-1 font-mono text-base font-semibold tabular-nums text-[#F3F4F6]">{{ $globalDutyMetrics[$key] ?? 0 }}</dd>
              </div>
            @endforeach
          </dl>
          <label class="grid gap-1.5 text-sm text-[#F3F4F6]">
            <span>{{ __('Handover notes') }}</span>
            <textarea name="handover_notes" class="fc-input" maxlength="3000" rows="4"></textarea>
          </label>
          <div class="flex justify-end">
            <x-ui.button type="submit" variant="danger">{{ __('Confirm Off Duty') }}</x-ui.button>
          </div>
        </form>
      </x-ui.modal>
    @endif
  @elseif ($isAdmin)
    @php
      $adminViewportLock = $__env->hasSection('admin-viewport-lock') || $__env->hasSection('cockpit-viewport');
    @endphp
    <div id="wrapper" @class([
      'relative flex w-full bg-[#02040A] overflow-x-clip',
      'min-h-dvh lg:h-dvh lg:overflow-hidden' => $adminViewportLock,
      'min-h-dvh' => ! $adminViewportLock,
    ])>
      <x-layout.admin-sidebar :user="$currentUser" />

      <div id="content-wrapper" @class([
        'flex-1 flex flex-col min-w-0 bg-[#02040A]',
        'min-h-dvh lg:min-h-0 lg:h-full lg:overflow-hidden' => $adminViewportLock,
        'min-h-dvh' => ! $adminViewportLock,
      ])>
        <x-layout.admin-topbar :user="$currentUser" :page-title="$activePageTitle" :as-heading="$topbarHeading" />
        <x-governance.announcements audience="ADMIN" />

        <main id="main" @class([
          'flex-1 min-w-0 w-full bg-[#050914] border-t border-l border-slate-400/15',
          'lg:min-h-0 lg:flex lg:flex-col lg:overflow-hidden' => $adminViewportLock && ! $__env->hasSection('spatial-mode'),
          'flex flex-col' => $__env->hasSection('spatial-mode'),
        ])>
          @hasSection('spatial-mode')
            <div class="relative flex-1 min-h-[calc(100dvh-4rem)]">
              <div class="absolute inset-0 z-0 pointer-events-none">
                <div class="sticky top-16 h-[calc(100dvh-4rem)] w-full pointer-events-auto">
                  @yield('spatial-canvas')
                </div>
              </div>

              <div class="relative z-10 pointer-events-none px-4 sm:px-6 lg:px-8 py-5 space-y-4">
                @if ($successMessage || session('info') || session('error') || session('warning') || (isset($errors) && $errors->any() && ! $__env->hasSection('hide-layout-errors')))
                  <div class="pointer-events-auto space-y-3">
                    @if ($successMessage)
                      <x-ui.alert type="success">{{ $successMessage }}</x-ui.alert>
                    @endif
                    @if (session('info'))
                      <x-ui.alert type="info">{{ session('info') }}</x-ui.alert>
                    @endif
                    @if (session('error'))
                      <x-ui.alert type="danger">{{ session('error') }}</x-ui.alert>
                    @endif
                    @if (session('warning'))
                      <x-ui.alert type="warning">{{ session('warning') }}</x-ui.alert>
                    @endif
                    @if (isset($errors) && $errors->any() && ! $__env->hasSection('hide-layout-errors'))
                      <x-ui.alert type="danger" :title="__('Please fix the highlighted fields:')">
                        <ul class="list-disc pl-4 space-y-0.5 text-xs">
                          @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                          @endforeach
                        </ul>
                      </x-ui.alert>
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
              'w-full min-w-0',
              'px-3.5 py-3 sm:px-4 lg:px-5 lg:py-3.5 flex flex-col gap-3 lg:flex-1 lg:min-h-0' => $adminViewportLock,
              'px-4 py-4 sm:px-5 sm:py-5 lg:px-6 lg:py-5 flex flex-col gap-3 flex-1 min-h-0' => ! $adminViewportLock && $__env->hasSection('align-dashboard-content'),
              'px-4 py-4 sm:px-5 sm:py-5 lg:px-6 lg:py-5 space-y-4' => ! $adminViewportLock && ! $__env->hasSection('align-dashboard-content'),
            ])>
              @if ($successMessage)
                <x-ui.alert type="success" class="shrink-0">{{ $successMessage }}</x-ui.alert>
              @endif
              @if (session('info'))
                <x-ui.alert type="info" class="shrink-0">{{ session('info') }}</x-ui.alert>
              @endif
              @if (session('error'))
                <x-ui.alert type="danger" class="shrink-0">{{ session('error') }}</x-ui.alert>
              @endif
              @if (session('warning'))
                <x-ui.alert type="warning" class="shrink-0">{{ session('warning') }}</x-ui.alert>
              @endif
              @if (isset($errors) && $errors->any() && ! $__env->hasSection('hide-layout-errors'))
                <x-ui.alert type="danger" :title="__('Please fix the highlighted fields:')" class="shrink-0">
                  <ul class="list-disc pl-4 space-y-0.5 text-xs">
                    @foreach ($errors->all() as $error)
                      <li>{{ $error }}</li>
                    @endforeach
                  </ul>
                </x-ui.alert>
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
  @else
    <div id="wrapper" class="relative z-10 flex min-h-dvh w-full overflow-x-clip">
      <x-layout.sidebar-nav :role="$currentRole" :is-country-operator="$isCountryOperator" />

      <div id="content-wrapper" class="@yield('cockpit-viewport') flex-1 flex flex-col min-w-0 min-h-dvh">
        <div id="content" class="min-h-0 flex-1 flex flex-col min-w-0">
          <x-layout.topbar :role="$currentRole" :is-country-operator="$isCountryOperator" :user="$currentUser" :page-title="$activePageTitle" :as-heading="$topbarHeading" />
          <x-governance.announcements :audience="strtoupper($currentRole)" />

          <main id="main" class="min-h-0 flex-1 flex flex-col min-w-0">
            @hasSection('spatial-mode')
              <div class="relative flex-1 min-h-[calc(100dvh-4rem)]">
                <div class="absolute inset-0 z-0 pointer-events-none">
                  <div class="sticky top-16 h-[calc(100dvh-4rem)] w-full pointer-events-auto">
                    @yield('spatial-canvas')
                  </div>
                </div>

                <div class="relative z-10 pointer-events-none px-4 sm:px-6 lg:px-8 py-5 space-y-4">
                  @if ($successMessage || session('info') || session('error') || session('warning') || (isset($errors) && $errors->any() && ! $__env->hasSection('hide-layout-errors')))
                    <div class="pointer-events-auto space-y-3">
                      @if ($successMessage)
                        <x-ui.alert type="success">{{ $successMessage }}</x-ui.alert>
                      @endif
                      @if (session('info'))
                        <x-ui.alert type="info">{{ session('info') }}</x-ui.alert>
                      @endif
                      @if (session('error'))
                        <x-ui.alert type="danger">{{ session('error') }}</x-ui.alert>
                      @endif
                      @if (session('warning'))
                        <x-ui.alert type="warning">{{ session('warning') }}</x-ui.alert>
                      @endif
                      @if (isset($errors) && $errors->any() && ! $__env->hasSection('hide-layout-errors'))
                        <x-ui.alert type="danger" :title="__('Please fix the highlighted fields:')">
                          <ul class="list-disc pl-4 space-y-0.5 text-xs">
                            @foreach ($errors->all() as $error)
                              <li>{{ $error }}</li>
                            @endforeach
                          </ul>
                        </x-ui.alert>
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
                'flex-1 min-w-0 min-h-0',
                'flex flex-col gap-3 p-3' => $__env->hasSection('align-dashboard-content'),
                'px-3 py-3 sm:py-4 space-y-4' => ! $__env->hasSection('align-dashboard-content'),
              ])>
                @if ($successMessage)
                  <x-ui.alert type="success">{{ $successMessage }}</x-ui.alert>
                @endif
                @if (session('info'))
                  <x-ui.alert type="info">{{ session('info') }}</x-ui.alert>
                @endif
                @if (session('error'))
                  <x-ui.alert type="danger">{{ session('error') }}</x-ui.alert>
                @endif
                @if (session('warning'))
                  <x-ui.alert type="warning">{{ session('warning') }}</x-ui.alert>
                @endif
                @if (isset($errors) && $errors->any() && ! $__env->hasSection('hide-layout-errors'))
                  <x-ui.alert type="danger" :title="__('Please fix the highlighted fields:')">
                    <ul class="list-disc pl-4 space-y-0.5 text-xs">
                      @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                      @endforeach
                    </ul>
                  </x-ui.alert>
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
  @endif
  @livewire('ai-chat-widget', ['role' => $currentRole, 'pageContext' => $pageContext ?? []])
  @if ($isCustomer && $currentUser)
    <x-governance.onboarding-tour :user="$currentUser" />
  @endif
  @livewireScripts
  @stack('scripts')
</body>
</html>
