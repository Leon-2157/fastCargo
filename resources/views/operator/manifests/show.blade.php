@extends('layouts.dashboard')

@section('title', 'Manifest: ' . $manifest->manifest_number)

@section('content')
    @error('manifest')<x-ui.alert type="error" :dismissible="false">{{ $message }}</x-ui.alert>@enderror
@php
    $statusTone = match ($manifest->status) {
        'PREPARING' => 'amber',
        'LOCKED_SEALED' => 'indigo',
        'SAILING' => 'cyan',
        'ARRIVED' => 'emerald',
        default => 'slate',
    };
    $totalKg = (float) $manifest->manifestItems->sum(fn ($it) => (float) ($it->cargoBooking?->total_weight_kg ?? 0));
    $totalCbm = (float) $manifest->manifestItems->sum(fn ($it) => (float) ($it->cargoBooking?->total_volume_cbm ?? 0));
    $maxKg = (float) ($manifest->max_weight_kg ?? 25000);
    $capPct = $maxKg > 0 ? min(100, round(($totalKg / $maxKg) * 100)) : 0;
    $sealedCount = $manifest->manifestItems->filter(fn ($it) => $it->seal_number && $it->seal_number !== 'PENDING_SEAL')->count();
@endphp

<div class="space-y-5 min-w-0">
    <x-layout.page-header
        :title="'Manifest: ' . $manifest->manifest_number"
        :subtitle="$manifest->vessel_or_vehicle_name . ' • Voyage: ' . $manifest->voyage_number"
        :badge="str_replace('_', ' ', $manifest->status)"
        :badge-tone="$statusTone"
    >
        <x-slot:breadcrumbs>
            <a href="{{ route('operator.manifests.index') }}" class="inline-flex min-h-[44px] sm:min-h-0 items-center hover:text-cyan-glow transition">Manifests</a>
            <span aria-hidden="true">/</span>
            <span class="font-mono text-ink-primary">{{ $manifest->manifest_number }}</span>
        </x-slot:breadcrumbs>
        <x-slot:actions>
            <x-ui.button :href="route('operator.manifests.index')" variant="secondary" size="sm">
                Back to Manifests
            </x-ui.button>
            @if ($manifest->status === 'PREPARING')
                <form method="POST" action="{{ route('operator.manifests.seal', $manifest->id) }}"
                    onsubmit="return confirm('Lock and affix customs security seals to this manifest?');">
                    @csrf
                    <x-ui.button type="submit" variant="danger" size="sm" icon="shield">
                        Lock &amp; Seal Manifest
                    </x-ui.button>
                </form>
            @else
                <x-ui.badge tone="emerald" size="md" dot>Sealed &amp; Active</x-ui.badge>
            @endif
        </x-slot:actions>
    </x-layout.page-header>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="fc-glass-panel p-4 space-y-2">
            <div class="flex items-center justify-between text-xs">
                <span class="font-semibold uppercase tracking-wider text-ink-muted">Capacity Utilization Telemetry</span>
                <span class="font-mono font-semibold text-cyan-glow tabular-nums">{{ number_format($totalKg, 1) }} / {{ number_format($maxKg, 0) }} kg ({{ $capPct }}%)</span>
            </div>
            <div class="h-2 w-full rounded-full bg-surface-0 overflow-hidden border border-border-subtle">
                <div class="h-full bg-cyan-glow transition-all" style="width: {{ $capPct }}%;"></div>
            </div>
            <div class="text-[11px] font-mono text-ink-muted tabular-nums">Aggregate Volume: {{ number_format($totalCbm, 2) }} cbm</div>
        </div>

        <div class="fc-glass-panel p-4 flex items-center justify-between gap-3 text-xs">
            <div>
                <div class="font-semibold uppercase tracking-wider text-ink-muted">Container &amp; ISO Seal Status</div>
                <div class="mt-1 font-mono text-sm font-semibold text-ink-primary tabular-nums">
                    {{ $sealedCount }} / {{ $manifest->manifestItems->count() }} Containers Sealed
                </div>
            </div>
            <x-ui.badge :tone="$sealedCount > 0 && $sealedCount === $manifest->manifestItems->count() ? 'emerald' : 'amber'" size="sm" dot>
                {{ $manifest->status === 'PREPARING' ? 'OPEN LOADING' : 'ISO SEALED' }}
            </x-ui.badge>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start min-w-0">
        <div class="lg:col-span-8 space-y-5 min-w-0">
            <x-ui.card title="Voyage Corridor Schedule" icon="route">
                <x-slot:actions>
                    <x-ui.badge :tone="$statusTone" size="sm" dot>{{ str_replace('_', ' ', $manifest->status) }}</x-ui.badge>
                </x-slot:actions>

                <div class="grid grid-cols-1 sm:grid-cols-11 gap-3 items-center rounded-xl border border-border-hairline bg-surface-0/80 p-4 text-center">
                    <div class="sm:col-span-4 space-y-1 min-w-0">
                        <x-ui.badge tone="slate" size="xs" class="font-mono">{{ $manifest->origin_port_id }}</x-ui.badge>
                        <h4 class="font-display text-base font-bold text-ink-primary truncate">{{ $manifest->originPort?->name }}</h4>
                        <p class="font-mono text-xs text-ink-muted tabular-nums">ETD: {{ \Carbon\Carbon::parse($manifest->departure_eta)->format('d M Y, H:i') }}</p>
                    </div>
                    <div class="sm:col-span-3 flex flex-col items-center justify-center gap-1">
                        <x-icon name="ship" :size="24" class="text-cyan-glow" />
                        <span class="font-mono text-[11px] uppercase tracking-wider text-ink-muted">{{ $manifest->voyage_number }}</span>
                    </div>
                    <div class="sm:col-span-4 space-y-1 min-w-0">
                        <x-ui.badge tone="cyan" size="xs" class="font-mono">{{ $manifest->destination_port_id }}</x-ui.badge>
                        <h4 class="font-display text-base font-bold text-ink-primary truncate">{{ $manifest->destinationPort?->name }}</h4>
                        <p class="font-mono text-xs text-ink-muted tabular-nums">ETA: {{ \Carbon\Carbon::parse($manifest->arrival_eta)->format('d M Y, H:i') }}</p>
                    </div>
                </div>
            </x-ui.card>

            <x-ui.card :title="'Allocated Consignments (' . $manifest->manifestItems->count() . ')'" icon="box" padding="p-0">
                <x-ui.table dense card-mobile>
                    <x-slot:head>
                        <tr>
                            <th>Container Serial</th>
                            <th>Type</th>
                            <th>Security Seal</th>
                            <th>Booking Ref</th>
                            <th>Shipper</th>
                            <th>Status</th>
                        </tr>
                    </x-slot:head>

                    @forelse ($manifest->manifestItems as $item)
                        <tr>
                            <td class="font-mono font-semibold text-cyan-glow tabular-nums">{{ $item->container_serial_number }}</td>
                            <td><x-ui.badge tone="slate" size="xs" class="font-mono">{{ $item->container_type }}</x-ui.badge></td>
                            <td>
                                @if ($item->seal_number === 'PENDING_SEAL')
                                    <x-ui.badge tone="amber" size="xs">PENDING LOCK</x-ui.badge>
                                @else
                                    <x-ui.badge tone="crimson" size="xs" class="font-mono">{{ $item->seal_number }}</x-ui.badge>
                                @endif
                            </td>
                            <td>
                                @if ($item->cargoBooking)
                                    <a href="{{ route('operator.bookings.show', $item->cargoBooking->id) }}"
                                        class="inline-flex min-h-[44px] sm:min-h-0 items-center font-mono font-semibold text-cyan-glow hover:underline tabular-nums">
                                        {{ $item->cargoBooking->tracking_number }}
                                    </a>
                                @else
                                    <span class="text-ink-muted">—</span>
                                @endif
                            </td>
                            <td class="text-xs text-ink-secondary">{{ $item->cargoBooking?->shipper?->name ?? 'Shipper' }}</td>
                            <td>
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <x-ui.badge :status="$item->cargoBooking?->cargo_status ?? 'N/A'" size="xs">
                                        {{ $item->cargoBooking?->cargo_status ?? 'N/A' }}
                                    </x-ui.badge>
                                    @if ($item->shipmentLeg?->status === 'IN_TRANSIT')
                                        <span class="inline-flex items-center gap-1">
                                            <span data-gps-live-indicator class="hidden h-2 w-2 rounded-full bg-emerald-glow ais-live-dot" aria-hidden="true"></span>
                                            <x-ui.button type="button" variant="secondary" size="sm" icon="crosshair" data-gps-push-url="{{ route('operator.legs.gps-push', $item->shipmentLeg->id, false) }}" aria-pressed="false">
                                                <span data-gps-btn-label>Broadcast My GPS</span>
                                            </x-ui.button>
                                        </span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-6">
                                <x-ui.empty-state icon="box" title="No containers allocated" description="Allocate a booking or consolidate a matching leg segment from the side panels." />
                            </td>
                        </tr>
                    @endforelse
                </x-ui.table>
            </x-ui.card>
        </div>

        <div class="lg:col-span-4 space-y-5 min-w-0">
            <x-ui.card title="Allocate Booking" icon="plus">
                @if ($manifest->status !== 'PREPARING')
                    <x-ui.alert type="info" :dismissible="false">
                        This manifest is locked and sealed. Additional consignments cannot be added without supervisor override.
                    </x-ui.alert>
                @elseif ($availableBookings->isEmpty())
                    <x-ui.alert type="info" :dismissible="false">
                        No unmanifested bookings found matching this route ({{ $manifest->origin_port_id }} &rarr; {{ $manifest->destination_port_id }}).
                    </x-ui.alert>
                @else
                    <form method="POST" action="" id="assignBookingForm" class="space-y-4">
                        @csrf
                        <input type="hidden" name="manifest_id" value="{{ $manifest->id }}">

                        <x-ui.select id="bookingSelect" name="booking_id" label="Select Available Consignment" required>
                            <option value="">-- Choose Consignment --</option>
                            @foreach ($availableBookings as $b)
                                <option value="{{ $b->id }}">
                                    {{ $b->tracking_number }} — {{ number_format($b->total_weight_kg, 1) }} kg ({{ $b->shipper?->name }})
                                </option>
                            @endforeach
                        </x-ui.select>

                        <x-ui.input
                            name="container_serial_number"
                            label="Container Serial (ISO 6346)"
                            :value="'FCGU-' . rand(100000, 999999) . '-' . rand(0, 9)"
                            class="font-mono"
                            required
                        />

                        <x-ui.select name="container_type" label="Container Equipment Type">
                            <option value="DRY_20FT">Dry 20FT Standard</option>
                            <option value="DRY_40FT" selected>Dry 40FT High Cube</option>
                            <option value="REEFER_40HC">Reefer 40HC (Cold Chain)</option>
                        </x-ui.select>

                        <x-ui.button type="submit" variant="primary" size="sm" class="w-full">
                            Attach to Manifest
                        </x-ui.button>
                    </form>
                @endif
            </x-ui.card>

            <x-ui.card :title="'Consolidate Shipment Legs (' . $availableLegs->count() . ')'" icon="route">
                @if ($manifest->status !== 'PREPARING')
                    <x-ui.alert type="info" :dismissible="false">
                        Manifest sealed; leg consolidation locked.
                    </x-ui.alert>
                @elseif ($availableLegs->isEmpty())
                    <p class="text-xs text-ink-muted">
                        No unassigned shipment legs match corridor {{ $manifest->origin_port_id }} &rarr; {{ $manifest->destination_port_id }}.
                    </p>
                @else
                    <form method="POST" action="{{ route('operator.manifests.assignLeg', $manifest->id) }}" class="space-y-4">
                        @csrf
                        <x-ui.select id="shipment_leg_id" name="shipment_leg_id" label="Select Matching Leg Segment" required>
                            @foreach ($availableLegs as $leg)
                                <option value="{{ $leg->id }}">
                                    {{ $leg->cargoBooking?->tracking_number ?? $leg->cargo_booking_id }} &middot; Leg #{{ $leg->sequence_order }} ({{ $leg->leg_type }})
                                </option>
                            @endforeach
                        </x-ui.select>

                        <x-ui.input
                            id="leg_container_serial"
                            name="container_serial_number"
                            label="Container Serial"
                            :value="'FCGU-' . rand(100000, 999999) . '-' . rand(0, 9)"
                            class="font-mono"
                            required
                        />

                        <x-ui.select id="leg_container_type" name="container_type" label="Container Type">
                            <option value="DRY_20FT">Dry 20FT Standard</option>
                            <option value="DRY_40FT" selected>Dry 40FT High Cube</option>
                            <option value="REEFER_40HC">Reefer 40HC</option>
                        </x-ui.select>

                        <x-ui.button type="submit" variant="emerald" size="sm" class="w-full">
                            Consolidate Leg into Manifest
                        </x-ui.button>
                    </form>
                @endif
            </x-ui.card>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
  (function () {
    function bindManifestAssignForm() {
      const selectEl = document.getElementById('bookingSelect');
      const formEl = document.getElementById('assignBookingForm');
      if (!selectEl || !formEl) return;
      const syncAction = function () {
        const val = selectEl.value;
        formEl.action = val ? '/bookings/' + encodeURIComponent(val) + '/assign' : '';
      };
      selectEl.addEventListener('change', syncAction);
      syncAction();
    }
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', bindManifestAssignForm);
    } else {
      bindManifestAssignForm();
    }
  })();
</script>
@endpush
