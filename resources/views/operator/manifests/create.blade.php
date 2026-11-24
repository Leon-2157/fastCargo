@extends('layouts.dashboard')

@section('title', 'Create New Voyage Manifest')

@section('content')
<div class="space-y-5 min-w-0">
    <x-layout.page-header
        title="Initiate Voyage Manifest"
        subtitle="Define corridor haulage schedule, assign carrier/vessel name and voyage identification."
        badge="PREPARING"
        badge-tone="amber"
    >
        <x-slot:breadcrumbs>
            <a href="{{ route('operator.manifests.index') }}" class="inline-flex min-h-[44px] sm:min-h-0 items-center hover:text-cyan-glow transition">Manifests</a>
            <span aria-hidden="true">/</span>
            <span class="text-ink-primary">New Manifest</span>
        </x-slot:breadcrumbs>
        <x-slot:actions>
            <x-ui.button :href="route('operator.manifests.index')" variant="secondary" size="sm">
                Back to Manifests
            </x-ui.button>
        </x-slot:actions>
    </x-layout.page-header>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start min-w-0">
        <div class="lg:col-span-8 min-w-0">
            <x-ui.card title="Manifest Identification & Corridor" icon="ship">
                <form method="POST" action="{{ route('operator.manifests.store') }}" class="space-y-4">
                    @csrf
                    @include('operator.manifests.partials.schedule-fields')

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <x-ui.select
                            name="origin_port_id"
                            label="Origin Hub (Port)"
                            :error="$errors->first('origin_port_id')"
                            required
                        >
                            @foreach ($ports as $port)
                                <option value="{{ $port->id }}" @selected(old('origin_port_id') === $port->id)>
                                    [{{ $port->id }}] {{ $port->name }} ({{ $port->city }}, {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($port->country_code) }})
                                </option>
                            @endforeach
                        </x-ui.select>

                        <x-ui.select
                            name="destination_port_id"
                            label="Destination Hub (Port)"
                            :error="$errors->first('destination_port_id')"
                            required
                        >
                            @foreach ($ports as $port)
                                <option value="{{ $port->id }}" @selected(old('destination_port_id') === $port->id)>
                                    [{{ $port->id }}] {{ $port->name }} ({{ $port->city }}, {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($port->country_code) }})
                                </option>
                            @endforeach
                        </x-ui.select>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-4">
                        <div class="sm:col-span-8">
                            <x-ui.input
                                name="vessel_or_vehicle_name"
                                label="Vessel / Aircraft / Vehicle Name"
                                :value="old('vessel_or_vehicle_name', 'MV Nusantara Express')"
                                placeholder="e.g. MV Nusantara Express, B777F, Cross-Border Trailer #08"
                                :error="$errors->first('vessel_or_vehicle_name')"
                                required
                            />
                        </div>
                        <div class="sm:col-span-4">
                            <x-ui.input
                                name="voyage_number"
                                label="Voyage / Flight #"
                                :value="old('voyage_number', 'VOY-' . rand(100, 999) . 'E')"
                                placeholder="e.g. VOY-408E, GA-882"
                                class="font-mono"
                                :error="$errors->first('voyage_number')"
                                required
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <x-ui.input
                            type="datetime-local"
                            name="departure_eta"
                            label="Estimated Departure (ETD)"
                            :value="old('departure_eta', now()->addHours(6)->format('Y-m-d\TH:i'))"
                            class="font-mono tabular-nums"
                            :error="$errors->first('departure_eta')"
                            required
                        />
                        <x-ui.input
                            type="datetime-local"
                            name="arrival_eta"
                            label="Estimated Arrival (ETA)"
                            :value="old('arrival_eta', now()->addDays(2)->format('Y-m-d\TH:i'))"
                            class="font-mono tabular-nums"
                            :error="$errors->first('arrival_eta')"
                            required
                        />
                    </div>

                    <div class="pt-2">
                        <x-ui.button type="submit" variant="amber" size="md" icon="check">
                            Save &amp; Open Manifest Builder
                        </x-ui.button>
                    </div>
                </form>
            </x-ui.card>
        </div>

        <div class="lg:col-span-4 min-w-0">
            <x-ui.card title="Manifest Security Standards" icon="shield">
                <div class="space-y-3 text-xs text-ink-secondary leading-relaxed">
                    <p>
                        A Manifest acts as the legal consolidated master bill of lading for all loaded container serials and loose freight.
                    </p>
                    <ul class="space-y-2 list-disc pl-4 text-ink-muted">
                        <li>Once locked &amp; sealed, container serial numbers and security seals cannot be modified without an authorized Admin supervisor override.</li>
                        <li>All allocated consignments automatically transition to <code class="font-mono text-cyan-glow">GATE_IN</code> status.</li>
                        <li>Real-time WebSocket AIS telemetry tracks the active vessel coordinate stream.</li>
                    </ul>
                </div>
            </x-ui.card>
        </div>
    </div>
</div>
@endsection
