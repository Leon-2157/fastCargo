@extends('layouts.auth')

@section('title', __('Reset Password | FastCargo Customer Portal'))

@section('content')
<div class="w-full max-w-md mx-auto">
  <section class="rounded-2xl border border-[#DCE5F0] bg-white shadow-sm overflow-hidden">
    <div class="p-6 sm:p-8">
      <div class="flex items-center justify-between gap-3 pb-5 mb-6 border-b border-[#E2E8F0]">
        <div class="flex items-center gap-3 min-w-0">
          <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-[#BFDBFE] bg-[#EFF6FF] text-[#1D4ED8]">
            <x-icon name="shield" :size="20" />
          </span>
          <span class="font-display text-sm font-semibold tracking-tight text-[#0F172A] truncate">FastCargo</span>
        </div>
        <x-ui.badge tone="cyan" size="sm">{{ __('Password Recovery') }}</x-ui.badge>
      </div>

      <div class="mb-6">
        <h1 class="font-display text-xl sm:text-2xl font-semibold tracking-tight text-[#0F172A]">
          {{ __('Customer Password Recovery') }}
        </h1>
        <p class="mt-1.5 text-sm text-[#334155]">
          {{ __('Enter your registered email address and choose where to receive the reset link.') }}
        </p>
      </div>

      @if(session('status'))
        <x-ui.alert type="info" :dismissible="false" class="mb-5">
          {{ session('status') }}
        </x-ui.alert>
      @endif

      <form action="{{ route('customer.password.email', [], false) }}" method="POST" class="space-y-4">
        @csrf

        <x-ui.input
          id="email"
          name="email"
          type="email"
          :label="__('Registered Email Address')"
          :value="old('email')"
          :error="$errors->first('email')"
          :placeholder="__('name@example.com')"
          autocomplete="email"
          required
          autofocus
        />

        <x-ui.recovery-channel />

        <x-ui.button type="submit" variant="primary" size="lg" icon="send" class="w-full">
          {{ __('Send Password Reset Link') }}
        </x-ui.button>
      </form>
    </div>

    <div class="border-t border-[#E2E8F0] bg-[#F8FAFC] px-6 py-4">
      <div class="flex flex-wrap items-center justify-center gap-1 text-xs text-[#334155]">
        <span>{{ __('Remember your credentials?') }}</span>
        <a
          href="{{ route('customer.login', [], false) }}"
          class="inline-flex min-h-[44px] items-center px-1.5 font-semibold text-[#1D4ED8] hover:text-[#1E40AF] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1D4ED8] rounded-md"
        >
          {{ __('Back to Sign In') }}
        </a>
      </div>
    </div>
  </section>
</div>
@endsection
