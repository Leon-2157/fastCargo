@extends('layouts.auth')

@section('title', __('Reset Password | FastCargo Operator Terminal'))

@section('content')
<div class="w-full max-w-md mx-auto">
  <section class="rounded-3xl border border-white/[0.08] bg-[#0D0F13] shadow-[0_24px_60px_-15px_rgba(0,0,0,0.85)] overflow-hidden">
    <div class="p-6 sm:p-8">
      <div class="flex items-center justify-center gap-2.5 mb-5">
        <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-white/[0.10] bg-[#15181E] text-[#A1A7B3]">
          <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <polyline points="4 17 10 11 4 5"/>
            <line x1="12" x2="20" y1="19" y2="19"/>
          </svg>
        </span>
        <span class="inline-flex items-center rounded-md border border-white/[0.08] bg-[#15181E] px-2.5 py-1 text-[11px] font-mono font-semibold uppercase tracking-[0.14em] text-[#A1A7B3]">
          {{ __('Terminal Recovery') }}
        </span>
      </div>

      <div class="text-center mb-5">
        <h1 class="font-display text-2xl font-bold tracking-tight text-[#F3F4F6]">
          {{ __('Operator Password Recovery') }}
        </h1>
        <p class="mt-2 text-sm text-[#A1A7B3] leading-relaxed">
          {{ __('Enter your registered email address or station username and choose where to receive the reset link.') }}
        </p>
      </div>

      <div role="status" class="mb-6 flex items-center justify-center gap-2 rounded-xl border border-[#F59E0B]/30 bg-[#F59E0B]/[0.08] px-3.5 py-2.5 text-xs font-medium text-[#FCD34D]">
        <x-icon name="shield" :size="15" class="shrink-0 text-[#F59E0B]" />
        <span>{{ __('Access monitored via WireGuard / VPN network signature.') }}</span>
      </div>

      @if(session('status'))
        <div role="status" class="mb-5 flex items-start gap-2.5 rounded-xl border border-[#1A73FF]/35 bg-[#1A73FF]/10 px-4 py-3 text-sm text-[#93C5FD]">
          <x-icon name="info" :size="17" class="mt-0.5 shrink-0 text-[#1A73FF]" />
          <div class="min-w-0 flex-1 break-words">{{ session('status') }}</div>
        </div>
      @endif

      <form action="{{ route('operator.password.email', [], false) }}" method="POST" class="space-y-4">
        @csrf

        <div class="min-w-0">
          <label for="email" class="block text-xs font-medium text-[#A1A7B3] mb-1.5">
            {{ __('Email or Station Username') }} <span class="text-[#EF4444]" aria-hidden="true">*</span>
          </label>
          <input
            id="email"
            name="email"
            type="text"
            value="{{ old('email') }}"
            placeholder="{{ __('operator.id@fastcargo.com or station username') }}"
            autocomplete="username"
            required
            autofocus
            @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
            class="w-full min-h-[46px] rounded-xl border {{ $errors->has('email') ? 'border-[#EF4444]' : 'border-white/[0.08]' }} bg-[#15181E] px-3.5 py-2.5 text-sm text-[#F3F4F6] placeholder:text-[#7C8494] transition focus:outline-none focus:border-[#1A73FF] focus:ring-2 focus:ring-[#1A73FF]/30"
          >
          @error('email')
            <p id="email-error" role="alert" class="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-[#FCA5A5]">
              <x-icon name="alert" :size="14" class="text-[#EF4444]" />
              <span>{{ $message }}</span>
            </p>
          @enderror
        </div>

        <fieldset class="min-w-0">
          <legend class="block text-xs font-medium text-[#A1A7B3] mb-1.5">{{ __('Delivery method') }}</legend>
          <div class="grid gap-2.5 min-[360px]:grid-cols-2">
            @foreach (['EMAIL' => __('Email'), 'WHATSAPP' => 'WhatsApp'] as $value => $label)
              <label class="flex min-h-[46px] cursor-pointer items-center gap-2.5 rounded-xl border border-white/[0.08] bg-[#15181E] px-3.5 py-2.5 text-sm font-medium text-[#F3F4F6] transition hover:border-white/20 has-checked:border-[#1A73FF] has-checked:bg-[#1A73FF]/15 focus-within:outline-none focus-within:ring-2 focus-within:ring-[#1A73FF]/40">
                <input
                  type="radio"
                  name="channel"
                  value="{{ $value }}"
                  @checked($value === (old('channel') === 'WHATSAPP' ? 'WHATSAPP' : 'EMAIL'))
                  class="size-4 shrink-0 accent-[#1A73FF]"
                  required
                >
                <span>{{ $label }}</span>
              </label>
            @endforeach
          </div>
          @error('channel')
            <p role="alert" class="mt-1.5 text-xs font-medium text-[#FCA5A5]">{{ $message }}</p>
          @enderror
        </fieldset>

        <button
          type="submit"
          class="w-full min-h-[48px] mt-1 inline-flex items-center justify-center gap-2 rounded-full bg-[#1A73FF] hover:bg-[#1461DB] px-5 py-3 text-sm font-semibold text-white shadow-[0_8px_24px_-6px_rgba(26,115,255,0.65)] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF] focus-visible:ring-offset-2 focus-visible:ring-offset-[#0D0F13] cursor-pointer"
        >
          <x-icon name="send" :size="17" />
          <span>{{ __('Send Password Reset Link') }}</span>
        </button>
      </form>
    </div>

    <div class="border-t border-white/[0.06] bg-[#0B0D10]/70 px-6 py-4">
      <div class="flex flex-wrap items-center justify-center gap-1 text-xs text-[#A1A7B3]">
        <span>{{ __('Remember terminal credentials?') }}</span>
        <a
          href="{{ route('operator.login', [], false) }}"
          class="inline-flex min-h-[44px] items-center px-1.5 font-semibold text-[#1A73FF] hover:text-[#3B82F6] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF] rounded-md"
        >
          {{ __('Back to Terminal Login') }}
        </a>
      </div>
    </div>
  </section>
</div>
@endsection
