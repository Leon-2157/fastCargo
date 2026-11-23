@extends('layouts.dashboard')

@section('title', 'File Incident Escalation')

@section('content')
@php
    $origId = $booking->route?->origin_port_id ?? $booking->origin_hub_id ?? 'ORIG';
    $destId = $booking->route?->destination_port_id ?? $booking->destination_hub_id ?? 'DEST';
@endphp

<div class="space-y-5 min-w-0">
    <x-layout.page-header
        :title="'File Incident: ' . $booking->tracking_number"
        :subtitle="'Corridor: ' . $origId . ' → ' . $destId"
        badge="ADMIN ESCALATION"
        badge-tone="crimson"
    >
        <x-slot:breadcrumbs>
            <a href="{{ route('operator.bookings.show', $booking->id) }}" class="inline-flex min-h-[44px] sm:min-h-0 items-center hover:text-cyan-glow transition">{{ $booking->tracking_number }}</a>
            <span aria-hidden="true">/</span>
            <span class="text-ink-primary">File Incident</span>
        </x-slot:breadcrumbs>
        <x-slot:actions>
            <x-ui.button :href="route('operator.bookings.show', $booking->id)" variant="secondary" size="sm">
                Back to Consignment
            </x-ui.button>
        </x-slot:actions>
    </x-layout.page-header>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start min-w-0">
        <div class="lg:col-span-8 min-w-0">
            <x-ui.card title="Incident Report Ticket" icon="alert">
                <form method="POST" action="{{ route('operator.incidents.store') }}" enctype="multipart/form-data" class="space-y-4">
                    @csrf
                    <input type="hidden" name="cargo_booking_id" value="{{ $booking->id }}">

                    @if ($errors->has('cargo_booking_id'))
                        <x-ui.alert type="danger">{{ $errors->first('cargo_booking_id') }}</x-ui.alert>
                    @endif

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <x-ui.select
                            name="incident_type"
                            label="Incident Classification"
                            :error="$errors->first('incident_type')"
                            required
                        >
                            <option value="WEATHER_HOLD" @selected(old('incident_type') === 'WEATHER_HOLD')>WEATHER_HOLD (Cyclone, High Swell, Severe Storm Delay)</option>
                            <option value="FIELD_COST" @selected(old('incident_type') === 'FIELD_COST')>FIELD_COST (Emergency Port Handling / Demurrage Fee)</option>
                            <option value="DAMAGE_CLAIM" @selected(old('incident_type') === 'DAMAGE_CLAIM')>DAMAGE_CLAIM (Physical Container or Cargo Packaging Damage)</option>
                            <option value="SLA_BREACH" @selected(old('incident_type') === 'SLA_BREACH')>SLA_BREACH (Customs Red Channel Prolonged Hold)</option>
                        </x-ui.select>

                        <x-ui.input
                            type="number"
                            step="10000"
                            name="requested_amount"
                            label="Emergency Requested Amount (IDR, if applicable)"
                            :value="old('requested_amount', 0)"
                            placeholder="0 if no cost impact"
                            class="font-mono tabular-nums"
                            :error="$errors->first('requested_amount')"
                        />
                    </div>

                    <x-ui.input
                        type="textarea"
                        name="description"
                        label="Official Incident Rationale / BAP Description"
                        rows="4"
                        :value="old('description')"
                        placeholder="Detailed statement explaining circumstances, exact coordinates or port berth, and remedial measures requested..."
                        :error="$errors->first('description')"
                        required
                    />

                    <div>
                        <label for="incidentPhotoInput" class="fc-label">Optional Cargo Damage / Condition Photo (JPEG/PNG/WebP, max 2MB)</label>
                        <input id="incidentPhotoInput" type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="fc-input min-h-[44px] text-xs">
                        @error('photo')<p role="alert" class="mt-1 text-xs text-crimson-glow">{{ $message }}</p>@enderror
                    </div>

                    <x-ui.button type="submit" variant="danger" size="md" icon="send">
                        Submit Escalation to Admin Governance
                    </x-ui.button>
                </form>
            </x-ui.card>
        </div>

        <div class="lg:col-span-4 min-w-0">
            <x-ui.card title="Escalation Protocol" icon="shield">
                <div class="space-y-2.5 text-xs text-ink-secondary leading-relaxed">
                    <p>Filing <code class="font-mono text-crimson-glow">WEATHER_HOLD</code> or <code class="font-mono text-crimson-glow">DAMAGE_CLAIM</code> places an operational hold on the consignment and dispatches an automated notification.</p>
                    <p class="text-ink-muted">Admin Governance reviews requested emergency field costs against the active Escrow Ledger.</p>
                </div>
            </x-ui.card>
        </div>
    </div>
</div>
@endsection
