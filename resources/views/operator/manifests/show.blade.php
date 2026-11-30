@extends('layouts.dashboard')

@section('title', __('Manifest: :number', ['number' => $manifest->manifest_number]))

@section('content')
@php
    $tz = app(\App\Modules\Shared\Services\UserTimezoneService::class);
    $opUser = auth('operator')->user();
    $tzName = $tz->resolve($opUser);
    $statusTone = match ($manifest->status) {
        'PREPARING', 'OPEN', 'SCHEDULED' => 'amber',
        'LOCKED_SEALED' => 'indigo',
        'SAILING' => 'cyan',
        'ARRIVED', 'UNLOADED' => 'emerald',
        default => 'slate',
    };
    $isOpenForLoading = in_array($manifest->status, \App\Modules\Shared\Models\OpsManifest::LOADING_STATUSES, true);
    $isOriginDesk = (bool) ($isOriginOperator ?? false);
    $hasScheduleErrors = $errors->hasAny([
        'vessel_or_vehicle_name',
        'voyage_number',
        'departure_eta',
        'arrival_eta',
        'cut_off_at',
        'max_weight_kg',
        'max_volume_cbm',
        'segregation_type',
    ]);
    $cutOffDisplay = $manifest->cut_off_at ? $tz->format($manifest->cut_off_at, $opUser, 'd M Y, H:i') : null;
    $etdDisplay = $manifest->departure_eta ? $tz->format($manifest->departure_eta, $opUser, 'd M Y, H:i') : '-';
    $etaDisplay = $manifest->arrival_eta ? $tz->format($manifest->arrival_eta, $opUser, 'd M Y, H:i') : '-';
@endphp

<div class="w-full min-w-0 space-y-5">
    @error('manifest')
        <x-ui.alert type="error" :dismissible="false">{{ $message }}</x-ui.alert>
    @enderror

    {{-- Compact Single-Row Breadcrumb Sub-Header --}}
    <header class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] px-4 py-3 sm:px-5 flex flex-wrap items-center justify-between gap-3 min-w-0">
        <div class="flex flex-wrap items-center gap-2 min-w-0">
            <a
                href="{{ route('operator.manifests.index') }}"
                class="inline-flex min-h-[44px] sm:min-h-[36px] items-center gap-1.5 text-xs font-medium text-[#A1A7B3] hover:text-[#F3F4F6] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF] rounded-lg px-1.5 -ml-1.5"
            >
                <span aria-hidden="true">&larr;</span>
                <span>{{ __('Manifests') }}</span>
            </a>
            <span class="text-[#7C8494]" aria-hidden="true">/</span>
            <h1 class="font-mono text-sm sm:text-base font-bold tracking-tight text-[#F3F4F6] tabular-nums truncate">
                {{ $manifest->manifest_number }}
            </h1>
            <span class="hidden sm:inline text-xs text-[#A1A7B3] truncate">
                &middot; {{ $manifest->vessel_or_vehicle_name }} ({{ $manifest->voyage_number }})
            </span>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            @if (! empty($canBroadcastGps))
                <span class="inline-flex items-center gap-1.5">
                    <span data-gps-live-indicator class="hidden h-2 w-2 rounded-full bg-[#22C55E] ais-live-dot" aria-hidden="true"></span>
                    <x-ui.button
                        type="button"
                        variant="secondary"
                        size="sm"
                        icon="crosshair"
                        data-gps-push-url="{{ route('operator.manifests.gps-push', $manifest->id, false) }}"
                        aria-pressed="false"
                    >
                        <span data-gps-btn-label>{{ __('Broadcast Manifest GPS') }}</span>
                    </x-ui.button>
                </span>
            @endif

            @if ($isOriginDesk && $isOpenForLoading)
                <button
                    type="button"
                    id="toggleManifestEditBtn"
                    aria-expanded="{{ $hasScheduleErrors ? 'true' : 'false' }}"
                    aria-controls="editManifestSchedulePanel"
                    class="min-h-[40px] sm:min-h-[34px] inline-flex items-center justify-center gap-1.5 rounded-full bg-[#13161B] border border-white/[0.12] hover:border-[#1A73FF]/60 px-3.5 py-1 text-xs font-semibold text-[#F3F4F6] transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                >
                    <x-icon name="clock" :size="14" />
                    <span>{{ __('Edit Schedule') }}</span>
                </button>

                @if ($manifest->manifestItems->isEmpty())
                    <form
                        method="POST"
                        action="{{ route('operator.manifests.destroy', $manifest->id) }}"
                        onsubmit="return confirm({{ json_encode(__('Cancel and delete this empty open manifest?')) }});"
                        class="inline-flex"
                    >
                        @csrf
                        @method('DELETE')
                        <button
                            type="submit"
                            class="min-h-[40px] sm:min-h-[34px] inline-flex items-center justify-center gap-1.5 rounded-full bg-[#EF4444]/14 border border-[#EF4444]/40 hover:bg-[#EF4444] px-3.5 py-1 text-xs font-semibold text-[#FCA5A5] hover:text-white transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#EF4444]"
                        >
                            <x-icon name="close" :size="14" />
                            <span>{{ __('Cancel Manifest') }}</span>
                        </button>
                    </form>
                @endif
            @endif

            @if ($manifest->transport_mode)
                <span class="inline-flex items-center rounded-full bg-[#13161B] border border-white/[0.10] px-3 py-1 font-mono text-xs font-semibold text-[#A1A7B3]">
                    {{ __($manifest->transport_mode) }}
                </span>
            @endif
            <x-ui.badge :tone="$statusTone" size="md" dot>
                {{ __(str_replace('_', ' ', (string) $manifest->status)) }}
            </x-ui.badge>
        </div>
    </header>
    @if ($departureForecast)
        <x-ui.card :title="__('Departure forecast')">
            @if ($departureForecast['available'])
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-ink-muted">{{ __('Forecast valid at') }}</dt>
                        <dd>{{ $manifest->originPort->name }} · {{ $departureForecast['time']->copy()->tz($tzName)->format('d M Y, H:i T') }}</dd>
                    </div>
                    <div>
                        <dt class="text-ink-muted">{{ __('Condition') }}</dt>
                        <dd>{{ $departureForecast['condition'] }}</dd>
                    </div>
                    <div>
                        <dt class="text-ink-muted">{{ __('Forecast source') }}</dt>
                        <dd><a class="text-cyan-glow underline" href="https://openweathermap.org/">{{ $departureForecast['source'] }}</a></dd>
                    </div>
                    <div>
                        <dt class="text-ink-muted">{{ __('Forecast retrieved at') }}</dt>
                        <dd>{{ app(\App\Modules\Shared\Services\UserTimezoneService::class)->format($departureForecast['fetched_at'], auth('operator')->user(), 'd M Y, H:i T') }}</dd>
                    </div>
                </dl>
                @if (is_numeric($departureForecast['wind']))
                    <p>{{ __('Wind speed') }} · {{ $departureForecast['wind'] }} m/s</p>
                @endif
                @if ($departureForecast['rain_probability'] !== null)
                    <p>{{ __('Precipitation probability') }} · {{ $departureForecast['rain_probability'] }}%</p>
                @endif
                <p class="mt-3 text-sm text-ink-muted">{{ __('Confirm any operational impact before updating the manifest schedule.') }}</p>
            @else
                <p>{{ __('weather.' . $departureForecast['reason']) }}</p>
            @endif
        </x-ui.card>
    @endif

    @if ($isOriginDesk && $isOpenForLoading)
        <section
            id="editManifestSchedulePanel"
            class="{{ $hasScheduleErrors ? '' : 'hidden' }} rounded-2xl bg-[#0B0D10] border border-white/[0.08] p-5 space-y-4 min-w-0"
            aria-label="{{ __('Edit Manifest Schedule & Capacity') }}"
        >
            <header class="flex items-center justify-between gap-2 border-b border-white/[0.07] pb-3">
                <h2 class="font-display text-sm sm:text-base font-semibold text-[#F3F4F6]">
                    {{ __('Edit Schedule & Capacity') }}
                </h2>
                <span class="font-mono text-[11px] text-[#A1A7B3]">{{ $tzName }}</span>
            </header>

            <form method="POST" action="{{ route('operator.manifests.update', $manifest->id) }}" class="space-y-4">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <x-ui.input
                        name="vessel_or_vehicle_name"
                        :label="__('Carrier / Vessel Name')"
                        :value="old('vessel_or_vehicle_name', $manifest->vessel_or_vehicle_name)"
                        :error="$errors->first('vessel_or_vehicle_name')"
                        class="bg-[#13161B]"
                        required
                    />
                    <x-ui.input
                        name="voyage_number"
                        :label="__('Voyage / Trip #')"
                        :value="old('voyage_number', $manifest->voyage_number)"
                        :error="$errors->first('voyage_number')"
                        class="bg-[#13161B] font-mono"
                        required
                    />
                    <x-ui.input
                        type="number"
                        name="max_weight_kg"
                        :label="__('Weight limit (kg)')"
                        :value="old('max_weight_kg', $manifest->max_weight_kg)"
                        min="0.01"
                        step="0.01"
                        :error="$errors->first('max_weight_kg')"
                        class="bg-[#13161B] font-mono tabular-nums"
                        required
                    />
                    <x-ui.input
                        type="number"
                        name="max_volume_cbm"
                        :label="__('Volume limit (cbm)')"
                        :value="old('max_volume_cbm', $manifest->max_volume_cbm)"
                        min="0.01"
                        step="0.01"
                        :error="$errors->first('max_volume_cbm')"
                        class="bg-[#13161B] font-mono tabular-nums"
                        required
                    />
                    <x-ui.select
                        name="segregation_type"
                        :label="__('Cargo segregation')"
                        :error="$errors->first('segregation_type')"
                        class="bg-[#13161B]"
                    >
                        @foreach (\App\Modules\Shared\Services\ManifestCapacityService::SEGREGATIONS as $segregation)
                            <option value="{{ $segregation }}" @selected(old('segregation_type', $manifest->segregation_type) === $segregation)>
                                {{ __(str_replace('_', ' ', (string) $segregation)) }}
                            </option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.input
                        type="datetime-local"
                        name="cut_off_at"
                        :label="__('Load cut-off')"
                        :value="old('cut_off_at', $editCutOffLocal ?? '')"
                        :error="$errors->first('cut_off_at')"
                        class="bg-[#13161B] font-mono tabular-nums"
                    />
                    <x-ui.input
                        type="datetime-local"
                        name="departure_eta"
                        :label="__('Estimated Departure (ETD)')"
                        :value="old('departure_eta', $editEtdLocal ?? '')"
                        :error="$errors->first('departure_eta')"
                        class="bg-[#13161B] font-mono tabular-nums"
                        required
                    />
                    <x-ui.input
                        type="datetime-local"
                        name="arrival_eta"
                        :label="__('Estimated Arrival (ETA)')"
                        :value="old('arrival_eta', $editEtaLocal ?? '')"
                        :error="$errors->first('arrival_eta')"
                        class="bg-[#13161B] font-mono tabular-nums"
                        required
                    />
                </div>

                <div class="flex flex-wrap items-center gap-2 pt-1">
                    <x-ui.button type="submit" variant="primary" size="sm" icon="check">
                        {{ __('Save Schedule Changes') }}
                    </x-ui.button>
                </div>
            </form>
        </section>
    @endif

    {{-- Top 2-Column Capacity & Seal Controls --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 min-w-0">
        @include('operator.manifests.partials.capacity')
        @include('operator.manifests.partials.seal-controls')
    </div>

    {{-- Pattern C: 2-Column Obsidian Bento Detail & Allocation Workspace --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start min-w-0">
        <div class="lg:col-span-8 space-y-5 min-w-0">
            {{-- Voyage Corridor Schedule --}}
            <section class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] p-5 space-y-4 min-w-0" aria-label="{{ __('Voyage Corridor Schedule') }}">
                <header class="flex flex-wrap items-center justify-between gap-2 min-w-0">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-[#1A73FF]/35 bg-[#1A73FF]/12 text-[#60A5FA]">
                            <x-icon name="route" :size="16" />
                        </span>
                        <h2 class="font-display text-base font-semibold text-[#F3F4F6]">
                            {{ __('Voyage Corridor Schedule') }}
                        </h2>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        @if ($cutOffDisplay)
                            <span class="inline-flex items-center rounded-full bg-[#13161B] border border-white/[0.08] px-3 py-1 font-mono text-[11px] tabular-nums text-[#A1A7B3]">
                                {{ __('Cut-off:') }} {{ $cutOffDisplay }}
                            </span>
                        @endif
                        <x-ui.badge :tone="$statusTone" size="sm" dot>{{ __(str_replace('_', ' ', (string) $manifest->status)) }}</x-ui.badge>
                    </div>
                </header>

                <div class="grid grid-cols-1 sm:grid-cols-11 gap-3 items-center rounded-xl border border-white/[0.08] bg-[#13161B] p-4 text-center min-w-0">
                    <div class="sm:col-span-4 space-y-1 min-w-0">
                        <x-ui.badge tone="slate" size="xs" class="font-mono">{{ $manifest->origin_port_id }}</x-ui.badge>
                        <h3 class="font-display text-sm sm:text-base font-bold text-[#F3F4F6] truncate">
                            {{ $manifest->originPort?->name ?? $manifest->origin_port_id }}
                        </h3>
                        <p class="font-mono text-xs text-[#A1A7B3] tabular-nums">
                            {{ __('ETD:') }} {{ $etdDisplay }}
                        </p>
                    </div>
                    <div class="sm:col-span-3 flex flex-col items-center justify-center gap-1 min-w-0">
                        <span class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-[#1A73FF]/14 border border-[#1A73FF]/35 text-[#60A5FA]">
                            <x-icon name="ship" :size="18" />
                        </span>
                        <span class="font-mono text-[11px] uppercase tracking-wider text-[#A1A7B3] tabular-nums">
                            {{ $manifest->voyage_number }}
                        </span>
                    </div>
                    <div class="sm:col-span-4 space-y-1 min-w-0">
                        <x-ui.badge tone="cyan" size="xs" class="font-mono">{{ $manifest->destination_port_id }}</x-ui.badge>
                        <h3 class="font-display text-sm sm:text-base font-bold text-[#F3F4F6] truncate">
                            {{ $manifest->destinationPort?->name ?? $manifest->destination_port_id }}
                        </h3>
                        <p class="font-mono text-xs text-[#A1A7B3] tabular-nums">
                            {{ __('ETA:') }} {{ $etaDisplay }}
                        </p>
                    </div>
                </div>
            </section>

            {{-- Allocated Consignments Table --}}
            <section class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] overflow-hidden min-w-0" aria-label="{{ __('Allocated Consignments (:count)', ['count' => $manifest->manifestItems->count()]) }}">
                <header class="px-4 sm:px-5 py-4 border-b border-white/[0.07] flex flex-wrap items-center justify-between gap-2 min-w-0">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-[#1A73FF]/35 bg-[#1A73FF]/12 text-[#60A5FA]">
                            <x-icon name="box" :size="16" />
                        </span>
                        <h2 class="font-display text-base font-semibold text-[#F3F4F6]">
                            {{ __('Allocated Consignments (:count)', ['count' => $manifest->manifestItems->count()]) }}
                        </h2>
                    </div>
                </header>

                <x-ui.table dense card-mobile class="[&_.fc-table-wrap]:border-0 [&_.fc-table-wrap]:rounded-none">
                    <x-slot:head>
                        <tr>
                            <th>{{ __('Container Serial') }}</th>
                            <th>{{ __('Type') }}</th>
                            <th>{{ __('Security Seal') }}</th>
                            <th>{{ __('Booking Ref') }}</th>
                            <th>{{ __('Shipper') }}</th>
                            <th>{{ __('Status') }}</th>
                            @if ($isOriginDesk && $isOpenForLoading)
                                <th class="text-right">{{ __('Action') }}</th>
                            @endif
                        </tr>
                    </x-slot:head>

                    @forelse ($manifest->manifestItems as $item)
                        <tr>
                            <td data-label="{{ __('Container Serial') }}" class="font-mono font-semibold text-[#60A5FA] tabular-nums">
                                <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-[#7C8494] mb-0.5">{{ __('Container Serial') }}</span>
                                {{ $item->container_serial_number }}
                            </td>
                            <td data-label="{{ __('Type') }}">
                                <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-[#7C8494] mb-0.5">{{ __('Type') }}</span>
                                <x-ui.badge tone="slate" size="xs" class="font-mono">{{ __(str_replace('_', ' ', (string) $item->container_type)) }}</x-ui.badge>
                            </td>
                            <td data-label="{{ __('Security Seal') }}">
                                <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-[#7C8494] mb-0.5">{{ __('Security Seal') }}</span>
                                @if ($item->seal_number === 'PENDING_SEAL')
                                    <x-ui.badge tone="amber" size="xs">{{ __('PENDING LOCK') }}</x-ui.badge>
                                @else
                                    <x-ui.badge tone="crimson" size="xs" class="font-mono tabular-nums">{{ $item->seal_number }}</x-ui.badge>
                                @endif
                            </td>
                            <td data-label="{{ __('Booking Ref') }}">
                                <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-[#7C8494] mb-0.5">{{ __('Booking Ref') }}</span>
                                @if ($item->cargoBooking)
                                    <a
                                        href="{{ route('operator.bookings.show', $item->cargoBooking->id) }}"
                                        class="inline-flex min-h-[44px] sm:min-h-0 items-center font-mono font-semibold text-[#60A5FA] hover:text-[#93C5FD] hover:underline tabular-nums"
                                    >
                                        {{ $item->cargoBooking->tracking_number }}
                                    </a>
                                    @if ($item->shipmentLeg)
                                        <span class="ml-1 font-mono text-[11px] text-[#7C8494]">
                                            #{{ $item->shipmentLeg->sequence_order }}
                                        </span>
                                    @endif
                                @else
                                    <span class="text-[#7C8494]">-</span>
                                @endif
                            </td>
                            <td data-label="{{ __('Shipper') }}" class="text-xs text-[#A1A7B3]">
                                <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-[#7C8494] mb-0.5">{{ __('Shipper') }}</span>
                                {{ $item->cargoBooking?->shipper?->name ?? __('Shipper') }}
                            </td>
                            <td data-label="{{ __('Status') }}">
                                <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-[#7C8494] mb-0.5">{{ __('Status') }}</span>
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <x-ui.badge :status="$item->cargoBooking?->cargo_status ?? 'N/A'" size="xs">
                                        {{ $item->cargoBooking?->cargo_status ? __(str_replace('_', ' ', (string) $item->cargoBooking->cargo_status)) : __('N/A') }}
                                    </x-ui.badge>
                                    @if ($item->shipmentLeg)
                                        <x-ui.badge :status="$item->shipmentLeg->status" size="xs">
                                            {{ __(str_replace('_', ' ', (string) $item->shipmentLeg->status)) }}
                                        </x-ui.badge>
                                    @endif
                                </div>
                            </td>
                            @if ($isOriginDesk && $isOpenForLoading)
                                <td data-label="{{ __('Action') }}" class="text-right">
                                    <form
                                        method="POST"
                                        action="{{ route('operator.manifests.items.destroy', [$manifest->id, $item->id]) }}"
                                        onsubmit="return confirm({{ json_encode(__('Remove this consignment from the open manifest?')) }});"
                                        class="inline-flex"
                                    >
                                        @csrf
                                        @method('DELETE')
                                        <button
                                            type="submit"
                                            class="min-h-[38px] sm:min-h-[30px] inline-flex items-center justify-center gap-1 rounded-full bg-[#EF4444]/14 border border-[#EF4444]/35 hover:bg-[#EF4444] px-3 py-1 text-[11px] font-semibold text-[#FCA5A5] hover:text-white transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#EF4444]"
                                        >
                                            <x-icon name="close" :size="12" />
                                            <span>{{ __('Remove') }}</span>
                                        </button>
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $isOriginDesk && $isOpenForLoading ? 7 : 6 }}" class="p-4 sm:p-6">
                                <x-ui.empty-state
                                    icon="box"
                                    :title="__('No containers allocated')"
                                    :description="__('Consolidate a matching leg segment from the side panel.')"
                                />
                            </td>
                        </tr>
                    @endforelse
                </x-ui.table>
            </section>
        </div>

        {{-- Right Column (4/12): Unified Leg-Aware Consolidation Panel --}}
        <aside class="lg:col-span-4 space-y-5 min-w-0">
            <section class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] p-5 space-y-4 min-w-0" aria-label="{{ __('Consolidate Shipment Legs (:count)', ['count' => $availableLegs->count()]) }}">
                <header class="flex items-center gap-2.5 border-b border-white/[0.07] pb-3.5 min-w-0">
                    <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-[#22C55E]/35 bg-[#22C55E]/12 text-[#4ADE80]">
                        <x-icon name="route" :size="16" />
                    </span>
                    <h2 class="font-display text-sm sm:text-base font-semibold text-[#F3F4F6]">
                        {{ __('Consolidate Shipment Legs (:count)', ['count' => $availableLegs->count()]) }}
                    </h2>
                </header>

                @if (! $isOriginDesk)
                    <x-ui.alert type="info" :dismissible="false">
                        {{ __('Leg allocation is restricted to the origin country desk for this manifest.') }}
                    </x-ui.alert>
                @elseif (! $isOpenForLoading)
                    <x-ui.alert type="info" :dismissible="false">
                        {{ __('This manifest is locked and sealed. Additional consignments cannot be added without supervisor override.') }}
                    </x-ui.alert>
                @elseif ($availableLegs->isEmpty())
                    <div class="rounded-xl bg-[#13161B] border border-white/[0.08] p-3.5 text-xs text-[#A1A7B3]">
                        {{ __('No unassigned paid shipment legs match corridor :orig to :dest (:mode / :seg).', [
                            'orig' => $manifest->origin_port_id,
                            'dest' => $manifest->destination_port_id,
                            'mode' => __($manifest->transport_mode ?: 'ANY'),
                            'seg' => __(str_replace('_', ' ', (string) ($manifest->segregation_type ?? 'GENERAL'))),
                        ]) }}
                    </div>
                @else
                    <form method="POST" action="{{ route('operator.manifests.assignLeg', $manifest->id) }}" class="space-y-4 min-w-0">
                        @csrf
                        <x-ui.select
                            id="shipment_leg_id"
                            name="shipment_leg_id"
                            :label="__('Select Matching Leg Segment')"
                            :error="$errors->first('shipment_leg_id')"
                            class="bg-[#13161B]"
                            required
                        >
                            @foreach ($availableLegs as $leg)
                                @php $b = $leg->cargoBooking; @endphp
                                <option value="{{ $leg->id }}" @selected(old('shipment_leg_id') === $leg->id)>
                                    {{ $b?->tracking_number ?? $leg->cargo_booking_id }} &middot; {{ __('Leg #:seq', ['seq' => $leg->sequence_order]) }} ({{ __($leg->transport_mode) }} &middot; {{ number_format((float) ($b?->total_weight_kg ?? 0), 1) }} kg &middot; {{ $b?->shipper?->name ?? __('Shipper') }})
                                </option>
                            @endforeach
                        </x-ui.select>

                        <x-ui.input
                            id="leg_container_serial"
                            name="container_serial_number"
                            :label="__('Container Serial (ISO 6346)')"
                            :value="old('container_serial_number', 'FCGU-' . rand(100000, 999999) . '-' . rand(0, 9))"
                            oninput="this.value = this.value.toUpperCase()"
                            :error="$errors->first('container_serial_number')"
                            class="bg-[#13161B] font-mono uppercase tabular-nums"
                            required
                        />

                        <x-ui.select
                            id="leg_container_type"
                            name="container_type"
                            :label="__('Container Equipment Type')"
                            :error="$errors->first('container_type')"
                            class="bg-[#13161B]"
                        >
                            <option value="DRY_20FT" @selected(old('container_type') === 'DRY_20FT')>{{ __('Dry 20FT Standard') }}</option>
                            <option value="DRY_40FT" @selected(old('container_type', 'DRY_40FT') === 'DRY_40FT')>{{ __('Dry 40FT High Cube') }}</option>
                            <option value="REEFER_40HC" @selected(old('container_type') === 'REEFER_40HC')>{{ __('Reefer 40HC (Cold Chain)') }}</option>
                        </x-ui.select>

                        <button
                            type="submit"
                            class="w-full min-h-[44px] inline-flex items-center justify-center gap-2 rounded-full bg-[#22C55E] hover:bg-[#34D399] px-5 py-2 text-xs font-bold text-[#041E0F] shadow-[0_4px_14px_-4px_rgba(34,197,94,0.45)] transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#22C55E]"
                        >
                            <x-icon name="check" :size="15" />
                            <span>{{ __('Consolidate Leg into Manifest') }}</span>
                        </button>
                    </form>
                @endif
            </section>
        </aside>
    </div>
</div>
@endsection

@push('scripts')
<script>
  (function () {
    const toggleBtn = document.getElementById('toggleManifestEditBtn');
    const panel = document.getElementById('editManifestSchedulePanel');
    if (toggleBtn && panel) {
      toggleBtn.addEventListener('click', function () {
        const isHidden = panel.classList.toggle('hidden');
        toggleBtn.setAttribute('aria-expanded', isHidden ? 'false' : 'true');
      });
    }
  })();
</script>
@endpush
