@extends('layouts.auth')

@section('title', 'Customer Registration | FastCargo Portal')

@section('content')
<div class="w-full max-w-lg mx-auto">
  <x-ui.card padding="p-6 sm:p-8">
    <div class="flex items-center justify-between gap-3 pb-5 mb-6 border-b border-border-subtle">
      <div class="flex items-center gap-3 min-w-0">
        <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-cyan-glow/35 bg-cyan-glow/10 text-cyan-glow">
          <x-icon name="box" :size="20" />
        </span>
        <span class="font-display text-sm font-semibold tracking-tight text-ink-primary truncate">FastCargo</span>
      </div>
      <x-ui.badge tone="cyan" dot size="sm">Account Onboarding</x-ui.badge>
    </div>

    <div class="mb-6">
      <h1 class="font-display text-xl sm:text-2xl font-semibold tracking-tight text-ink-primary">
        Create Customer Account
      </h1>
      <p class="mt-1.5 text-sm text-ink-secondary">
        Register for retail freight booking and live ASEAN corridor tracking.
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

    <form action="{{ route('customer.register', [], false) }}" method="POST" class="space-y-4">
      @csrf
      <input type="hidden" name="browser_timezone" id="browserTimezone" value="">

      <x-ui.input
        id="name"
        name="name"
        type="text"
        label="Full Name / Primary Contact"
        :value="old('name')"
        placeholder="John Doe"
        autocomplete="name"
        required
        autofocus
      />

      <x-ui.input
        id="email"
        name="email"
        type="email"
        label="Email Address"
        :value="old('email')"
        placeholder="john@example.com"
        autocomplete="email"
        required
      />

      <x-ui.input
        id="phone"
        name="phone"
        type="text"
        label="Mobile / WhatsApp Number"
        :value="old('phone')"
        placeholder="+628123456789"
        autocomplete="tel"
        required
      />

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <x-ui.input
          id="password"
          name="password"
          type="password"
          label="Password (min 8 chars)"
          placeholder="Minimum 8 characters"
          autocomplete="new-password"
          required
        />

        <x-ui.input
          id="password_confirmation"
          name="password_confirmation"
          type="password"
          label="Confirm Password"
          placeholder="Re-enter password"
          autocomplete="new-password"
          required
        />
      </div>

      <x-ui.alert type="info" :dismissible="false">
        Two-Factor Authentication (TOTP QR) setup is required on first sign-in for cargo escrow protection.
      </x-ui.alert>

      <label class="flex items-start gap-2 text-sm text-ink-secondary">
        <input class="mt-1" type="checkbox" name="privacy_consent" value="1" @checked(old('privacy_consent')) required>
        <span>I agree to the <a class="text-cyan-glow underline" href="{{ route('landing.terms') }}">Terms of Service</a> and the <a class="text-cyan-glow underline" href="{{ route('landing.privacy') }}">Privacy Policy</a>.</span>
      </label>
      @error('privacy_consent')<p class="text-sm text-crimson-glow">{{ $message }}</p>@enderror
      <x-ui.button type="submit" variant="primary" size="lg" class="w-full">
        Register Customer Account
      </x-ui.button>
    </form>

    <x-slot:footer>
      <div class="flex flex-wrap items-center justify-center gap-1 text-xs text-ink-secondary">
        <span>Already have an account?</span>
        <a
          href="{{ route('customer.login', [], false) }}"
          class="inline-flex min-h-[44px] items-center px-1.5 font-semibold text-cyan-glow hover:text-ink-primary transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow rounded-md"
        >
          Sign In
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
