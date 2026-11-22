@extends('layouts.auth')

@section('title', 'Set New Password | FastCargo Operator Terminal')

@section('content')
<div class="w-full max-w-md mx-auto">
  <x-ui.card padding="p-6 sm:p-8">
    <div class="flex items-center justify-between gap-3 pb-5 mb-6 border-b border-border-subtle">
      <div class="flex items-center gap-3 min-w-0">
        <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-amber-glow/35 bg-amber-glow/10 text-amber-glow">
          <x-icon name="shield" :size="20" />
        </span>
        <span class="font-display text-sm font-semibold tracking-tight text-ink-primary truncate">FastCargo</span>
      </div>
      <x-ui.badge tone="amber" size="sm">Terminal Key Rotation</x-ui.badge>
    </div>

    <div class="mb-6">
      <h1 class="font-display text-xl sm:text-2xl font-semibold tracking-tight text-ink-primary">
        Set Operator Password
      </h1>
      <p class="mt-1.5 text-sm text-ink-secondary">
        Update credentials for FastCargo Terminal Operations.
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

    <form action="{{ route('operator.password.update', [], false) }}" method="POST" class="space-y-4">
      @csrf
      <input type="hidden" name="token" value="{{ $token }}">

      <x-ui.input
        id="email"
        name="email"
        type="email"
        label="Operator Identifier Email"
        :value="old('email', $email)"
        autocomplete="email"
        readonly
        required
        class="bg-surface-0/70 text-ink-secondary cursor-not-allowed opacity-85"
      />

      <x-ui.input
        id="password"
        name="password"
        type="password"
        label="New Password"
        placeholder="Minimum 8 characters"
        hint="Use at least 8 characters with letters and numbers."
        autocomplete="new-password"
        required
        autofocus
      />

      <x-ui.input
        id="password_confirmation"
        name="password_confirmation"
        type="password"
        label="Confirm New Password"
        placeholder="Re-enter password"
        autocomplete="new-password"
        required
      />

      <x-ui.alert type="warning" title="Security Protocol" :dismissible="false">
        Terminal Operators remain subject to mandatory Two-Factor Authentication (2FA) verification during sign-in.
      </x-ui.alert>

      <x-ui.button type="submit" variant="amber" size="lg" icon="check" class="w-full">
        Update Credentials &amp; Continue
      </x-ui.button>
    </form>

    <x-slot:footer>
      <div class="text-center">
        <a
          href="{{ route('operator.login', [], false) }}"
          class="inline-flex min-h-[44px] items-center px-2 text-xs font-semibold text-amber-glow hover:text-ink-primary transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-glow rounded-md"
        >
          Return to Terminal Login
        </a>
      </div>
    </x-slot:footer>
  </x-ui.card>
</div>
@endsection
