@extends('layouts.dashboard')

@section('title', 'Country Operator Profile')

@section('content')
<div class="space-y-5 min-w-0">
  <x-layout.page-header
    title="National Operator Profile ({{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }})"
    subtitle="Manage your Country Desk contact details and active fallback duty status."
    :badge="$profile?->is_on_duty ? 'ON DUTY' : 'OFF DUTY'"
    :badge-tone="$profile?->is_on_duty ? 'emerald' : 'slate'"
  >
    <x-slot:actions>
      <x-ui.button :href="route('operator.country.dashboard')" variant="secondary" size="sm" icon="dashboard">
        Back to Overview
      </x-ui.button>
    </x-slot:actions>
  </x-layout.page-header>

  <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-stretch min-w-0">
    <div class="lg:col-span-7 min-w-0">
      <x-ui.card title="Officer Credentials" icon="users" class="h-full flex flex-col" padding="p-5 flex flex-1 flex-col" :telemetry-code="null">
        <form method="POST" action="{{ route('operator.country.profile.update') }}" class="flex flex-1 flex-col gap-4">
          @csrf
          @method('PUT')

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

          <x-ui.input
            id="on_phone"
            name="phone"
            label="WhatsApp Number"
            :value="old('phone', $user->phone)"
            :error="$errors->first('phone')"
          />

          <div class="mt-auto pt-1">
            <x-ui.button type="submit" variant="primary" size="md" icon="check">
              Save Credentials
            </x-ui.button>
          </div>
        </form>
      </x-ui.card>
    </div>

    <div class="lg:col-span-5 min-w-0">
      <x-ui.card title="Jurisdiction &amp; Duty Switch" icon="shield" class="h-full" :telemetry-code="null">
        <dl class="space-y-3 text-xs">
          <div class="fc-surface-elevated p-3.5 flex items-center justify-between gap-2">
            <dt class="text-ink-muted">Employee ID</dt>
            <dd class="font-mono font-semibold text-ink-primary">{{ $profile->employee_id }}</dd>
          </div>
          <div class="fc-surface-elevated p-3.5 flex items-center justify-between gap-2">
            <dt class="text-ink-muted">Scope Level</dt>
            <dd><x-ui.badge status="country_operator" size="xs">{{ $profile->scope_level }}</x-ui.badge></dd>
          </div>
          <div class="fc-surface-elevated p-3.5 flex items-center justify-between gap-2">
            <dt class="text-ink-muted">Country</dt>
            <dd><x-ui.badge tone="indigo" size="xs" class="font-mono">{{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }}</x-ui.badge></dd>
          </div>
          <div class="fc-surface-elevated p-3.5 flex items-center justify-between gap-2">
            <dt class="text-ink-muted">Duty Status</dt>
            <dd>
              <x-ui.badge :tone="$profile->is_on_duty ? 'emerald' : 'slate'" size="xs" dot>
                {{ $profile->is_on_duty ? 'ON DUTY (Fallback Active)' : 'OFF DUTY' }}
              </x-ui.badge>
            </dd>
          </div>
        </dl>

        <form method="POST" action="{{ route('operator.country.profile.duty') }}" class="mt-4">
          @csrf
          <x-ui.button
            type="submit"
            :variant="$profile->is_on_duty ? 'amber' : 'emerald'"
            size="md"
            icon="radar"
            class="w-full"
          >
            {{ $profile->is_on_duty ? 'Switch Country Desk OFF DUTY' : 'Switch Country Desk ON DUTY' }}
          </x-ui.button>
        </form>
      </x-ui.card>
    </div>
  </div>
  <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-stretch min-w-0">
    <x-ui.change-password-card role="operator" class="h-full lg:col-span-7" />
    <x-ui.notification-preferences-card role="operator" :user="$user" class="h-full lg:col-span-5" />
  </div>
</div>
@endsection
