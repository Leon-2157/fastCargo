@extends('layouts.dashboard')

@section('title', 'Account Profile')
@section('align-dashboard-content', '1')
@section('cockpit-viewport', 'lg:h-dvh lg:overflow-hidden')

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
  <div class="grid min-h-0 flex-1 grid-cols-1 items-stretch gap-3 lg:grid-cols-12 lg:grid-rows-[minmax(0,1.08fr)_minmax(0,0.92fr)]">
    <div class="min-h-0 min-w-0 lg:col-span-7">
      <x-ui.card title="Personal Identity" icon="users" class="flex h-full min-h-0 flex-col" padding="p-4 flex flex-1 flex-col min-h-0 overflow-y-auto">
        <form method="POST" action="{{ route('customer.profile.update') }}" class="flex flex-1 flex-col gap-3">
          @csrf
          @method('PUT')

          <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <x-ui.input
              name="name"
              label="Full Name"
              :value="old('name', $user->name)"
              :error="$errors->first('name')"
              required
            />

            <div class="space-y-1.5 min-w-0">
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
          </div>

          <div class="mt-auto pt-1">
            <x-ui.button type="submit" variant="primary" size="sm" icon="check">
              Save Changes
            </x-ui.button>
          </div>
        </form>
      </x-ui.card>
    </div>

    <div class="flex min-h-0 min-w-0 flex-col gap-3 lg:col-span-5">
      <x-ui.card title="Security & Access" icon="shield" class="shrink-0" padding="px-4 py-3">
        <div class="fc-surface-elevated flex items-center justify-between gap-2 px-3.5 py-2.5 text-xs">
          <span class="text-ink-muted">Account Status</span>
          <x-ui.badge :status="$user->status ?? 'ACTIVE'" size="xs" dot>
            {{ $user->status ?? 'ACTIVE' }}
          </x-ui.badge>
        </div>
      </x-ui.card>

      <x-ui.notification-preferences-card role="customer" :user="$user" class="flex-1 min-h-0" />
    </div>

    <x-ui.change-password-card role="customer" class="h-full min-h-0 lg:col-span-7" />
    <div class="min-h-0 min-w-0 lg:col-span-5">@include('customer.users.partials.privacy')</div>
  </div>
@endsection
