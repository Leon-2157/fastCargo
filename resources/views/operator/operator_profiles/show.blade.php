@extends('layouts.dashboard')

@section('title', 'Terminal Officer Profile')

@section('content')
@php
    $isOnDuty = $profile->is_on_duty ?? true;
    $hubCode = $profile->assigned_hub_id ?? 'IDJKT';
    $hubName = $profile?->hub?->name ?? 'Assigned Terminal Hub';
@endphp

<div class="space-y-5 min-w-0">
    <x-layout.page-header
        title="Terminal Officer Profile & Duty Station"
        subtitle="Assigned terminal, operational credentials, and station duty status."
        :badge="$isOnDuty ? 'ON DUTY' : 'OFF DUTY'"
        :badge-tone="$isOnDuty ? 'emerald' : 'slate'"
    />

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start min-w-0">
        <div class="lg:col-span-6 min-w-0">
            <x-ui.card title="Field Officer Identification" icon="shield">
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
                            <span class="font-mono text-cyan-glow">{{ $hubCode }}</span> — {{ $hubName }}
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

                <form method="POST" action="{{ route('operator.profile.duty') }}" class="mt-5">
                    @csrf
                    <x-ui.button
                        type="submit"
                        :variant="$isOnDuty ? 'danger' : 'emerald'"
                        size="md"
                        class="w-full"
                    >
                        {{ $isOnDuty ? 'Clock Out / Go OFF DUTY' : 'Clock In / Start Active Station DUTY' }}
                    </x-ui.button>
                </form>
            </x-ui.card>
        </div>

        <div class="lg:col-span-6 min-w-0">
            <x-ui.card title="Edit Contact Credentials" icon="users">
                <form method="POST" action="{{ route('operator.profile.update') }}" class="space-y-4">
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

                    <div class="pt-2">
                        <x-ui.button type="submit" variant="primary" size="md" icon="check">
                            Update Contact Info
                        </x-ui.button>
                    </div>
                </form>
            </x-ui.card>

            <div class="mt-5">
                <x-ui.notification-preferences-card role="operator" :user="$user" />
            </div>
        </div>
    </div>
</div>
<div class="mt-5"><x-ui.active-sessions role="operator" /></div>
@endsection
