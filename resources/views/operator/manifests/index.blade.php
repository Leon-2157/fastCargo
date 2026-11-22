@extends('layouts.dashboard')

@section('title', 'Voyage & Haulage Manifests')

@section('content')
@php
    $activeStatus = request('status');
    $isAllActive = !$activeStatus || $activeStatus === 'ALL';
@endphp

<div class="space-y-5 min-w-0">
    <x-layout.page-header
        title="Voyage & Haulage Manifests"
        subtitle="Build, seal and dispatch multi-modal container manifests across ASEAN corridors."
        :badge="$manifests->total() . ' Total'"
        badge-tone="cyan"
    >
        <x-slot:actions>
            <x-ui.button :href="route('operator.manifests.create')" variant="amber" size="sm" icon="plus">
                New Voyage Manifest
            </x-ui.button>
        </x-slot:actions>
    </x-layout.page-header>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        <x-ui.kpi
            label="Total Manifests"
            :value="$manifests->total()"
            icon="clipboard"
            tone="cyan"
            :href="route('operator.manifests.index')"
            class="{{ $isAllActive ? 'ring-1 ring-cyan-glow/60 border-cyan-glow/50 bg-surface-2/85' : '' }}"
        />
        <x-ui.kpi
            label="Open / Loading"
            :value="$stats['preparing']"
            icon="box"
            tone="amber"
            :href="route('operator.manifests.index', ['status' => 'PREPARING'])"
            class="{{ $activeStatus === 'PREPARING' ? 'ring-1 ring-amber-glow/60 border-amber-glow/50 bg-surface-2/85' : '' }}"
        />
        <x-ui.kpi
            label="Sealed & Cleared"
            :value="$stats['sealed']"
            icon="shield"
            tone="indigo"
            :href="route('operator.manifests.index', ['status' => 'LOCKED_SEALED'])"
            class="{{ $activeStatus === 'LOCKED_SEALED' ? 'ring-1 ring-indigo-glow/60 border-indigo-glow/50 bg-surface-2/85' : '' }}"
        />
        <x-ui.kpi
            label="Sailing / In Transit"
            :value="$stats['sailing']"
            icon="ship"
            tone="emerald"
            :href="route('operator.manifests.index', ['status' => 'SAILING'])"
            class="{{ $activeStatus === 'SAILING' ? 'ring-1 ring-emerald-glow/60 border-emerald-glow/50 bg-surface-2/85' : '' }}"
        />
    </div>

    <x-ui.card title="Registered Manifest Documents" icon="ship" padding="p-4 sm:p-5">
        @if ($manifests->isEmpty())
            <x-ui.empty-state
                icon="clipboard"
                title="No manifests found"
                description="Create a new manifest to start allocating consignments."
            >
                <x-slot:actions>
                    <x-ui.button :href="route('operator.manifests.create')" variant="amber" size="sm" icon="plus">
                        New Voyage Manifest
                    </x-ui.button>
                </x-slot:actions>
            </x-ui.empty-state>
        @else
            <x-ui.table :card-mobile="true">
                <x-slot:head>
                    <tr>
                        <th>Manifest Number</th>
                        <th>Corridor (Origin &rarr; Destination)</th>
                        <th>Vessel / Vehicle</th>
                        <th>Voyage #</th>
                        <th>ETD Departure</th>
                        <th>ETA Arrival</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </x-slot:head>

                @foreach ($manifests as $manifest)
                    @php
                        $statusTone = match ($manifest->status) {
                            'PREPARING' => 'amber',
                            'LOCKED_SEALED' => 'indigo',
                            'SAILING' => 'cyan',
                            'ARRIVED' => 'emerald',
                            default => 'slate',
                        };
                    @endphp
                    <tr>
                        <td>
                            <a
                                href="{{ route('operator.manifests.show', $manifest->id) }}"
                                class="inline-flex min-h-[44px] sm:min-h-0 items-center font-mono text-sm font-bold text-cyan-glow hover:underline tabular-nums"
                            >
                                {{ $manifest->manifest_number }}
                            </a>
                        </td>
                        <td>
                            <div class="flex flex-wrap items-center gap-1.5 font-mono text-xs">
                                <x-ui.badge tone="slate" size="xs">{{ $manifest->origin_port_id }}</x-ui.badge>
                                <span class="text-ink-muted" aria-hidden="true">&rarr;</span>
                                <x-ui.badge tone="cyan" size="xs">{{ $manifest->destination_port_id }}</x-ui.badge>
                            </div>
                            <div class="mt-0.5 text-xs text-ink-muted">
                                {{ $manifest->originPort?->city }} to {{ $manifest->destinationPort?->city }}
                            </div>
                        </td>
                        <td class="font-semibold text-ink-primary">{{ $manifest->vessel_or_vehicle_name }}</td>
                        <td>
                            <x-ui.badge tone="slate" size="xs" class="font-mono">{{ $manifest->voyage_number }}</x-ui.badge>
                        </td>
                        <td class="font-mono text-xs text-ink-secondary tabular-nums whitespace-nowrap">
                            {{ \Carbon\Carbon::parse($manifest->departure_eta)->format('d M Y, H:i') }}
                        </td>
                        <td class="font-mono text-xs text-ink-secondary tabular-nums whitespace-nowrap">
                            {{ \Carbon\Carbon::parse($manifest->arrival_eta)->format('d M Y, H:i') }}
                        </td>
                        <td>
                            <x-ui.badge :tone="$statusTone" size="sm" dot>
                                {{ str_replace('_', ' ', $manifest->status) }}
                            </x-ui.badge>
                        </td>
                        <td class="text-right">
                            <x-ui.button :href="route('operator.manifests.show', $manifest->id)" variant="secondary" size="sm" icon="clipboard">
                                Open Terminal
                            </x-ui.button>
                        </td>
                    </tr>
                @endforeach

                @if ($manifests->hasPages())
                    <x-slot:pagination>
                        {{ $manifests->links() }}
                    </x-slot:pagination>
                @endif
            </x-ui.table>
        @endif
    </x-ui.card>
</div>
@endsection
