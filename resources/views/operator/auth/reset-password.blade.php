@extends('layouts.auth')

@section('title', __('Set New Password | FastCargo Operator Terminal'))

@section('content')
<div class="w-full max-w-md mx-auto">
  <section class="rounded-3xl border border-white/[0.08] bg-[#0D0F13] shadow-[0_24px_60px_-15px_rgba(0,0,0,0.85)] overflow-hidden">
    <div class="p-6 sm:p-8">
      <div class="flex items-center justify-center gap-2.5 mb-5">
        <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-white/[0.10] bg-[#15181E] text-[#A1A7B3]">
          <x-icon name="shield" :size="17" />
        </span>
        <span class="inline-flex items-center rounded-md border border-white/[0.08] bg-[#15181E] px-2.5 py-1 text-[11px] font-mono font-semibold uppercase tracking-[0.14em] text-[#A1A7B3]">
          {{ __('Terminal Key Rotation') }}
        </span>
      </div>

      <div class="text-center mb-5">
        <h1 class="font-display text-2xl font-bold tracking-tight text-[#F3F4F6]">
          {{ __('Set Operator Password') }}
        </h1>
        <p class="mt-2 text-sm text-[#A1A7B3] leading-relaxed">
          {{ __('Update credentials for FastCargo Terminal Operations.') }}
        </p>
      </div>

      <div role="status" class="mb-6 flex items-center justify-center gap-2 rounded-xl border border-[#F59E0B]/30 bg-[#F59E0B]/[0.08] px-3.5 py-2.5 text-xs font-medium text-[#FCD34D]">
        <x-icon name="shield" :size="15" class="shrink-0 text-[#F59E0B]" />
        <span>{{ __('Access monitored via WireGuard / VPN network signature.') }}</span>
      </div>

      @if($errors->any())
        <div role="alert" class="mb-5 flex items-start gap-2.5 rounded-xl border border-[#EF4444]/35 bg-[#EF4444]/10 px-4 py-3 text-sm text-[#FCA5A5]">
          <x-icon name="alert" :size="17" class="mt-0.5 shrink-0 text-[#EF4444]" />
          <ul class="min-w-0 flex-1 list-disc pl-4 space-y-1">
            @foreach($errors->all() as $err)
              <li>{{ $err }}</li>
            @endforeach
          </ul>
        </div>
      @endif

      <form action="{{ route('operator.password.update', [], false) }}" method="POST" class="space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        @php($isEmailLocked = filled($email))
        <div class="min-w-0">
          <label for="email" class="block text-xs font-medium text-[#A1A7B3] mb-1.5">
            {{ __('Operator Identifier Email') }} <span class="text-[#EF4444]" aria-hidden="true">*</span>
          </label>
          <input
            id="email"
            name="email"
            type="email"
            value="{{ old('email', $email) }}"
            autocomplete="email"
            @if ($isEmailLocked) readonly @endif
            required
            class="{{ $isEmailLocked ? 'w-full min-h-[46px] rounded-xl border border-white/[0.06] bg-[#13161B] px-3.5 py-2.5 text-sm text-[#A1A7B3] cursor-not-allowed opacity-85' : 'w-full min-h-[46px] rounded-xl border border-white/[0.08] bg-[#15181E] px-3.5 py-2.5 text-sm text-[#F3F4F6] placeholder:text-[#7C8494] transition focus:outline-none focus:border-[#1A73FF] focus:ring-2 focus:ring-[#1A73FF]/30' }}"
          >
        </div>

        <div class="min-w-0">
          <label for="password" class="block text-xs font-medium text-[#A1A7B3] mb-1.5">
            {{ __('New Password') }} <span class="text-[#EF4444]" aria-hidden="true">*</span>
          </label>
          <input
            id="password"
            name="password"
            type="password"
            placeholder="{{ __('Minimum 8 characters') }}"
            autocomplete="new-password"
            aria-describedby="password-hint"
            required
            autofocus
            class="w-full min-h-[46px] rounded-xl border border-white/[0.08] bg-[#15181E] px-3.5 py-2.5 text-sm text-[#F3F4F6] placeholder:text-[#7C8494] transition focus:outline-none focus:border-[#1A73FF] focus:ring-2 focus:ring-[#1A73FF]/30"
          >
          <p id="password-hint" class="mt-1.5 text-xs text-[#7C8494]">
            {{ __('Use at least 8 characters with letters and numbers.') }}
          </p>
        </div>

        <div class="min-w-0">
          <label for="password_confirmation" class="block text-xs font-medium text-[#A1A7B3] mb-1.5">
            {{ __('Confirm New Password') }} <span class="text-[#EF4444]" aria-hidden="true">*</span>
          </label>
          <input
            id="password_confirmation"
            name="password_confirmation"
            type="password"
            placeholder="{{ __('Re-enter password') }}"
            autocomplete="new-password"
            required
            class="w-full min-h-[46px] rounded-xl border border-white/[0.08] bg-[#15181E] px-3.5 py-2.5 text-sm text-[#F3F4F6] placeholder:text-[#7C8494] transition focus:outline-none focus:border-[#1A73FF] focus:ring-2 focus:ring-[#1A73FF]/30"
          >
        </div>

        <button
          type="submit"
          class="w-full min-h-[48px] mt-1 inline-flex items-center justify-center gap-2 rounded-full bg-[#1A73FF] hover:bg-[#1461DB] px-5 py-3 text-sm font-semibold text-white shadow-[0_8px_24px_-6px_rgba(26,115,255,0.65)] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF] focus-visible:ring-offset-2 focus-visible:ring-offset-[#0D0F13] cursor-pointer"
        >
          <x-icon name="check" :size="18" />
          <span>{{ __('Update Credentials & Continue') }}</span>
        </button>
      </form>
    </div>

    <div class="border-t border-white/[0.06] bg-[#0B0D10]/70 px-6 py-4">
      <div class="text-center">
        <a
          href="{{ route('operator.login', [], false) }}"
          class="inline-flex min-h-[44px] items-center px-2 text-xs font-semibold text-[#1A73FF] hover:text-[#3B82F6] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF] rounded-md"
        >
          {{ __('Return to Terminal Login') }}
        </a>
      </div>
    </div>
  </section>
</div>
@endsection
