@extends('layouts.dashboard')

@section('title', 'Terminal Officer Profile')

@section('content')
@php
    $isOnDuty = $profile->is_on_duty ?? true;
    $hubName = app(\App\Modules\Shared\Services\CountryDirectoryService::class)->formatHubLabel($profile?->hub);
@endphp

<div class="space-y-5 min-w-0">
    <x-layout.page-header
        title="Terminal Officer Profile & Duty Station"
        subtitle="Assigned terminal, operational credentials, and station duty status."
        :badge="$isOnDuty ? 'ON DUTY' : 'OFF DUTY'"
        :badge-tone="$isOnDuty ? 'emerald' : 'slate'"
    />

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-stretch min-w-0">
        <div class="lg:col-span-7 min-w-0">
            <x-ui.card title="Field Officer Identification" icon="shield" class="h-full" :telemetry-code="null">
                <x-slot:actions>
                    <x-ui.badge :tone="$isOnDuty ? 'emerald' : 'slate'" size="sm" dot>
                        {{ $isOnDuty ? 'ON DUTY' : 'OFF DUTY' }}
                    </x-ui.badge>
                </x-slot:actions>

                <dl class="space-y-3 text-xs">
                    <div class="fc-surface-elevated p-3.5 flex items-center justify-between gap-2">
                        <dt class="text-ink-muted">Employee ID</dt>
                        <dd class="font-mono text-sm font-bold text-ink-primary tabular-nums">{{ $profile->employee_id ?? 'OPS-JKT-001' }}</dd>
                    </div>
                    <div class="fc-surface-elevated p-3.5 flex items-center justify-between gap-2">
                        <dt class="text-ink-muted">Assigned Hub / Port</dt>
                        <dd class="font-semibold text-ink-primary text-right">
                            {{ $hubName ?: '—' }}
                        </dd>
                    </div>
                    <div class="fc-surface-elevated p-3.5 flex items-center justify-between gap-2">
                        <dt class="text-ink-muted">Operational Role Tier</dt>
                        <dd><x-ui.badge tone="indigo" size="xs">{{ $profile->role_tier ?? 'OPERATOR_INTERNATIONAL' }}</x-ui.badge></dd>
                    </div>
                    <div class="fc-surface-elevated p-3.5 flex items-center justify-between gap-2">
                        <dt class="text-ink-muted">Officer KPI Rating</dt>
                        <dd class="font-mono tabular-nums font-bold text-amber-glow">
                            {{ number_format($profile->kpi_rating ?? 5.0, 2) }} / 5.00
                        </dd>
                    </div>
                </dl>

                @include('operator.operator_profiles.duty-control')
            </x-ui.card>
        </div>

        <div class="lg:col-span-5 min-w-0">
            <x-ui.card title="Edit Contact Credentials" icon="users" class="h-full flex flex-col" padding="p-5 flex flex-1 flex-col" :telemetry-code="null">
                <form method="POST" action="{{ route('operator.profile.update') }}" class="flex flex-1 flex-col gap-4">
                    @csrf
                    @method('PUT')

                    <x-ui.input
                        name="name"
                        label="Officer Full Name"
                        :value="old('name', $user->name)"
                        :error="$errors->first('name')"
                        required
                    />

                    <x-ui.input
                        id="operator-email-display"
                        type="email"
                        label="Email Address (Login)"
                        :value="$user->email"
                        disabled
                        class="opacity-70 cursor-not-allowed"
                    />

                    <x-ui.input
                        name="phone"
                        label="Emergency Dispatch Mobile Phone"
                        :value="old('phone', $user->phone)"
                        :error="$errors->first('phone')"
                        required
                    />

                    <div class="mt-auto pt-2">
                        <x-ui.button type="submit" variant="primary" size="md" icon="check">
                            Update Contact Info
                        </x-ui.button>
                    </div>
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
