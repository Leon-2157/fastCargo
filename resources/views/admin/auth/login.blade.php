@extends('layouts.auth')

@section('title', 'Private Governance Console | FastCargo Enterprise')

@section('content')
<div class="w-full max-w-md mx-auto">
  <x-ui.card padding="p-6 sm:p-8">
    <div class="flex items-center justify-between gap-3 pb-5 mb-6 border-b border-border-subtle">
      <div class="flex items-center gap-3 min-w-0">
        <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-crimson-glow/40 bg-crimson-glow/10 text-crimson-glow">
          <x-icon name="shield" :size="20" />
        </span>
        <span class="font-display text-sm font-semibold tracking-tight text-ink-primary truncate">FastCargo</span>
      </div>
      <x-ui.badge tone="crimson" dot size="sm">Governance Subnet</x-ui.badge>
    </div>

    <div class="mb-5">
      <h1 class="font-display text-xl sm:text-2xl font-semibold tracking-tight text-ink-primary">
        Administrative Cockpit
      </h1>
      <p class="mt-1.5 text-sm text-ink-secondary">
        Private Governance &amp; Central Control
      </p>
    </div>

    <x-ui.alert type="danger" :dismissible="false" class="mb-5">
      Private subnet access only. All actions are signed to the immutable audit trail.
    </x-ui.alert>

    @if(session('status'))
      <x-ui.alert type="success" :dismissible="false" class="mb-5">{{ session('status') }}</x-ui.alert>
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

    <form action="{{ route('admin.login', [], false) }}" method="POST" class="space-y-4">
      @csrf

      <x-ui.input
        id="login"
        name="login"
        type="text"
        label="Admin Account Identifier"
        :value="old('login')"
        placeholder="admin or admin@fastcargo.internal"
        autocomplete="username"
        required
        autofocus
      />

      <x-ui.login-password label="Master Key Password" placeholder="Enter master key password" />

      <div class="pt-1">
        <label for="rememberMe" class="inline-flex min-h-[44px] items-center gap-2.5 text-xs font-medium text-ink-secondary cursor-pointer select-none">
          <input
            type="checkbox"
            name="remember"
            id="rememberMe"
            class="h-4 w-4 rounded border-border-strong bg-canvas text-crimson-glow focus:ring-2 focus:ring-crimson-glow focus:ring-offset-2 focus:ring-offset-canvas"
          >
          <span>Remember Session</span>
        </label>
      </div>

      <x-ui.button type="submit" variant="danger" size="lg" class="w-full mt-2">
        Access Governance Console
      </x-ui.button>
    </form>
  </x-ui.card>
</div>
@endsection
