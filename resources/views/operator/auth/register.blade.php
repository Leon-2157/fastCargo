@extends('layouts.auth')

@section('title', 'Operator Terminal Registration | FastCargo Enterprise')

@section('content')
<div class="w-full max-w-2xl mx-auto">
  <x-ui.card padding="p-6 sm:p-8">
    <div class="flex items-center justify-between gap-3 pb-5 mb-6 border-b border-border-subtle">
      <div class="flex items-center gap-3 min-w-0">
        <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-amber-glow/35 bg-amber-glow/10 text-amber-glow">
          <x-icon name="radar" :size="20" />
        </span>
        <span class="font-display text-sm font-semibold tracking-tight text-ink-primary truncate">FastCargo</span>
      </div>
      <x-ui.badge tone="amber" dot size="sm">Operator Onboarding</x-ui.badge>
    </div>

    <div class="mb-6">
      <h1 class="font-display text-xl sm:text-2xl font-semibold tracking-tight text-ink-primary">
        Finalize Operator Onboarding
      </h1>
      <p class="mt-1.5 text-sm text-ink-secondary">
        Invitation token validated for station:
        <strong class="font-semibold text-amber-glow">{{ $invitation->hub_name ?? 'Regional Hub' }}</strong>
      </p>
    </div>

    @if($errors->any())
      <x-ui.alert type="danger" :dismissible="false" class="mb-6">
        <ul class="list-disc pl-4 space-y-1">
          @foreach($errors->all() as $err)
            <li>{{ $err }}</li>
          @endforeach
        </ul>
      </x-ui.alert>
    @endif

    <form action="{{ route('operator.register', $invitation->invitation_token, false) }}" method="POST" enctype="multipart/form-data" class="space-y-6">
      @csrf

      <div class="space-y-3">
        <h2 class="font-display text-sm font-semibold text-cyan-glow border-b border-border-subtle pb-2">
          1. Verified Invitation Information
        </h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <x-ui.input
            id="invitation_name"
            label="Operator Name"
            :value="$invitation->name"
            readonly
            disabled
            class="bg-surface-0/70 text-ink-secondary cursor-not-allowed opacity-85"
          />
          <x-ui.input
            id="invitation_email"
            type="email"
            label="Official Email"
            :value="$invitation->email"
            readonly
            disabled
            class="bg-surface-0/70 text-ink-secondary cursor-not-allowed opacity-85"
          />
          <x-ui.input
            id="invitation_phone"
            label="Contact Phone"
            :value="$invitation->phone"
            readonly
            disabled
            class="bg-surface-0/70 text-ink-secondary cursor-not-allowed opacity-85"
          />
          <x-ui.input
            id="invitation_hub"
            label="Station / Assigned Hub"
            :value="$invitation->assigned_hub_id ?? $invitation->city"
            readonly
            disabled
            class="bg-surface-0/70 text-ink-secondary cursor-not-allowed opacity-85"
          />
        </div>
      </div>

      <div class="space-y-3">
        <h2 class="font-display text-sm font-semibold text-cyan-glow border-b border-border-subtle pb-2">
          2. Security &amp; Identity Credentials
        </h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <x-ui.input
            id="password"
            name="password"
            type="password"
            label="Create Terminal Password"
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
          <x-ui.input
            id="nik"
            name="nik"
            type="text"
            label="National Identity Number (NIK / Passport)"
            :value="old('nik')"
            placeholder="3201xxxxxxxxxxxx"
            required
          />
          <x-ui.input
            id="ktp_file"
            name="ktp_file"
            type="file"
            label="Upload Identity Document (KTP Scan/Photo)"
            accept="image/*,.pdf"
            required
            class="py-1.5 file:mr-3 file:rounded-lg file:border file:border-border-hairline file:bg-surface-2 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-ink-primary hover:file:border-border-strong"
          />
        </div>
      </div>

      <div class="space-y-3">
        <h2 class="font-display text-sm font-semibold text-cyan-glow border-b border-border-subtle pb-2">
          3. Settlement Bank Account Details
        </h2>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
          <x-ui.input
            id="bank_name"
            name="bank_name"
            type="text"
            label="Bank Name"
            :value="old('bank_name')"
            placeholder="BCA / Mandiri / BNI"
            required
          />
          <x-ui.input
            id="bank_account_number"
            name="bank_account_number"
            type="text"
            label="Account Number"
            :value="old('bank_account_number')"
            placeholder="1234567890"
            required
          />
          <x-ui.input
            id="bank_account_name"
            name="bank_account_name"
            type="text"
            label="Account Beneficiary Name"
            :value="old('bank_account_name')"
            placeholder="Beneficiary Legal Name"
            required
          />
        </div>
      </div>

      <x-ui.button type="submit" variant="amber" size="lg" icon="check" class="w-full">
        Activate Operator Terminal &amp; Proceed to 2FA Setup
      </x-ui.button>
    </form>
  </x-ui.card>
</div>
@endsection
