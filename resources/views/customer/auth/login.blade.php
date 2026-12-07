@extends('layouts.auth')

@section('title', __('Customer Login | FastCargo Portal'))

@section('content')
<div class="w-full max-w-md mx-auto">
  <section class="rounded-2xl border border-[#DCE5F0] bg-white shadow-sm overflow-hidden">
    <div class="p-6 sm:p-8">
      <div class="flex items-center justify-between gap-3 pb-5 mb-6 border-b border-[#E2E8F0]">
        <div class="flex items-center gap-3 min-w-0">
          <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-[#BFDBFE] bg-[#EFF6FF] text-[#1D4ED8]">
            <x-icon name="ship" :size="20" />
          </span>
          <span class="font-display text-sm font-semibold tracking-tight text-[#0F172A] truncate">FastCargo</span>
        </div>
        <x-ui.badge tone="cyan" size="sm">{{ __('Customer Portal') }}</x-ui.badge>
      </div>

      <div class="mb-6">
        <h1 class="font-display text-xl sm:text-2xl font-semibold tracking-tight text-[#0F172A]">
          {{ __('FastCargo Customer Portal') }}
        </h1>
        <p class="mt-1.5 text-sm text-[#334155]">
          {{ __('Sign in to manage bookings, invoices, and cross-border shipment tracking.') }}
        </p>
      </div>

      @if(session('status'))
        <x-ui.alert type="success" :dismissible="false" class="mb-5">
          {{ session('status') }}
        </x-ui.alert>
      @endif

      @if($errors->any())
        <x-ui.alert type="danger" :dismissible="false" class="mb-5">
          <ul class="list-disc pl-4 space-y-1">
            @foreach($errors->all() as $err)
              <li>{{ $err }}</li>
            @endforeach
          </ul>
        </x-ui.alert>
      @endif

      <form action="{{ route('customer.login', [], false) }}" method="POST" class="space-y-4">
        @csrf
        <input type="hidden" name="browser_timezone" id="browserTimezone" value="">

        <x-ui.input
          id="email"
          name="email"
          type="email"
          :label="__('Email Address')"
          :value="old('email')"
          :placeholder="__('name@example.com')"
          autocomplete="username"
          required
          autofocus
        />

        <x-ui.login-password />

        <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
          <label for="rememberMe" class="inline-flex min-h-[44px] items-center gap-2.5 text-xs font-medium text-[#334155] cursor-pointer select-none">
            <input
              type="checkbox"
              name="remember"
              id="rememberMe"
              class="h-4 w-4 rounded border-[#7E90A6] bg-white text-[#1D4ED8] accent-[#1D4ED8] focus:ring-2 focus:ring-[#1D4ED8] focus:ring-offset-2 focus:ring-offset-white"
            >
            <span>{{ __('Remember Me') }}</span>
          </label>

          <a
            href="{{ route('customer.password.request', [], false) }}"
            class="inline-flex min-h-[44px] items-center px-1 text-xs font-semibold text-[#1D4ED8] hover:text-[#1E40AF] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1D4ED8] rounded-md"
          >
            {{ __('Forgot Password?') }}
          </a>
        </div>

        <x-ui.button type="submit" variant="primary" size="lg" class="w-full mt-2">
          {{ __('Sign In to Dashboard') }}
        </x-ui.button>
      </form>
    </div>

    <div class="border-t border-[#E2E8F0] bg-[#F8FAFC] px-6 py-4">
      <div class="flex flex-col items-center gap-1 text-center text-xs text-[#334155]">
        <div class="flex flex-wrap items-center justify-center gap-1">
          <span>{{ __('New to FastCargo?') }}</span>
          <a
            href="{{ route('customer.register', [], false) }}"
            class="inline-flex min-h-[44px] items-center px-1.5 font-semibold text-[#1D4ED8] hover:text-[#1E40AF] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1D4ED8] rounded-md"
          >
            {{ __('Register Here') }}
          </a>
        </div>
        <a
          href="{{ config('app.portal_urls.landing', 'http://fastcargo.local:8080') }}"
          class="inline-flex min-h-[44px] items-center gap-1.5 px-2 text-[#475569] hover:text-[#0F172A] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1D4ED8] rounded-md"
        >
          <span aria-hidden="true">&larr;</span>
          <span>{{ __('Back to FastCargo Home') }}</span>
        </a>
      </div>
    </div>
  </section>
</div>
@endsection

@push('scripts')
<script>
  try {
    const tz = Intl.DateTimeFormat().resolvedOptions().timeZone;
    if (tz) document.getElementById('browserTimezone').value = tz;
  } catch (e) {}
</script>
@endpush
