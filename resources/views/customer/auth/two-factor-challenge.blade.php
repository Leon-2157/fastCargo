@extends('layouts.auth')

@section('title', '2-Factor Verification | FastCargo')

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
      <x-ui.badge tone="cyan" dot size="sm">2FA Vault</x-ui.badge>
    </div>

    <div class="mb-6 text-center">
      <h1 class="font-display text-xl sm:text-2xl font-semibold tracking-tight text-ink-primary">
        Two-Factor Authentication
      </h1>
      <p class="mt-1.5 text-sm text-ink-secondary">
        Enter the 6-digit verification code from your authenticator app.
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

    <form action="{{ route('customer.2fa.verify', [], false) }}" method="POST" class="space-y-5">
      @csrf
      <div>
        <label for="code" class="fc-label text-center">Authenticator or Recovery Code</label>
        <input
          type="text"
          id="code"
          name="code"
          autocapitalize="characters"
          pattern="[0-9]{6}|[A-Za-z0-9]{4}-[A-Za-z0-9]{4}"
          maxlength="9"
          autocomplete="one-time-code"
          autofocus
          required
          class="w-full min-h-[56px] rounded-xl border border-border-strong bg-canvas/90 px-4 py-3 text-center font-mono tabular-nums text-2xl sm:text-3xl font-semibold tracking-[0.18em] text-ink-primary placeholder:text-ink-muted/40 transition focus:border-cyan-glow focus:outline-none focus:ring-2 focus:ring-cyan-glow/25"
        >
      </div>

      <x-ui.button type="submit" variant="primary" size="lg" icon="check" class="w-full">
        Verify Code &amp; Continue
      </x-ui.button>
    </form>

    <x-slot:footer>
      <div class="flex flex-col items-center gap-1 text-center">
        <a
          href="{{ route('customer.2fa.reset', [], false) }}"
          class="inline-flex min-h-[44px] items-center px-2 text-xs font-medium text-ink-secondary hover:text-cyan-glow transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow rounded-md"
        >
          Lost your authenticator app? Reset 2FA
        </a>

        <form action="{{ route('customer.logout', [], false) }}" method="POST">
          @csrf
          <button
            type="submit"
            class="inline-flex min-h-[44px] items-center px-3 text-xs font-semibold text-ink-muted hover:text-[#FDA4AF] transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-crimson-glow rounded-md"
          >
            Cancel and Sign Out
          </button>
        </form>
      </div>
    </x-slot:footer>
  </x-ui.card>
</div>
@endsection
