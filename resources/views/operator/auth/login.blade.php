@extends('layouts.auth')

@section('title', __('Operator Terminal Login | FastCargo Enterprise'))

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
          {{ __('Operator Terminal') }}
        </span>
      </div>

      <div class="text-center mb-5">
        <h1 class="font-display text-2xl sm:text-[26px] font-bold tracking-tight text-[#F3F4F6]">
          {{ __('Operator Hub Gateway') }}
        </h1>
        <p class="mt-2 text-sm text-[#A1A7B3] leading-relaxed">
          {{ __('Sign in to manage station dispatches, handovers, and live fleet telemetry.') }}
        </p>
      </div>

      <div role="status" class="mb-6 flex items-center justify-center gap-2 rounded-xl border border-[#F59E0B]/30 bg-[#F59E0B]/[0.08] px-3.5 py-2.5 text-xs font-medium text-[#FCD34D]">
        <x-icon name="shield" :size="15" class="shrink-0 text-[#F59E0B]" />
        <span>{{ __('Access monitored via WireGuard / VPN network signature.') }}</span>
      </div>

      @if(session('status'))
        <div role="status" class="mb-5 flex items-start gap-2.5 rounded-xl border border-[#22C55E]/30 bg-[#22C55E]/10 px-4 py-3 text-sm text-[#86EFAC]">
          <x-icon name="check" :size="17" class="mt-0.5 shrink-0 text-[#22C55E]" />
          <div class="min-w-0 flex-1 break-words">{{ session('status') }}</div>
        </div>
      @endif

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

      <form action="{{ route('operator.login', [], false) }}" method="POST" class="space-y-4">
        @csrf

        <div class="min-w-0">
          <label for="email" class="block text-xs font-medium text-[#A1A7B3] mb-1.5">
            {{ __('Station Email or Username') }} <span class="text-[#EF4444]" aria-hidden="true">*</span>
          </label>
          <input
            id="email"
            name="email"
            type="text"
            value="{{ old('email') }}"
            placeholder="{{ __('operator.id@fastcargo.com or station username (on_id)') }}"
            autocomplete="username"
            required
            autofocus
            class="w-full min-h-[46px] rounded-xl border border-white/[0.08] bg-[#15181E] px-3.5 py-2.5 text-sm text-[#F3F4F6] placeholder:text-[#7C8494] transition focus:outline-none focus:border-[#1A73FF] focus:ring-2 focus:ring-[#1A73FF]/30"
          >
        </div>

        <div class="min-w-0">
          <label for="password" class="block text-xs font-medium text-[#A1A7B3] mb-1.5">
            {{ __('Password') }} <span class="text-[#EF4444]" aria-hidden="true">*</span>
          </label>
          <div class="relative">
            <input
              id="password"
              name="password"
              type="password"
              placeholder="{{ __('Enter your password') }}"
              autocomplete="current-password"
              required
              class="w-full min-h-[46px] rounded-xl border border-white/[0.08] bg-[#15181E] pl-3.5 pr-28 py-2.5 text-sm text-[#F3F4F6] placeholder:text-[#7C8494] transition focus:outline-none focus:border-[#1A73FF] focus:ring-2 focus:ring-[#1A73FF]/30"
            >
            <button
              type="button"
              aria-controls="password"
              aria-pressed="false"
              data-password-visibility
              hidden
              class="absolute right-1.5 top-1/2 -translate-y-1/2 inline-flex min-h-[36px] items-center justify-center rounded-lg px-2.5 text-xs font-medium text-[#A1A7B3] hover:text-[#F3F4F6] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF] cursor-pointer"
            >
              {{ __('Show') }}
            </button>
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 pt-0.5">
          <label for="rememberMe" class="inline-flex min-h-[44px] items-center gap-2.5 text-xs font-medium text-[#A1A7B3] cursor-pointer select-none">
            <input
              type="checkbox"
              name="remember"
              id="rememberMe"
              class="h-4 w-4 rounded border-white/20 bg-[#15181E] text-[#1A73FF] accent-[#1A73FF] focus:ring-2 focus:ring-[#1A73FF] focus:ring-offset-2 focus:ring-offset-[#0D0F13]"
            >
            <span>{{ __('Remember terminal') }}</span>
          </label>

          <a
            href="{{ route('operator.password.request', [], false) }}"
            class="inline-flex min-h-[44px] items-center px-1 text-xs font-semibold text-[#1A73FF] hover:text-[#3B82F6] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF] rounded-md"
          >
            {{ __('Forgot password?') }}
          </a>
        </div>

        <button
          type="submit"
          class="w-full min-h-[48px] mt-1 inline-flex items-center justify-center rounded-full bg-[#1A73FF] hover:bg-[#1461DB] px-5 py-3 text-sm font-semibold text-white shadow-[0_8px_24px_-6px_rgba(26,115,255,0.65)] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF] focus-visible:ring-offset-2 focus-visible:ring-offset-[#0D0F13] cursor-pointer"
        >
          {{ __('Authenticate Operator') }}
        </button>
      </form>
    </div>

    <div class="border-t border-white/[0.06] bg-[#0B0D10]/70 px-6 py-4">
      <p class="text-center text-xs text-[#7C8494] leading-relaxed">
        {{ __('Invitation-only registration. Use the activation link from your administrator.') }}
      </p>
    </div>
  </section>
</div>
@endsection

@push('scripts')
<script>
  document.querySelectorAll('[data-password-visibility]').forEach((button) => {
    const input = document.getElementById(button.getAttribute('aria-controls'));
    if (!input) return;

    button.addEventListener('click', () => {
      const reveal = input.type === 'password';
      input.type = reveal ? 'text' : 'password';
      button.setAttribute('aria-pressed', reveal ? 'true' : 'false');
      button.textContent = reveal ? @js(__('Hide')) : @js(__('Show'));
    });
    button.hidden = false;
  });
</script>
@endpush
