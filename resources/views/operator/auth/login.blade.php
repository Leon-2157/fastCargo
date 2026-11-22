@extends('layouts.auth')

@section('title', 'Operator Terminal Login | FastCargo Enterprise')

@section('content')
<div class="w-full max-w-md mx-auto">
  <x-ui.card padding="p-6 sm:p-8">
    <div class="flex items-center justify-between gap-3 pb-5 mb-6 border-b border-border-subtle">
      <div class="flex items-center gap-3 min-w-0">
        <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-amber-glow/35 bg-amber-glow/10 text-amber-glow">
          <x-icon name="radar" :size="20" />
        </span>
        <span class="font-display text-sm font-semibold tracking-tight text-ink-primary truncate">FastCargo</span>
      </div>
      <x-ui.badge tone="amber" dot size="sm">VPN Terminal</x-ui.badge>
    </div>

    <div class="mb-5">
      <h1 class="font-display text-xl sm:text-2xl font-semibold tracking-tight text-ink-primary">
        Operator Hub Gateway
      </h1>
      <p class="mt-1.5 text-sm text-ink-secondary">
        Restricted VPN Access Terminal &amp; Field Station
      </p>
    </div>

    <x-ui.alert type="warning" :dismissible="false" class="mb-5">
      Access monitored via WireGuard / VPN network signature.
    </x-ui.alert>

    @if(session('status'))
      <x-ui.alert type="success" :dismissible="false" class="mb-5">
        {{ session('status') }}
      </x-ui.alert>
    @endif

    @if($errors->any())
      <x-ui.alert type="danger" :dismissible="false" class="mb-5">
        <ul class="list-disc pl-4 space-y-1">
          @foreach($errors->all() as $err)
            <li>{{ $err }}</li>
          @endforeach
        </ul>
      </x-ui.alert>
    @endif

    <form action="{{ route('operator.login', [], false) }}" method="POST" class="space-y-4">
      @csrf

      <x-ui.input
        id="email"
        name="email"
        type="email"
        label="Operator Email / Work Identifier"
        :value="old('email')"
        placeholder="operator@fastcargo.com"
        autocomplete="email"
        required
        autofocus
      />

      <x-ui.input
        id="password"
        name="password"
        type="password"
        label="Password"
        placeholder="Enter your password"
        autocomplete="current-password"
        required
      />

      <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
        <label for="rememberMe" class="inline-flex min-h-[44px] items-center gap-2.5 text-xs font-medium text-ink-secondary cursor-pointer select-none">
          <input
            type="checkbox"
            name="remember"
            id="rememberMe"
            class="h-4 w-4 rounded border-border-strong bg-canvas text-amber-glow focus:ring-2 focus:ring-amber-glow focus:ring-offset-2 focus:ring-offset-canvas"
          >
          <span>Remember Terminal</span>
        </label>

        <a
          href="{{ route('operator.password.request', [], false) }}"
          class="inline-flex min-h-[44px] items-center px-1 text-xs font-semibold text-amber-glow hover:text-ink-primary transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-glow rounded-md"
        >
          Forgot Password?
        </a>
      </div>

      <x-ui.button type="submit" variant="amber" size="lg" class="w-full mt-2">
        Authenticate Operator
      </x-ui.button>
    </form>

    <x-slot:footer>
      <p class="text-center text-xs text-ink-muted leading-relaxed">
        Registration is by invitation only. Open the invitation link from your administrator to finalize onboarding.
      </p>
    </x-slot:footer>
  </x-ui.card>
</div>
@endsection
