@extends('layouts.auth')

@section('title', 'Customer Login | FastCargo Portal')

@section('content')
<div class="w-full max-w-md mx-auto">
  <x-ui.card padding="p-6 sm:p-8">
    <div class="flex items-center justify-between gap-3 pb-5 mb-6 border-b border-border-subtle">
      <div class="flex items-center gap-3 min-w-0">
        <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-cyan-glow/35 bg-cyan-glow/10 text-cyan-glow">
          <x-icon name="ship" :size="20" />
        </span>
        <span class="font-display text-sm font-semibold tracking-tight text-ink-primary truncate">FastCargo</span>
      </div>
      <x-ui.badge tone="cyan" dot size="sm">Customer Gate</x-ui.badge>
    </div>

    <div class="mb-6">
      <h1 class="font-display text-xl sm:text-2xl font-semibold tracking-tight text-ink-primary">
        FastCargo Customer Portal
      </h1>
      <p class="mt-1.5 text-sm text-ink-secondary">
        Sign in to manage bookings, invoices, and cross-border shipment telemetry.
      </p>
    </div>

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

    <form action="{{ route('customer.login', [], false) }}" method="POST" class="space-y-4">
      @csrf
      <input type="hidden" name="browser_timezone" id="browserTimezone" value="">

      <x-ui.input
        id="email"
        name="email"
        type="email"
        label="Email Address"
        :value="old('email')"
        placeholder="name@example.com"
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
            class="h-4 w-4 rounded border-border-strong bg-canvas text-cyan-glow focus:ring-2 focus:ring-cyan-glow focus:ring-offset-2 focus:ring-offset-canvas"
          >
          <span>Remember Me</span>
        </label>

        <a
          href="{{ route('customer.password.request', [], false) }}"
          class="inline-flex min-h-[44px] items-center px-1 text-xs font-semibold text-cyan-glow hover:text-ink-primary transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow rounded-md"
        >
          Forgot Password?
        </a>
      </div>

      <x-ui.button type="submit" variant="primary" size="lg" class="w-full mt-2">
        Sign In to Dashboard
      </x-ui.button>
    </form>

    <x-slot:footer>
      <div class="flex flex-col items-center gap-1.5 text-center text-xs text-ink-secondary">
        <div class="flex flex-wrap items-center justify-center gap-1">
          <span>New to FastCargo?</span>
          <a
            href="{{ route('customer.register', [], false) }}"
            class="inline-flex min-h-[44px] items-center px-1.5 font-semibold text-cyan-glow hover:text-ink-primary transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow rounded-md"
          >
            Register Here
          </a>
        </div>
        <a
          href="{{ config('app.portal_urls.landing', 'http://fastcargo.local:8080') }}"
          class="inline-flex min-h-[44px] items-center gap-1.5 px-2 text-ink-muted hover:text-ink-primary transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow rounded-md"
        >
          <span aria-hidden="true">&larr;</span>
          <span>Back to FastCargo Home</span>
        </a>
      </div>
    </x-slot:footer>
  </x-ui.card>
</div>
@endsection

@push('scripts')
<script>
  try {
    const tz = Intl.DateTimeFormat().resolvedOptions().timeZone;
    if (tz) document.getElementById('browserTimezone').value = tz;
  } catch (e) {}
</script>
@endpush
