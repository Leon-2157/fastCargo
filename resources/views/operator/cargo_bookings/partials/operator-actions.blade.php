@php
    $isOriginDesk = (bool) ($isOriginCountry ?? false);
    $allocatedItems = $booking->manifestItems?->filter(fn ($mi) => $mi->manifest !== null) ?? collect();
@endphp

@if ($allocatedItems->isNotEmpty())
    <x-ui.card :title="__('Allocated Manifests')" icon="clipboard" padding="p-4 sm:p-5">
        <div class="space-y-2">
            @foreach ($allocatedItems as $mi)
                <a
                    href="{{ route('operator.manifests.show', $mi->manifest->id) }}"
                    class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-[#13161B] border border-white/[0.08] hover:border-[#1A73FF]/60 px-3 py-2.5 text-xs transition"
                >
                    <div class="min-w-0">
                        <div class="font-mono font-bold text-[#60A5FA] truncate">{{ $mi->manifest->manifest_number }}</div>
                        <div class="text-[11px] text-[#A1A7B3] truncate">
                            {{ $mi->container_serial_number }} &middot; {{ $mi->manifest->origin_port_id }} &rarr; {{ $mi->manifest->destination_port_id }}
                        </div>
                    </div>
                    <x-ui.badge :status="$mi->manifest->status" size="xs">
                        {{ __(str_replace('_', ' ', (string) $mi->manifest->status)) }}
                    </x-ui.badge>
                </a>
            @endforeach
        </div>
    </x-ui.card>
@endif

<x-ui.card :title="__('Customs Channel & Review')" icon="shield" padding="p-4 sm:p-5">
    @if (! $isOriginDesk)
        <x-ui.alert type="info" :dismissible="false">
            {{ __('Customs channel approval and compliance rejection are restricted to the origin country desk.') }}
            @if ($booking->customs_channel)
                <span class="block mt-1 font-mono text-xs">{{ __('Channel: :channel', ['channel' => __(str_replace('_', ' ', (string) $booking->customs_channel))]) }}</span>
            @endif
        </x-ui.alert>
    @elseif ($hubOperationalHalted)
        <x-ui.alert type="info" :dismissible="false">
            {{ __('Customs approval and rejection actions are disabled while consignment is :status (:payment).', ['status' => __(str_replace('_', ' ', (string) $booking->cargo_status)), 'payment' => __(str_replace('_', ' ', (string) $hubPayStatus))]) }}
        </x-ui.alert>
    @elseif ($booking->cargo_status === 'DRAFT')
        <div class="space-y-4">
            <form method="POST" action="{{ route('operator.bookings.approve', $booking->id) }}" class="space-y-3">
                @csrf
                <x-ui.select
                    name="customs_channel"
                    :label="__('Select Customs Clearance Channel')"
                    :error="$errors->first('customs_channel')"
                >
                    <option value="GREEN_CHANNEL" @selected(old('customs_channel', 'GREEN_CHANNEL') === 'GREEN_CHANNEL')>{{ __('GREEN CHANNEL (Documentary Direct Release)') }}</option>
                    <option value="YELLOW_CHANNEL" @selected(old('customs_channel') === 'YELLOW_CHANNEL')>{{ __('YELLOW CHANNEL (Document Audit Required)') }}</option>
                    <option value="RED_CHANNEL" @selected(old('customs_channel') === 'RED_CHANNEL')>{{ __('RED CHANNEL (Physical Container Inspection)') }}</option>
                </x-ui.select>

                <x-ui.button type="submit" variant="emerald" size="sm" icon="check" class="w-full min-h-[44px]">
                    {{ __('Approve Consignment Booking') }}
                </x-ui.button>
            </form>

            <form
                method="POST"
                action="{{ route('operator.bookings.reject', $booking->id) }}"
                onsubmit="return confirm({{ json_encode(__('Reject this consignment, cancel all legs, and refund escrow to shipper wallet?')) }});"
                class="space-y-2.5 pt-3 border-t border-white/[0.08]"
            >
                @csrf
                <x-ui.input
                    name="reason"
                    :label="__('Rejection Reason')"
                    :value="old('reason')"
                    :error="$errors->first('reason')"
                    :placeholder="__('Reason for rejection (e.g. prohibited goods)')"
                    required
                />
                <x-ui.button type="submit" variant="danger" size="sm" class="w-full min-h-[44px]">
                    {{ __('Reject Consignment') }}
                </x-ui.button>
            </form>
        </div>
    @else
        <x-ui.alert type="success" :dismissible="false">
            {{ __('Consignment approved. Current Customs Channel:') }}
            <strong class="font-mono">{{ __(str_replace('_', ' ', (string) ($booking->customs_channel ?? 'GREEN_CHANNEL'))) }}</strong>.
        </x-ui.alert>
    @endif
</x-ui.card>

<x-ui.card :title="__('Allocate to Open Manifest')" icon="ship" padding="p-4 sm:p-5">
    @if (! $isOriginDesk)
        <x-ui.alert type="info" :dismissible="false">
            {{ __('Origin manifest allocation is restricted to the origin country desk.') }}
        </x-ui.alert>
    @elseif ($hubOperationalHalted)
        <x-ui.alert type="info" :dismissible="false">
            {{ __('Manifest allocation is locked while consignment is :status (:payment).', ['status' => __(str_replace('_', ' ', (string) $booking->cargo_status)), 'payment' => __(str_replace('_', ' ', (string) $hubPayStatus))]) }}
        </x-ui.alert>
    @elseif ($booking->cargo_status === 'DRAFT')
        <x-ui.alert type="info" :dismissible="false">
            {{ __('Approve this DRAFT consignment before allocating it to an open manifest.') }}
        </x-ui.alert>
    @elseif ($openManifests->isEmpty())
        <div class="space-y-3 text-xs text-[#A1A7B3]">
            <p>{{ __('No open preparing manifests match remaining unassigned legs on this booking.') }}</p>
            <x-ui.button :href="route('operator.manifests.create')" variant="secondary" size="sm" icon="plus" class="w-full min-h-[44px]">
                {{ __('Create New Manifest') }}
            </x-ui.button>
        </div>
    @else
        <form id="assignBookingForm" method="POST" action="{{ route('operator.bookings.assign', $booking->id) }}" class="space-y-3.5">
            @csrf
            <x-ui.select
                name="manifest_id"
                :label="__('Select Manifest')"
                :error="$errors->first('manifest_id')"
                required
            >
                @foreach ($openManifests as $m)
                    <option value="{{ $m->id }}" @selected(old('manifest_id') === $m->id)>
                        {{ $m->manifest_number }} ({{ $m->origin_port_id }} &rarr; {{ $m->destination_port_id }} &middot; {{ $m->transport_mode ? __($m->transport_mode) : __('ANY') }})
                    </option>
                @endforeach
            </x-ui.select>

            <x-ui.input
                name="container_serial_number"
                :label="__('Container Serial (ISO 6346)')"
                :value="old('container_serial_number', 'FCGU-' . rand(100000, 999999) . '-' . rand(0, 9))"
                oninput="this.value = this.value.toUpperCase()"
                :error="$errors->first('container_serial_number')"
                class="font-mono uppercase"
                required
            />

            <x-ui.select
                name="container_type"
                :label="__('Equipment Type')"
                :error="$errors->first('container_type')"
            >
                <option value="DRY_20FT" @selected(old('container_type') === 'DRY_20FT')>{{ __('Dry 20FT Standard') }}</option>
                <option value="DRY_40FT" @selected(old('container_type', 'DRY_40FT') === 'DRY_40FT')>{{ __('Dry 40FT High Cube') }}</option>
                <option value="REEFER_40HC" @selected(old('container_type') === 'REEFER_40HC')>{{ __('Reefer 40HC') }}</option>
            </x-ui.select>

            <x-ui.button type="submit" variant="primary" size="sm" class="w-full min-h-[44px]">
                {{ __('Attach to Selected Manifest') }}
            </x-ui.button>
        </form>
    @endif
</x-ui.card>
