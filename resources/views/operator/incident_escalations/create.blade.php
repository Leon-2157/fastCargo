@extends('layouts.dashboard')

@section('title', __('File Incident Escalation'))

@section('content')
@if (!$booking)
    <x-ui.card :heading-level="2" :title="__('File Incident')">
        @if ($bookings->isEmpty())
            <p>{{ __('No paid shipments are available for incident reporting.') }}</p>
        @else
            <form method="GET" action="{{ route('operator.incidents.create') }}" class="flex flex-wrap items-end gap-3">
                <x-ui.select name="booking" :label="__('Select Consignment')"
                    :options="$bookings->pluck('tracking_number', 'id')->all()" required />
                <x-ui.button type="submit">{{ __('Continue') }}</x-ui.button>
            </form>
        @endif
    </x-ui.card>
@else
@php
    $origId = $booking->route?->origin_port_id ?? $booking->origin_hub_id ?? 'ORIG';
    $destId = $booking->route?->destination_port_id ?? $booking->destination_hub_id ?? 'DEST';
@endphp

<div class="w-full min-w-0 space-y-5">
    {{-- Compact Obsidian Sub-Header --}}
    <header class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] px-4 py-4 sm:px-5 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 min-w-0">
        <div class="space-y-1.5 min-w-0">
            <nav aria-label="{{ __('Breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-xs min-w-0">
                <a
                    href="{{ route('operator.bookings.show', $booking->id) }}"
                    class="inline-flex min-h-[44px] sm:min-h-[36px] items-center gap-1.5 rounded-full bg-[#13161B] border border-white/[0.10] hover:border-[#1A73FF]/60 px-3.5 py-1.5 font-mono font-semibold text-[#F3F4F6] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                >
                    <span aria-hidden="true">&larr;</span>
                    <span class="tabular-nums">{{ $booking->tracking_number }}</span>
                </a>
                <span class="text-[#A1A7B3]" aria-hidden="true">/</span>
                <span class="font-medium text-[#A1A7B3]">{{ __('File Incident') }}</span>
            </nav>

            <div class="min-w-0">
                <h1 class="font-display text-lg sm:text-xl font-bold tracking-tight text-[#F3F4F6]">
                    {{ __('File Incident: :tracking', ['tracking' => $booking->tracking_number]) }}
                </h1>
                <p class="mt-0.5 text-xs text-[#A1A7B3] break-words">
                    {{ __('Corridor: :origin → :destination', ['origin' => $origId, 'destination' => $destId]) }}
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <x-ui.badge tone="crimson" size="md" dot>
                {{ __('ADMIN ESCALATION') }}
            </x-ui.badge>
        </div>
    </header>

    {{-- Pattern C: 2-Column Obsidian Bento Form --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start min-w-0">
        <div class="lg:col-span-8 min-w-0">
            <section class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] p-5 sm:p-6 space-y-5 min-w-0">
                <div class="flex items-center gap-3 border-b border-white/[0.07] pb-4 min-w-0">
                    <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-[#EF4444]/35 bg-[#EF4444]/14 text-[#F87171]">
                        <x-icon name="alert" :size="18" />
                    </span>
                    <div class="min-w-0">
                        <h2 class="font-display text-base font-semibold text-[#F3F4F6] leading-snug">
                            {{ __('Incident Report Ticket') }}
                        </h2>
                        <p class="mt-0.5 text-xs text-[#A1A7B3]">
                            {{ __('Submit operational exception details and optional photo proof for Admin Governance adjudication.') }}
                        </p>
                    </div>
                </div>

                <form method="POST" action="{{ route('operator.incidents.store') }}" enctype="multipart/form-data" class="space-y-4">
                    @csrf
                    <input type="hidden" name="cargo_booking_id" value="{{ $booking->id }}">

                    @if ($errors->has('cargo_booking_id'))
                        <x-ui.alert type="danger">{{ $errors->first('cargo_booking_id') }}</x-ui.alert>
                    @endif

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 min-w-0">
                        <x-ui.select
                            name="incident_type"
                            :label="__('Incident Classification')"
                            :error="$errors->first('incident_type')"
                            class="bg-[#13161B]"
                            required
                        >
                            <option value="WEATHER_HOLD" @selected(old('incident_type') === 'WEATHER_HOLD')>{{ __('WEATHER_HOLD (Cyclone, High Swell, Severe Storm Delay)') }}</option>
                            <option value="FIELD_COST" @selected(old('incident_type') === 'FIELD_COST')>{{ __('FIELD_COST (Emergency Port Handling / Demurrage Fee)') }}</option>
                            <option value="DAMAGE_CLAIM" @selected(old('incident_type') === 'DAMAGE_CLAIM')>{{ __('DAMAGE_CLAIM (Physical Container or Cargo Packaging Damage)') }}</option>
                            <option value="SLA_BREACH" @selected(old('incident_type') === 'SLA_BREACH')>{{ __('SLA_BREACH (Customs Red Channel Prolonged Hold)') }}</option>
                            @foreach (['CUSTOMS_HOLD', 'WEATHER_DELAY', 'PORT_CONGESTION', 'DAMAGED', 'MISROUTED', 'DOCUMENTATION_ISSUE', 'SCHEDULE_CHANGE'] as $type)
                                <option value="{{ $type }}" @selected(old('incident_type') === $type)>{{ __(str_replace('_', ' ', $type)) }}</option>
                            @endforeach
                        </x-ui.select>
                        <x-ui.select name="severity" :label="__('Severity')"
                            :options="['LOW' => __('LOW'), 'MEDIUM' => __('MEDIUM'), 'HIGH' => __('HIGH')]"
                            :selected="old('severity', 'MEDIUM')" :error="$errors->first('severity')" />

                        <x-ui.input
                            type="number"
                            step="1"
                            max="999999999999"
                            min="0"
                            name="requested_amount"
                            :label="__('Emergency Requested Amount (IDR, if applicable)')"
                            :value="old('requested_amount', 0)"
                            :placeholder="__('0 if no cost impact')"
                            class="font-mono tabular-nums bg-[#13161B]"
                            :error="$errors->first('requested_amount')"
                        />
                    </div>

                    <x-ui.input
                        type="textarea"
                        name="description"
                        :label="__('Official Incident Rationale / BAP Description')"
                        rows="5"
                        :value="old('description')"
                        :placeholder="__('Detailed statement explaining circumstances, exact coordinates or port berth, and remedial measures requested...')"
                        class="bg-[#13161B]"
                        :error="$errors->first('description')"
                        required
                    />

                    <div class="rounded-xl bg-[#13161B] border border-dashed border-white/[0.14] p-4 space-y-2 min-w-0">
                        <label for="incidentPhotoInput" class="fc-label text-[#F3F4F6] mb-0">
                            {{ __('Optional Cargo Damage / Condition Photo (JPEG/PNG/WebP, max 2MB)') }}
                        </label>
                        <input
                            id="incidentPhotoInput"
                            type="file"
                            name="photo"
                            accept="image/jpeg,image/png,image/webp"
                            class="fc-input min-h-[44px] w-full bg-[#0B0D10] text-xs file:mr-3 file:rounded-full file:border-0 file:bg-[#1A73FF]/15 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-[#60A5FA] hover:file:bg-[#1A73FF]/25"
                        >
                        <p class="text-xs text-[#A1A7B3]">
                            {{ __('Attach JPEG, PNG, or WebP up to 2MB.') }}
                        </p>
                        @error('photo')
                            <p role="alert" class="mt-1 text-xs font-medium text-[#FCA5A5]">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="pt-2 flex flex-col sm:flex-row sm:items-center gap-3">
                        <button
                            type="submit"
                            class="min-h-[48px] inline-flex items-center justify-center gap-2 rounded-full bg-[#1A73FF] hover:bg-[#1461DB] px-6 py-2.5 text-sm font-semibold text-white shadow-[0_6px_18px_-6px_rgba(26,115,255,0.60)] transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                        >
                            <x-icon name="send" :size="16" />
                            <span>{{ __('Submit Escalation to Admin Governance') }}</span>
                        </button>

                        <a
                            href="{{ route('operator.bookings.show', $booking->id) }}"
                            class="min-h-[48px] inline-flex items-center justify-center rounded-full bg-[#13161B] border border-white/[0.12] hover:border-white/[0.24] hover:bg-[#1A1E26] px-5 py-2.5 text-xs font-semibold text-[#F3F4F6] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                        >
                            {{ __('Cancel') }}
                        </a>
                    </div>
                </form>
            </section>
        </div>

        <aside class="lg:col-span-4 space-y-4 min-w-0">
            <section class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] p-5 space-y-4 min-w-0">
                <div class="flex items-center gap-2.5 border-b border-white/[0.07] pb-3 min-w-0">
                    <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-[#1A73FF]/35 bg-[#1A73FF]/12 text-[#60A5FA]">
                        <x-icon name="box" :size="16" />
                    </span>
                    <h2 class="font-display text-sm font-semibold text-[#F3F4F6]">
                        {{ __('Consignment Context') }}
                    </h2>
                </div>

                <dl class="space-y-3 text-xs">
                    <div class="rounded-xl bg-[#13161B] border border-white/[0.08] p-3">
                        <dt class="text-[#A1A7B3]">{{ __('Tracking Number') }}</dt>
                        <dd class="mt-1 font-mono font-bold text-[#60A5FA] tabular-nums">{{ $booking->tracking_number }}</dd>
                    </div>
                    <div class="rounded-xl bg-[#13161B] border border-white/[0.08] p-3">
                        <dt class="text-[#A1A7B3]">{{ __('Corridor') }}</dt>
                        <dd class="mt-1 font-mono font-semibold text-[#F3F4F6]">{{ $origId }} &rarr; {{ $destId }}</dd>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="rounded-xl bg-[#13161B] border border-white/[0.08] p-3">
                            <dt class="text-[#A1A7B3]">{{ __('Cargo Status') }}</dt>
                            <dd class="mt-1.5">
                                <x-ui.badge :status="$booking->cargo_status" size="xs" dot>{{ __(str_replace('_', ' ', (string) $booking->cargo_status)) }}</x-ui.badge>
                            </dd>
                        </div>
                        <div class="rounded-xl bg-[#13161B] border border-white/[0.08] p-3">
                            <dt class="text-[#A1A7B3]">{{ __('Gross Weight') }}</dt>
                            <dd class="mt-1 font-mono font-semibold text-[#F3F4F6] tabular-nums">{{ number_format((float) $booking->total_weight_kg, 1) }} kg</dd>
                        </div>
                    </div>
                </dl>
            </section>

            <section class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] p-5 space-y-3 min-w-0">
                <div class="flex items-center gap-2.5 border-b border-white/[0.07] pb-3 min-w-0">
                    <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-[#F59E0B]/35 bg-[#F59E0B]/12 text-[#FBBF24]">
                        <x-icon name="shield" :size="16" />
                    </span>
                    <h2 class="font-display text-sm font-semibold text-[#F3F4F6]">
                        {{ __('Escalation Protocol') }}
                    </h2>
                </div>

                <div class="space-y-3 text-xs text-[#A1A7B3] leading-relaxed">
                    <div class="rounded-xl bg-[#13161B] border border-[#EF4444]/30 p-3.5 text-[#F3F4F6]">
                        {!! __('Filing :weather or :damage places an operational hold on the consignment and dispatches an automated notification.', ['weather' => '<code class="font-mono text-[#F87171]">WEATHER_HOLD</code>', 'damage' => '<code class="font-mono text-[#F87171]">DAMAGE_CLAIM</code>']) !!}
                    </div>
                    <p class="text-[#A1A7B3]">
                        {{ __('Admin Governance reviews requested emergency field costs against the active Escrow Ledger.') }}
                    </p>
                </div>
            </section>
        </aside>
    </div>
</div>
@endif
@endsection
