@extends('layouts.auth')

@section('title', 'Reset Two-Factor Authentication | FastCargo')

@section('content')
@php
  $hasPhone = !empty(trim((string) $user->phone));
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
        <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-amber-glow/35 bg-amber-glow/10 text-amber-glow">
          <x-icon name="shield" :size="20" />
        </span>
        <span class="font-display text-sm font-semibold tracking-tight text-ink-primary truncate">FastCargo</span>
      </div>
      <x-ui.badge :tone="$guardTone" dot size="sm">{{ strtoupper((string) $guard) }} Recovery</x-ui.badge>
    </div>

    <div class="mb-6">
      <h1 class="font-display text-xl sm:text-2xl font-semibold tracking-tight text-ink-primary">
        Reset Two-Factor Security
      </h1>
      <p class="mt-1.5 text-sm text-ink-secondary">
        Lost your phone or authenticator app? Choose a verification channel to receive a 6-digit reset code.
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

    <form action="{{ $sendRoute }}" method="POST" class="space-y-4">
      @csrf
      <fieldset class="space-y-2.5">
        <legend class="fc-label">Select Delivery Channel</legend>

        <label
          for="channel_email"
          class="flex items-center gap-3.5 min-h-[60px] rounded-xl border border-border-subtle bg-surface-0/75 p-3.5 cursor-pointer transition hover:border-border-strong has-[:checked]:border-cyan-glow has-[:checked]:bg-cyan-glow/10"
        >
          <input
            type="radio"
            name="channel"
            id="channel_email"
            value="EMAIL"
            {{ old('channel', 'EMAIL') === 'EMAIL' ? 'checked' : '' }}
            class="h-4 w-4 shrink-0 border-border-strong bg-canvas text-cyan-glow focus:ring-2 focus:ring-cyan-glow focus:ring-offset-2 focus:ring-offset-canvas"
          >
          <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-cyan-glow/30 bg-cyan-glow/10 text-cyan-glow">
            <i class="fas fa-envelope" aria-hidden="true"></i>
          </span>
          <span class="min-w-0 flex-1">
            <span class="block text-sm font-semibold text-ink-primary">Email Verification</span>
            <span class="block font-mono text-xs text-ink-secondary truncate">{{ $user->email }}</span>
          </span>
        </label>

        <label
          for="channel_wa"
          class="flex items-center gap-3.5 min-h-[60px] rounded-xl border border-border-subtle bg-surface-0/75 p-3.5 transition {{ $hasPhone ? 'cursor-pointer hover:border-border-strong has-[:checked]:border-emerald-glow has-[:checked]:bg-emerald-glow/10' : 'opacity-50 cursor-not-allowed' }}"
        >
          <input
            type="radio"
            name="channel"
            id="channel_wa"
            value="WHATSAPP"
            {{ old('channel') === 'WHATSAPP' && $hasPhone ? 'checked' : '' }}
            {{ !$hasPhone ? 'disabled' : '' }}
            class="h-4 w-4 shrink-0 border-border-strong bg-canvas text-emerald-glow focus:ring-2 focus:ring-emerald-glow focus:ring-offset-2 focus:ring-offset-canvas"
          >
          <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-emerald-glow/30 bg-emerald-glow/10 text-emerald-glow">
            <i class="fab fa-whatsapp" aria-hidden="true"></i>
          </span>
          <span class="min-w-0 flex-1">
            <span class="block text-sm font-semibold text-ink-primary">WhatsApp Instant OTP</span>
            <span class="block font-mono text-xs text-ink-secondary truncate">
              {{ $hasPhone ? $user->phone : 'No mobile phone registered' }}
            </span>
          </span>
        </label>
      </fieldset>

      <x-ui.button type="submit" variant="primary" size="lg" icon="send" class="w-full mt-2">
        Send 6-Digit Reset Code
      </x-ui.button>
    </form>

    <x-slot:footer>
      <div class="text-center">
        <a
          href="{{ $challengeRoute }}"
          class="inline-flex min-h-[44px] items-center gap-1.5 px-2 text-xs font-semibold text-ink-secondary hover:text-cyan-glow transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow rounded-md"
        >
          <span aria-hidden="true">&larr;</span>
          <span>Back to Authenticator Challenge</span>
        </a>
      </div>
    </x-slot:footer>
  </x-ui.card>
</div>
@endsection
