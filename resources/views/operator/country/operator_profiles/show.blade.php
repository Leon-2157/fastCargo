@extends('layouts.dashboard')

@section('title', 'Country Operator Profile')
@section('align-dashboard-content', '1')
@section('cockpit-viewport', 'lg:h-dvh lg:overflow-hidden')

@section('content')
<div class="grid min-h-0 flex-1 grid-cols-1 items-stretch gap-3 lg:grid-cols-12 lg:grid-rows-[minmax(0,1.08fr)_minmax(0,0.92fr)]">
  <div class="min-h-0 min-w-0 lg:col-span-7">
    <x-ui.card title="Officer Credentials" icon="users" class="flex h-full min-h-0 flex-col" padding="p-4 flex flex-1 flex-col min-h-0 overflow-y-auto">
      <form method="POST" action="{{ route('operator.country.profile.update') }}" class="flex flex-1 flex-col gap-3">
        @csrf
        @method('PUT')

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <x-ui.input
            id="on_name"
            name="name"
            label="Full Name"
            :value="old('name', $user->name)"
            :error="$errors->first('name')"
            required
          />

          <x-ui.input
            id="on_email"
            type="email"
            label="Work Email"
            :value="$user->email"
            readonly
            class="opacity-75 cursor-not-allowed"
          />

          <div class="sm:col-span-2">
            <x-ui.input
              id="on_phone"
              name="phone"
              label="WhatsApp Number"
              :value="old('phone', $user->phone)"
              :error="$errors->first('phone')"
            />
          </div>
        </div>

        <div class="mt-auto pt-1">
          <x-ui.button type="submit" variant="primary" size="sm" icon="check">
            Save Credentials
          </x-ui.button>
        </div>
      </form>
    </x-ui.card>
  </div>

  <div class="min-h-0 min-w-0 lg:col-span-5">
    <x-ui.card title="Jurisdiction &amp; Duty Switch" icon="shield" class="flex h-full min-h-0 flex-col" padding="p-4 flex flex-1 flex-col gap-3 min-h-0 overflow-y-auto">
      <dl class="grid grid-cols-1 gap-2.5 text-xs sm:grid-cols-2">
        <div class="fc-surface-elevated flex items-center justify-between gap-2 p-3">
          <dt class="text-ink-muted">Employee ID</dt>
          <dd class="font-mono font-semibold text-ink-primary">{{ $profile->employee_id }}</dd>
        </div>
        <div class="fc-surface-elevated flex items-center justify-between gap-2 p-3">
          <dt class="text-ink-muted">Scope Level</dt>
          <dd><x-ui.badge status="country_operator" size="xs">{{ $profile->scope_level }}</x-ui.badge></dd>
        </div>
        <div class="fc-surface-elevated flex items-center justify-between gap-2 p-3">
          <dt class="text-ink-muted">Country</dt>
          <dd><x-ui.badge tone="indigo" size="xs" class="font-mono">{{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }}</x-ui.badge></dd>
        </div>
        <div class="fc-surface-elevated flex items-center justify-between gap-2 p-3">
          <dt class="text-ink-muted">Duty Status</dt>
          <dd>
            <x-ui.badge :tone="$profile->is_on_duty ? 'emerald' : 'slate'" size="xs" dot>
              {{ $profile->is_on_duty ? 'ON DUTY' : 'OFF DUTY' }}
            </x-ui.badge>
          </dd>
        </div>
      </dl>

      <form method="POST" action="{{ route('operator.country.profile.duty') }}" class="mt-auto">
        @csrf
        <x-ui.button
          type="submit"
          :variant="$profile->is_on_duty ? 'amber' : 'emerald'"
          size="sm"
          icon="radar"
          class="w-full"
        >
          {{ $profile->is_on_duty ? 'Switch Country Desk OFF DUTY' : 'Switch Country Desk ON DUTY' }}
        </x-ui.button>
      </form>
    </x-ui.card>
  </div>

  <x-ui.change-password-card role="operator" class="h-full min-h-0 lg:col-span-7" />
  <x-ui.notification-preferences-card role="operator" :user="$user" class="h-full min-h-0 lg:col-span-5" />
</div>
@endsection
