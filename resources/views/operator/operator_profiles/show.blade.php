@extends('layouts.dashboard')

@section('title', 'Terminal Officer Profile')
@section('align-dashboard-content', '1')
@section('cockpit-viewport', 'lg:h-dvh lg:overflow-hidden')

@section('content')
@php
    $isOnDuty = $profile->is_on_duty ?? true;
    $hubName = app(\App\Modules\Shared\Services\CountryDirectoryService::class)->formatHubLabel($profile?->hub);
@endphp

<div class="grid min-h-0 flex-1 grid-cols-1 items-stretch gap-3 lg:grid-cols-12 lg:grid-rows-[minmax(0,1.08fr)_minmax(0,0.92fr)]">
    <div class="min-h-0 min-w-0 lg:col-span-7">
        <x-ui.card title="Field Officer Identification" icon="shield" class="flex h-full min-h-0 flex-col" padding="p-4 flex flex-1 flex-col gap-3 min-h-0 overflow-y-auto">
            <x-slot:actions>
                <x-ui.badge :tone="$isOnDuty ? 'emerald' : 'slate'" size="sm" dot>
                    {{ $isOnDuty ? 'ON DUTY' : 'OFF DUTY' }}
                </x-ui.badge>
            </x-slot:actions>

            <dl class="grid grid-cols-1 gap-2.5 text-xs sm:grid-cols-2">
                <div class="fc-surface-elevated flex items-center justify-between gap-2 p-3">
                    <dt class="text-ink-muted">Employee ID</dt>
                    <dd class="font-mono text-sm font-bold text-ink-primary tabular-nums">{{ $profile->employee_id ?? 'OPS-JKT-001' }}</dd>
                </div>
                <div class="fc-surface-elevated flex items-center justify-between gap-2 p-3">
                    <dt class="text-ink-muted">Assigned Hub / Port</dt>
                    <dd class="font-semibold text-ink-primary text-right truncate">{{ $hubName ?: '—' }}</dd>
                </div>
                <div class="fc-surface-elevated flex items-center justify-between gap-2 p-3">
                    <dt class="text-ink-muted">Operational Role Tier</dt>
                    <dd><x-ui.badge tone="indigo" size="xs">{{ $profile->role_tier ?? 'OPERATOR_INTERNATIONAL' }}</x-ui.badge></dd>
                </div>
                <div class="fc-surface-elevated flex items-center justify-between gap-2 p-3">
                    <dt class="text-ink-muted">Officer KPI Rating</dt>
                    <dd class="font-mono tabular-nums font-bold text-amber-glow">{{ number_format($profile->kpi_rating ?? 5.0, 2) }} / 5.00</dd>
                </div>
            </dl>

            <div class="mt-auto">
                @include('operator.operator_profiles.duty-control')
            </div>
        </x-ui.card>
    </div>

    <div class="min-h-0 min-w-0 lg:col-span-5">
        <x-ui.card title="Edit Contact Credentials" icon="users" class="flex h-full min-h-0 flex-col" padding="p-4 flex flex-1 flex-col min-h-0 overflow-y-auto">
            <form method="POST" action="{{ route('operator.profile.update') }}" class="flex flex-1 flex-col gap-3">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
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

                    <div class="sm:col-span-2">
                        <x-ui.input
                            name="phone"
                            label="Emergency Dispatch Mobile Phone"
                            :value="old('phone', $user->phone)"
                            :error="$errors->first('phone')"
                            required
                        />
                    </div>
                </div>

                <div class="mt-auto pt-1">
                    <x-ui.button type="submit" variant="primary" size="sm" icon="check">
                        Update Contact Info
                    </x-ui.button>
                </div>
            </form>
        </x-ui.card>
    </div>

    <x-ui.change-password-card role="operator" class="h-full min-h-0 lg:col-span-7" />
    <x-ui.notification-preferences-card role="operator" :user="$user" class="h-full min-h-0 lg:col-span-5" />
</div>
@endsection
