<x-ui.card title="Customs Channel & Review" icon="shield">
    @if ($hubOperationalHalted)
        <x-ui.alert type="info" :dismissible="false">
            Customs approval and rejection actions are disabled while consignment is {{ $booking->cargo_status }} ({{ $hubPayStatus }}).
        </x-ui.alert>
    @elseif ($booking->cargo_status === 'DRAFT')
        <div class="space-y-4">
            <form method="POST" action="{{ route('operator.bookings.approve', $booking->id) }}" class="space-y-3">
                @csrf
                <x-ui.select name="customs_channel" label="Select Customs Clearance Channel">
                    <option value="GREEN_CHANNEL" selected>GREEN CHANNEL (Documentary Direct Release)</option>
                    <option value="YELLOW_CHANNEL">YELLOW CHANNEL (Document Audit Required)</option>
                    <option value="RED_CHANNEL">RED CHANNEL (Physical Container Inspection)</option>
                </x-ui.select>

                <x-ui.button type="submit" variant="emerald" size="sm" icon="check" class="w-full">
                    Approve Consignment Booking
                </x-ui.button>
            </form>

            <form
                method="POST"
                action="{{ route('operator.bookings.reject', $booking->id) }}"
                onsubmit="return confirm('Reject this consignment?');"
                class="space-y-2.5 pt-3 border-t border-border-subtle"
            >
                @csrf
                <x-ui.input
                    name="reason"
                    label="Rejection Reason"
                    placeholder="Reason for rejection (e.g. prohibited goods)"
                    required
                />
                <x-ui.button type="submit" variant="danger" size="sm" class="w-full">
                    Reject Consignment
                </x-ui.button>
            </form>
        </div>
    @else
        <x-ui.alert type="success" :dismissible="false">
            Consignment approved. Current Customs Channel:
            <strong class="font-mono">{{ $booking->customs_channel ?? 'GREEN_CHANNEL' }}</strong>.
        </x-ui.alert>
    @endif
</x-ui.card>

<x-ui.card title="Allocate to Open Manifest" icon="ship">
    @if ($hubOperationalHalted)
        <x-ui.alert type="info" :dismissible="false">
            Manifest allocation is locked while consignment is {{ $booking->cargo_status }} ({{ $hubPayStatus }}).
        </x-ui.alert>
    @elseif ($openManifests->isEmpty())
        <div class="space-y-3 text-xs text-ink-muted">
            <p>No open preparing manifests on this corridor ({{ $opShowOrigId }} &rarr; {{ $opShowDestId }}).</p>
            <x-ui.button :href="route('operator.manifests.create')" variant="secondary" size="sm" icon="plus" class="w-full">
                Create New Manifest
            </x-ui.button>
        </div>
    @else
        <form method="POST" action="{{ route('operator.bookings.assign', $booking->id) }}" class="space-y-4">
            @csrf
            <x-ui.select name="manifest_id" label="Select Manifest" required>
                @foreach ($openManifests as $m)
                    <option value="{{ $m->id }}">{{ $m->manifest_number }} ({{ $m->vessel_or_vehicle_name }})</option>
                @endforeach
            </x-ui.select>

            <x-ui.input
                name="container_serial_number"
                label="Container Serial (ISO 6346)"
                :value="'FCGU-' . rand(100000, 999999) . '-' . rand(0, 9)"
                class="font-mono"
                required
            />

            <x-ui.select name="container_type" label="Equipment Type">
                <option value="DRY_20FT">Dry 20FT Standard</option>
                <option value="DRY_40FT" selected>Dry 40FT High Cube</option>
                <option value="REEFER_40HC">Reefer 40HC</option>
            </x-ui.select>

            <x-ui.button type="submit" variant="primary" size="sm" class="w-full">
                Attach to Selected Manifest
            </x-ui.button>
        </form>
    @endif
</x-ui.card>
