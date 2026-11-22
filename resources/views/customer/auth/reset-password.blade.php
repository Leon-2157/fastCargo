@extends('layouts.auth')

@section('title', 'Set New Password | FastCargo Customer Portal')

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
      <x-ui.badge tone="cyan" size="sm">Key Rotation</x-ui.badge>
    </div>

    <div class="mb-6">
      <h1 class="font-display text-xl sm:text-2xl font-semibold tracking-tight text-ink-primary">
        Set New Password
      </h1>
      <p class="mt-1.5 text-sm text-ink-secondary">
        Establish new login credentials for your customer account.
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

      <x-ui.input
        id="email"
        name="email"
        type="email"
        label="Account Email"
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

      <x-ui.alert type="info" title="Security Protocol" :dismissible="false">
        After updating your password, Two-Factor Authentication (2FA) verification remains required during sign-in.
      </x-ui.alert>

      <x-ui.button type="submit" variant="primary" size="lg" icon="check" class="w-full">
        Update Password &amp; Sign In
      </x-ui.button>
    </form>

    <x-slot:footer>
      <div class="text-center">
        <a
          href="{{ route('customer.login', [], false) }}"
          class="inline-flex min-h-[44px] items-center px-2 text-xs font-semibold text-cyan-glow hover:text-ink-primary transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow rounded-md"
        >
          Return to Sign In
        </a>
      </div>
    </x-slot:footer>
  </x-ui.card>
</div>
@endsection
