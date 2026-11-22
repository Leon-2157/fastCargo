@extends('layouts.auth')

@section('title', 'Enter 2FA Reset Code | FastCargo')

@section('content')
@php
  $guardTone = match ($guard ?? 'customer') {
      'admin' => 'crimson',
      'operator' => 'amber',
      default => 'cyan',
  };
@endphp
<div class="w-full max-w-md mx-auto">
  <x-ui.card padding="p-6 sm:p-8">
    <div class="flex items-center justify-between gap-3 pb-5 mb-6 border-b border-border-subtle">
      <div class="flex items-center gap-3 min-w-0">
        <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-cyan-glow/35 bg-cyan-glow/10 text-cyan-glow">
          <x-icon name="shield" :size="20" />
        </span>
        <span class="font-display text-sm font-semibold tracking-tight text-ink-primary truncate">FastCargo</span>
      </div>
      <x-ui.badge :tone="$guardTone" dot size="sm">{{ strtoupper((string) $guard) }} Reset OTP</x-ui.badge>
    </div>

    <div class="mb-6 text-center">
      <h1 class="font-display text-xl sm:text-2xl font-semibold tracking-tight text-ink-primary">
        Enter Verification Code
      </h1>
      <p class="mt-1.5 text-sm text-ink-secondary leading-relaxed">
        We sent a 6-digit verification code to your
        <strong class="font-semibold text-ink-primary break-all">{{ $channel === 'WHATSAPP' ? 'WhatsApp ('.$user->phone.')' : 'Email ('.$user->email.')' }}</strong>.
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

    @if(session('success'))
      <x-ui.alert type="success" :dismissible="false" class="mb-5">
        {{ session('success') }}
      </x-ui.alert>
    @endif

    <form action="{{ $verifyRoute }}" method="POST" class="space-y-5">
      @csrf
      <div>
        <label for="code" class="fc-label text-center">6-Digit Verification Code</label>
        <input
          type="text"
          id="code"
          name="code"
          inputmode="numeric"
          pattern="[0-9]{6}"
          maxlength="6"
          autocomplete="one-time-code"
          placeholder="000000"
          autofocus
          required
          class="w-full min-h-[56px] rounded-xl border border-border-strong bg-canvas/90 px-4 py-3 text-center font-mono tabular-nums text-2xl sm:text-3xl font-semibold tracking-[0.45em] text-ink-primary placeholder:text-ink-muted/40 transition focus:border-cyan-glow focus:outline-none focus:ring-2 focus:ring-cyan-glow/25"
        >
        <p class="mt-2 text-center text-xs text-ink-muted">
          Code expires in 10 minutes.
        </p>
      </div>

      <x-ui.button type="submit" variant="primary" size="lg" icon="check" class="w-full">
        Verify &amp; Reset 2FA
      </x-ui.button>
    </form>

    <x-slot:footer>
      <div class="text-center">
        <a
          href="{{ $resendRoute }}"
          class="inline-flex min-h-[44px] items-center px-2 text-xs font-semibold text-ink-secondary hover:text-cyan-glow transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow rounded-md"
        >
          Didn't receive code? Change method or resend
        </a>
      </div>
    </x-slot:footer>
  </x-ui.card>
</div>
@endsection
