@extends('layouts.auth')

@section('title', 'Reset Password | FastCargo Operator Terminal')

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
      <x-ui.badge tone="amber" size="sm">Terminal Recovery</x-ui.badge>
    </div>

    <div class="mb-6">
      <h1 class="font-display text-xl sm:text-2xl font-semibold tracking-tight text-ink-primary">
        Operator Password Recovery
      </h1>
      <p class="mt-1.5 text-sm text-ink-secondary">
        FastCargo Port &amp; Ground Terminal Operations
      </p>
    </div>

    @if(session('status'))
      <x-ui.alert type="success" :dismissible="false" class="mb-5">
        {{ session('status') }}
      </x-ui.alert>
    @endif

    @if(session('dev_reset_url'))
      <x-ui.alert type="info" title="Development Environment Notice" :dismissible="false" class="mb-5">
        <p class="mb-3 text-xs text-ink-secondary">
          Single-use security token generated. Open the reset form below to continue:
        </p>
        <x-ui.button href="{{ session('dev_reset_url') }}" variant="secondary" size="sm" class="w-full">
          Open Password Reset Form
        </x-ui.button>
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

    <form action="{{ route('operator.password.email', [], false) }}" method="POST" class="space-y-4">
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

      <x-ui.button type="submit" variant="amber" size="lg" icon="send" class="w-full">
        Send Password Reset Link
      </x-ui.button>
    </form>

    <x-slot:footer>
      <div class="flex flex-wrap items-center justify-center gap-1 text-xs text-ink-secondary">
        <span>Remember terminal credentials?</span>
        <a
          href="{{ route('operator.login', [], false) }}"
          class="inline-flex min-h-[44px] items-center px-1.5 font-semibold text-amber-glow hover:text-ink-primary transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-glow rounded-md"
        >
          Back to Terminal Login
        </a>
      </div>
    </x-slot:footer>
  </x-ui.card>
</div>
@endsection
