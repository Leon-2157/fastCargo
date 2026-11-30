@extends('layouts.auth')

@section('title', __('Operator Terminal Registration | FastCargo Enterprise'))

@section('content')
<div class="w-full max-w-2xl mx-auto">
  <section class="rounded-3xl border border-white/[0.08] bg-[#0D0F13] shadow-[0_24px_60px_-15px_rgba(0,0,0,0.85)] overflow-hidden">
    <div class="p-6 sm:p-8">
      <div class="flex flex-wrap items-center justify-between gap-3 pb-5 mb-6 border-b border-white/[0.07]">
        <div class="flex items-center gap-2.5 min-w-0">
          <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-white/[0.10] bg-[#15181E] text-[#A1A7B3]">
            <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <polyline points="4 17 10 11 4 5"/>
              <line x1="12" x2="20" y1="19" y2="19"/>
            </svg>
          </span>
          <span class="font-display text-sm font-semibold tracking-tight text-[#F3F4F6] truncate">FastCargo</span>
        </div>
        <span class="inline-flex items-center gap-1.5 rounded-full border border-[#F59E0B]/35 bg-[#F59E0B]/10 px-3 py-1 text-[11px] font-mono font-semibold uppercase tracking-[0.12em] text-[#FCD34D]">
          <span class="h-1.5 w-1.5 rounded-full bg-[#F59E0B]" aria-hidden="true"></span>
          <span>{{ __('Operator Onboarding') }}</span>
        </span>
      </div>

      <div class="mb-5">
        <h1 class="font-display text-2xl font-bold tracking-tight text-[#F3F4F6]">
          {{ __('Finalize Operator Onboarding') }}
        </h1>
        <p class="mt-1.5 text-sm text-[#A1A7B3]">
          {{ __('Invitation token validated for station:') }}
          <strong class="font-semibold text-[#1A73FF]">{{ $invitation->hub_name ?? __('Regional Hub') }}</strong>
        </p>
      </div>

      <div role="status" class="mb-6 flex items-center gap-2 rounded-xl border border-[#F59E0B]/30 bg-[#F59E0B]/[0.08] px-3.5 py-2.5 text-xs font-medium text-[#FCD34D]">
        <x-icon name="shield" :size="15" class="shrink-0 text-[#F59E0B]" />
        <span>{{ __('Access monitored via WireGuard / VPN network signature.') }}</span>
      </div>

      @if($errors->any())
        <div role="alert" class="mb-6 flex items-start gap-2.5 rounded-xl border border-[#EF4444]/35 bg-[#EF4444]/10 px-4 py-3 text-sm text-[#FCA5A5]">
          <x-icon name="alert" :size="17" class="mt-0.5 shrink-0 text-[#EF4444]" />
          <ul class="min-w-0 flex-1 list-disc pl-4 space-y-1">
            @foreach($errors->all() as $err)
              <li>{{ $err }}</li>
            @endforeach
          </ul>
        </div>
      @endif

      <form action="{{ route('operator.register', $invitation->invitation_token, false) }}" method="POST" enctype="multipart/form-data" class="space-y-6">
        @csrf

        <div class="space-y-3">
          <h2 class="font-display text-xs font-semibold uppercase tracking-wider text-[#1A73FF] border-b border-white/[0.07] pb-2">
            {{ __('1. Verified Invitation Information') }}
          </h2>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="min-w-0">
              <label for="invitation_name" class="block text-xs font-medium text-[#A1A7B3] mb-1.5">
                {{ __('Operator Name') }}
              </label>
              <input
                id="invitation_name"
                type="text"
                value="{{ $invitation->name }}"
                readonly
                disabled
                class="w-full min-h-[46px] rounded-xl border border-white/[0.06] bg-[#13161B] px-3.5 py-2.5 text-sm text-[#A1A7B3] cursor-not-allowed opacity-85"
              >
            </div>

            <div class="min-w-0">
              <label for="invitation_email" class="block text-xs font-medium text-[#A1A7B3] mb-1.5">
                {{ __('Official Email') }}
              </label>
              <input
                id="invitation_email"
                type="email"
                value="{{ $invitation->email }}"
                readonly
                disabled
                class="w-full min-h-[46px] rounded-xl border border-white/[0.06] bg-[#13161B] px-3.5 py-2.5 text-sm text-[#A1A7B3] cursor-not-allowed opacity-85"
              >
            </div>

            <div class="min-w-0">
              <label for="invitation_phone" class="block text-xs font-medium text-[#A1A7B3] mb-1.5">
                {{ __('Contact Phone') }}
              </label>
              <input
                id="invitation_phone"
                type="text"
                value="{{ $invitation->phone }}"
                readonly
                disabled
                class="w-full min-h-[46px] rounded-xl border border-white/[0.06] bg-[#13161B] px-3.5 py-2.5 text-sm text-[#A1A7B3] cursor-not-allowed opacity-85"
              >
            </div>

            <div class="min-w-0">
              <label for="invitation_hub" class="block text-xs font-medium text-[#A1A7B3] mb-1.5">
                {{ __('Station / Assigned Hub') }}
              </label>
              <input
                id="invitation_hub"
                type="text"
                value="{{ $invitation->assigned_country_code ? ($invitation->assigned_country_code.' · '.$invitation->city) : $invitation->city }}"
                readonly
                disabled
                class="w-full min-h-[46px] rounded-xl border border-white/[0.06] bg-[#13161B] px-3.5 py-2.5 text-sm text-[#A1A7B3] cursor-not-allowed opacity-85"
              >
            </div>
          </div>
        </div>

        <div class="space-y-3">
          <h2 class="font-display text-xs font-semibold uppercase tracking-wider text-[#1A73FF] border-b border-white/[0.07] pb-2">
            {{ __('2. Security & Identity Credentials') }}
          </h2>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="min-w-0">
              <label for="password" class="block text-xs font-medium text-[#A1A7B3] mb-1.5">
                {{ __('Create Terminal Password') }} <span class="text-[#EF4444]" aria-hidden="true">*</span>
              </label>
              <input
                id="password"
                name="password"
                type="password"
                placeholder="{{ __('Minimum 8 characters') }}"
                autocomplete="new-password"
                required
                class="w-full min-h-[46px] rounded-xl border border-white/[0.08] bg-[#15181E] px-3.5 py-2.5 text-sm text-[#F3F4F6] placeholder:text-[#7C8494] transition focus:outline-none focus:border-[#1A73FF] focus:ring-2 focus:ring-[#1A73FF]/30"
              >
            </div>

            <div class="min-w-0">
              <label for="password_confirmation" class="block text-xs font-medium text-[#A1A7B3] mb-1.5">
                {{ __('Confirm Password') }} <span class="text-[#EF4444]" aria-hidden="true">*</span>
              </label>
              <input
                id="password_confirmation"
                name="password_confirmation"
                type="password"
                placeholder="{{ __('Re-enter password') }}"
                autocomplete="new-password"
                required
                class="w-full min-h-[46px] rounded-xl border border-white/[0.08] bg-[#15181E] px-3.5 py-2.5 text-sm text-[#F3F4F6] placeholder:text-[#7C8494] transition focus:outline-none focus:border-[#1A73FF] focus:ring-2 focus:ring-[#1A73FF]/30"
              >
            </div>

            <div class="min-w-0">
              <label for="nik" class="block text-xs font-medium text-[#A1A7B3] mb-1.5">
                {{ __('National Identity Number (NIK / Passport)') }} <span class="text-[#EF4444]" aria-hidden="true">*</span>
              </label>
              <input
                id="nik"
                name="nik"
                type="text"
                value="{{ old('nik') }}"
                placeholder="3201xxxxxxxxxxxx"
                required
                class="w-full min-h-[46px] rounded-xl border border-white/[0.08] bg-[#15181E] px-3.5 py-2.5 text-sm font-mono tabular-nums text-[#F3F4F6] placeholder:text-[#7C8494] transition focus:outline-none focus:border-[#1A73FF] focus:ring-2 focus:ring-[#1A73FF]/30"
              >
            </div>

            <div class="min-w-0">
              <label for="ktp_file" class="block text-xs font-medium text-[#A1A7B3] mb-1.5">
                {{ __('Upload Identity Document (KTP Scan/Photo)') }} <span class="text-[#EF4444]" aria-hidden="true">*</span>
              </label>
              <input
                id="ktp_file"
                name="ktp_file"
                type="file"
                accept="image/*,.pdf"
                required
                class="w-full min-h-[46px] rounded-xl border border-white/[0.08] bg-[#15181E] px-2.5 py-1.5 text-xs text-[#A1A7B3] transition focus:outline-none focus:border-[#1A73FF] focus:ring-2 focus:ring-[#1A73FF]/30 file:mr-3 file:rounded-lg file:border file:border-white/[0.10] file:bg-[#1E232D] file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-[#F3F4F6] hover:file:border-[#1A73FF]"
              >
            </div>
          </div>
        </div>

        <div class="space-y-3">
          <h2 class="font-display text-xs font-semibold uppercase tracking-wider text-[#1A73FF] border-b border-white/[0.07] pb-2">
            {{ __('3. Settlement Bank Account Details') }}
          </h2>
          <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div class="min-w-0">
              <label for="bank_name" class="block text-xs font-medium text-[#A1A7B3] mb-1.5">
                {{ __('Bank Name') }} <span class="text-[#EF4444]" aria-hidden="true">*</span>
              </label>
              <input
                id="bank_name"
                name="bank_name"
                type="text"
                value="{{ old('bank_name') }}"
                placeholder="BCA / Mandiri / BNI"
                required
                class="w-full min-h-[46px] rounded-xl border border-white/[0.08] bg-[#15181E] px-3.5 py-2.5 text-sm text-[#F3F4F6] placeholder:text-[#7C8494] transition focus:outline-none focus:border-[#1A73FF] focus:ring-2 focus:ring-[#1A73FF]/30"
              >
            </div>

            <div class="min-w-0">
              <label for="bank_account_number" class="block text-xs font-medium text-[#A1A7B3] mb-1.5">
                {{ __('Account Number') }} <span class="text-[#EF4444]" aria-hidden="true">*</span>
              </label>
              <input
                id="bank_account_number"
                name="bank_account_number"
                type="text"
                value="{{ old('bank_account_number') }}"
                placeholder="1234567890"
                required
                class="w-full min-h-[46px] rounded-xl border border-white/[0.08] bg-[#15181E] px-3.5 py-2.5 text-sm font-mono tabular-nums text-[#F3F4F6] placeholder:text-[#7C8494] transition focus:outline-none focus:border-[#1A73FF] focus:ring-2 focus:ring-[#1A73FF]/30"
              >
            </div>

            <div class="min-w-0">
              <label for="bank_account_name" class="block text-xs font-medium text-[#A1A7B3] mb-1.5">
                {{ __('Account Beneficiary Name') }} <span class="text-[#EF4444]" aria-hidden="true">*</span>
              </label>
              <input
                id="bank_account_name"
                name="bank_account_name"
                type="text"
                value="{{ old('bank_account_name') }}"
                placeholder="{{ __('Beneficiary Legal Name') }}"
                required
                class="w-full min-h-[46px] rounded-xl border border-white/[0.08] bg-[#15181E] px-3.5 py-2.5 text-sm text-[#F3F4F6] placeholder:text-[#7C8494] transition focus:outline-none focus:border-[#1A73FF] focus:ring-2 focus:ring-[#1A73FF]/30"
              >
            </div>
          </div>
        </div>

        <button
          type="submit"
          class="w-full min-h-[48px] inline-flex items-center justify-center gap-2 rounded-full bg-[#1A73FF] hover:bg-[#1461DB] px-5 py-3 text-sm font-semibold text-white shadow-[0_8px_24px_-6px_rgba(26,115,255,0.65)] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF] focus-visible:ring-offset-2 focus-visible:ring-offset-[#0D0F13] cursor-pointer"
        >
          <x-icon name="check" :size="18" />
          <span>{{ __('Activate Operator Terminal') }}</span>
        </button>
      </form>
    </div>
  </section>
</div>
@endsection
