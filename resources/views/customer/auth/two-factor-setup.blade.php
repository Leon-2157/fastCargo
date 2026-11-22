@extends('layouts.auth')

@section('title', $pageTitle ?? 'Setup 2-Factor Authentication | FastCargo')

@section('content')
<div class="w-full max-w-md mx-auto">
  <x-ui.card padding="p-6 sm:p-8">
    <div class="flex items-center justify-between gap-3 pb-5 mb-6 border-b border-border-subtle">
      <div class="flex items-center gap-3 min-w-0">
        <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-cyan-glow/35 bg-cyan-glow/10 text-cyan-glow">
          <x-icon name="shield" :size="20" />
        </span>
        <span class="font-display text-sm font-semibold tracking-tight text-ink-primary truncate">FastCargo</span>
      </div>
      <x-ui.badge tone="emerald" dot size="sm">TOTP Enrollment</x-ui.badge>
    </div>

    <div class="mb-6 text-center">
      <h1 class="font-display text-xl sm:text-2xl font-semibold tracking-tight text-ink-primary">
        {{ $heading ?? 'Set Up 2-Factor Security' }}
      </h1>
      <p class="mt-1.5 text-sm text-ink-secondary">
        Scan this QR code with Google Authenticator, Aegis, or Authy to bind your hardware or mobile token.
      </p>
    </div>

    @if(session('success'))
      <x-ui.alert type="success" :dismissible="false" class="mb-4">
        {{ session('success') }}
      </x-ui.alert>
    @endif

    @if(session('error'))
      <x-ui.alert type="warning" :dismissible="false" class="mb-4">
        {{ session('error') }}
      </x-ui.alert>
    @endif

    @if($errors->any())
      <x-ui.alert type="danger" :dismissible="false" class="mb-4">
        <ul class="list-disc pl-4 space-y-1">
          @foreach($errors->all() as $err)
            <li>{{ $err }}</li>
          @endforeach
        </ul>
      </x-ui.alert>
    @endif

    <div class="my-5 flex flex-col items-center gap-4">
      <div class="bg-white p-3 rounded-xl inline-block border-2 border-cyan-glow/50 shadow-glow-cyan">
        {!! $qrCodeSvg !!}
      </div>

      <div class="w-full rounded-xl border border-border-subtle bg-surface-0/80 px-3.5 py-2.5 flex items-center justify-between gap-3">
        <div class="min-w-0">
          <p class="text-[11px] font-semibold uppercase tracking-wider text-ink-muted">Secret Key</p>
          <p class="mt-0.5 font-mono text-xs sm:text-sm font-semibold text-ink-primary break-all">{{ $secretKey }}</p>
        </div>
        <button
          type="button"
          data-fc-copy
          data-copy-value="{{ $secretKey }}"
          data-copy-label-target="#secretCopyLabel"
          data-copied-text="Copied"
          class="inline-flex min-h-[44px] min-w-[44px] shrink-0 items-center justify-center rounded-lg border border-border-hairline bg-surface-2 px-3 text-xs font-semibold text-cyan-glow hover:border-border-strong hover:text-ink-primary transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
        >
          <span id="secretCopyLabel">Copy</span>
        </button>
      </div>
    </div>

    <form action="{{ $enableRoute ?? route('customer.2fa.enable', [], false) }}" method="POST" class="space-y-4">
      @csrf
      <input type="hidden" name="secret" value="{{ $secretKey }}">

      <div>
        <label for="code" class="fc-label text-center">Enter 6-Digit Authenticator Code</label>
        <input
          type="text"
          id="code"
          name="code"
          inputmode="numeric"
          pattern="[0-9]{6}"
          maxlength="6"
          autocomplete="one-time-code"
          placeholder="123456"
          autofocus
          required
          class="w-full min-h-[56px] rounded-xl border border-border-strong bg-canvas/90 px-4 py-3 text-center font-mono tabular-nums text-2xl sm:text-3xl font-semibold tracking-[0.45em] text-ink-primary placeholder:text-ink-muted/40 transition focus:border-cyan-glow focus:outline-none focus:ring-2 focus:ring-cyan-glow/25"
        >
      </div>

      <x-ui.button type="submit" variant="primary" size="lg" icon="check" class="w-full">
        Verify &amp; Activate 2FA
      </x-ui.button>
    </form>
  </x-ui.card>
</div>
@endsection
