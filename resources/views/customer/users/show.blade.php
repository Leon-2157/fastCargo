@extends('layouts.dashboard')

@section('title', 'Account Profile')

@php
  $timezoneOptions = [
    'Asia/Jakarta' => 'Asia/Jakarta (WIB, UTC+7) · Indonesia Barat, Thailand, Vietnam',
    'Asia/Makassar' => 'Asia/Makassar (WITA, UTC+8) · Singapore, Malaysia, Philippines',
    'Asia/Jayapura' => 'Asia/Jayapura (WIT, UTC+9) · Indonesia Timur',
    'Asia/Bangkok' => 'Asia/Bangkok (UTC+7)',
    'Asia/Singapore' => 'Asia/Singapore (SGT, UTC+8)',
  ];
@endphp

@section('content')
  <x-layout.page-header
    title="Account Profile"
    subtitle="Manage your shipper identity, contact number, and operational timezone."
    :badge="str_replace('_', ' ', $user->user_type)"
  />

  <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start min-w-0">
    <div class="lg:col-span-8 min-w-0">
      <x-ui.card title="Personal Identity" icon="users">
        <form method="POST" action="{{ route('customer.profile.update') }}" class="space-y-4">
          @csrf
          @method('PUT')

          <x-ui.input
            name="name"
            label="Full Name"
            :value="old('name', $user->name)"
            :error="$errors->first('name')"
            required
          />

          <div class="space-y-1.5">
            <x-ui.input
              id="profile-email-display"
              type="email"
              label="Email Address"
              :value="$user->email"
              disabled
              class="opacity-70 cursor-not-allowed"
            />
            <div class="flex items-center gap-1.5 text-xs text-ink-muted">
              <span>Email verification:</span>
              <x-ui.badge tone="emerald" size="xs" dot>Verified</x-ui.badge>
            </div>
          </div>

          <x-ui.input
            name="phone"
            label="Contact Phone Number"
            :value="old('phone', $user->phone)"
            placeholder="+628123456789"
            :error="$errors->first('phone')"
          />

          <x-ui.select
            name="timezone"
            label="Operational Timezone"
            :options="$timezoneOptions"
            :selected="old('timezone', $user->timezone)"
            :error="$errors->first('timezone')"
            hint="All shipment arrival and departure ETDs will be localized to this timezone."
          />

          <div class="pt-2">
            <x-ui.button type="submit" variant="primary" size="md" icon="check">
              Save Changes
            </x-ui.button>
          </div>
        </form>
      </x-ui.card>
    </div>

    <div class="lg:col-span-4 space-y-5 min-w-0">
      <x-ui.card title="Security & Access" icon="shield">
        <div class="space-y-3 text-xs">
          <div class="fc-surface-elevated p-3.5 flex items-center justify-between gap-2">
            <span class="text-ink-muted">Two-Factor Auth</span>
            <x-ui.badge :tone="$user->two_factor_secret ? 'emerald' : 'amber'" size="xs" dot>
              {{ $user->two_factor_secret ? 'Enabled' : 'Pending' }}
            </x-ui.badge>
          </div>
          <div class="fc-surface-elevated p-3.5 flex items-center justify-between gap-2">
            <span class="text-ink-muted">Account Status</span>
            <x-ui.badge :status="$user->status ?? 'ACTIVE'" size="xs" dot>
              {{ $user->status ?? 'ACTIVE' }}
            </x-ui.badge>
          </div>
        </div>
      </x-ui.card>

      <x-ui.notification-preferences-card role="customer" :user="$user" />
    </div>
  </div>
<div class="mt-5 space-y-5">
  @include('customer.users.partials.privacy')
  <x-ui.active-sessions role="customer" />
</div>
@endsection
