@extends('layouts.auth')

@section('title', __('Customer Registration | FastCargo Portal'))

@section('content')
<div class="w-full max-w-lg mx-auto">
  <section class="rounded-2xl border border-[#DCE5F0] bg-white shadow-sm overflow-hidden">
    <div class="p-6 sm:p-8">
      <div class="flex items-center justify-between gap-3 pb-5 mb-6 border-b border-[#E2E8F0]">
        <div class="flex items-center gap-3 min-w-0">
          <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-[#A7F3D0] bg-[#ECFDF5] text-[#047857]">
            <x-icon name="box" :size="20" />
          </span>
          <span class="font-display text-sm font-semibold tracking-tight text-[#0F172A] truncate">FastCargo</span>
        </div>
        <x-ui.badge tone="emerald" size="sm">{{ __('New Account') }}</x-ui.badge>
      </div>

      <div class="mb-6">
        <h1 class="font-display text-xl sm:text-2xl font-semibold tracking-tight text-[#0F172A]">
          {{ __('Create Customer Account') }}
        </h1>
        <p class="mt-1.5 text-sm text-[#334155]">
          {{ __('Register for retail freight booking and live World corridor tracking.') }}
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
          :label="__('Full Name / Primary Contact')"
          :value="old('name')"
          :placeholder="__('Your full name')"
          autocomplete="name"
          required
          autofocus
        />

        <x-ui.input
          id="email"
          name="email"
          type="email"
          :label="__('Email Address')"
          :value="old('email')"
          :placeholder="__('name@example.com')"
          autocomplete="email"
          required
        />

        <x-ui.input
          id="phone"
          name="phone"
          type="text"
          :label="__('Mobile / WhatsApp Number')"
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
            :label="__('Password (min 8 chars)')"
            :placeholder="__('Minimum 8 characters')"
            autocomplete="new-password"
            required
          />

          <x-ui.input
            id="password_confirmation"
            name="password_confirmation"
            type="password"
            :label="__('Confirm Password')"
            :placeholder="__('Re-enter password')"
            autocomplete="new-password"
            required
          />
        </div>

        <label class="flex items-start gap-2.5 text-sm text-[#334155] cursor-pointer">
          <input
            class="mt-1 h-4 w-4 shrink-0 rounded border-[#7E90A6] bg-white text-[#1D4ED8] accent-[#1D4ED8] focus:ring-2 focus:ring-[#1D4ED8]"
            type="checkbox"
            name="privacy_consent"
            value="1"
            @checked(old('privacy_consent'))
            required
          >
          <span>
            {{ __('I agree to the') }}
            <a class="font-semibold text-[#1D4ED8] hover:text-[#1E40AF] underline" href="{{ route('landing.terms') }}">{{ __('Terms of Service') }}</a>
            {{ __('and the') }}
            <a class="font-semibold text-[#1D4ED8] hover:text-[#1E40AF] underline" href="{{ route('landing.privacy') }}">{{ __('Privacy Policy') }}</a>.
          </span>
        </label>
        @error('privacy_consent')
          <p class="text-sm font-medium text-[#BE123C]">{{ $message }}</p>
        @enderror

        <x-ui.button type="submit" variant="primary" size="lg" class="w-full">
          {{ __('Register Customer Account') }}
        </x-ui.button>
      </form>
    </div>

    <div class="border-t border-[#E2E8F0] bg-[#F8FAFC] px-6 py-4">
      <div class="flex flex-wrap items-center justify-center gap-1 text-xs text-[#334155]">
        <span>{{ __('Already have an account?') }}</span>
        <a
          href="{{ route('customer.login', [], false) }}"
          class="inline-flex min-h-[44px] items-center px-1.5 font-semibold text-[#1D4ED8] hover:text-[#1E40AF] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1D4ED8] rounded-md"
        >
          {{ __('Sign In') }}
        </a>
      </div>
    </div>
  </section>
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
