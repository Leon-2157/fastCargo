@extends('layouts.auth')

@section('title', __('Set New Password | FastCargo Customer Portal'))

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
        <x-ui.badge tone="cyan" size="sm">{{ __('Password Reset') }}</x-ui.badge>
      </div>

      <div class="mb-6">
        <h1 class="font-display text-xl sm:text-2xl font-semibold tracking-tight text-[#0F172A]">
          {{ __('Set New Password') }}
        </h1>
        <p class="mt-1.5 text-sm text-[#334155]">
          {{ __('Establish new login credentials for your customer account.') }}
        </p>
      </div>

      @if($errors->any())
        <x-ui.alert type="danger" :dismissible="false" class="mb-5">
          <ul class="list-disc pl-4 space-y-1">
            @foreach($errors->all() as $err)
              <li>{{ $err }}</li>
            @endforeach
          </ul>
        </x-ui.alert>
      @endif

      <form action="{{ route('customer.password.update', [], false) }}" method="POST" class="space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        @php($isEmailLocked = filled($email))
        <x-ui.input
          id="email"
          name="email"
          type="email"
          :label="__('Account Email')"
          :value="old('email', $email)"
          autocomplete="email"
          :readonly="$isEmailLocked"
          required
          :class="$isEmailLocked ? 'bg-[#F8FAFC] text-[#475569] cursor-not-allowed' : ''"
        />

        <x-ui.input
          id="password"
          name="password"
          type="password"
          :label="__('New Password')"
          :placeholder="__('Minimum 8 characters')"
          :hint="__('Use at least 8 characters with letters and numbers.')"
          autocomplete="new-password"
          required
          autofocus
        />

        <x-ui.input
          id="password_confirmation"
          name="password_confirmation"
          type="password"
          :label="__('Confirm New Password')"
          :placeholder="__('Re-enter password')"
          autocomplete="new-password"
          required
        />

        <x-ui.button type="submit" variant="primary" size="lg" icon="check" class="w-full">
          {{ __('Update Password & Sign In') }}
        </x-ui.button>
      </form>
    </div>

    <div class="border-t border-[#E2E8F0] bg-[#F8FAFC] px-6 py-4 text-center">
      <a
        href="{{ route('customer.login', [], false) }}"
        class="inline-flex min-h-[44px] items-center px-2 text-xs font-semibold text-[#1D4ED8] hover:text-[#1E40AF] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1D4ED8] rounded-md"
      >
        {{ __('Return to Sign In') }}
      </a>
    </div>
  </section>
</div>
@endsection
