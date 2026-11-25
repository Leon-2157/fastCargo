@php
    $directory = app(\App\Modules\Shared\Services\CountryDirectoryService::class);
    $fx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
    $activeCurrency = $fx->activeCurrency();
    $statusTone = match ($booking->cargo_status) {
        'BOOKED', 'SAILING', 'IN_TRANSIT' => 'cyan',
        'GATE_IN' => 'indigo',
        'CUSTOMS_INSPECTION' => 'amber',
        'DELIVERED' => 'emerald',
        'CANCELLED' => 'crimson',
        default => 'slate',
    };
    $showOrigHub = $booking->route?->originPort ?? $booking->originHub;
    $showDestHub = $booking->route?->destinationPort ?? $booking->destinationHub;
    $showMode = $booking->route?->transport_mode ?? ($booking->service_tier === 'EXPRESS' ? 'AIR / EXPRESS' : 'MULTI-LEG');
@endphp

<x-ui.card title="Route &amp; Transit Corridor" icon="route" padding="p-4">
    <x-slot:actions>
        @if ($booking->total_distance_km !== null)
            <x-ui.badge tone="slate" size="xs" class="font-mono tabular-nums">
                {{ __('booking.total_distance', ['km' => number_format((float) $booking->total_distance_km, 2)]) }}
            </x-ui.badge>
        @endif
        <x-ui.badge :tone="$statusTone" size="sm" :dot="true">
            {{ str_replace('_', ' ', $booking->cargo_status) }}
        </x-ui.badge>
    </x-slot:actions>

    <div class="space-y-3">
        <div class="grid grid-cols-1 sm:grid-cols-11 gap-3 items-center rounded-xl border border-border-hairline bg-surface-0/80 p-3.5 text-center">
            <div class="sm:col-span-4 space-y-0.5 min-w-0">
                <span class="text-[11px] font-semibold uppercase tracking-wider text-emerald-300">Origin Hub</span>
                <h4 class="font-display text-sm font-bold text-ink-primary truncate">{{ $showOrigHub?->name ?? 'Origin Hub' }}</h4>
                <p class="text-xs text-ink-muted">{{ $directory->formatHubLabel($showOrigHub) }}</p>
            </div>

            <div class="sm:col-span-3 flex flex-col items-center justify-center gap-1">
                <i class="fas fa-arrow-right text-lg text-cyan-glow" aria-hidden="true"></i>
                <span class="font-mono text-[11px] font-semibold uppercase tracking-wider text-ink-muted">{{ $showMode }}</span>
            </div>

            <div class="sm:col-span-4 space-y-0.5 min-w-0">
                <span class="text-[11px] font-semibold uppercase tracking-wider text-cyan-300">Destination Hub</span>
                <h4 class="font-display text-sm font-bold text-ink-primary truncate">{{ $showDestHub?->name ?? 'Destination Hub' }}</h4>
                <p class="text-xs text-ink-muted">{{ $directory->formatHubLabel($showDestHub) }}</p>
            </div>
        </div>

        <dl class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
            <div class="rounded-xl border border-border-subtle bg-surface-0/60 p-3">
                <dt class="text-ink-muted">Booking Model &amp; Tier</dt>
                <dd class="mt-1 font-semibold text-ink-primary">
                    {{ str_replace('_', ' ', $booking->booking_type) }} &bull; {{ $booking->service_tier ?? 'REGULAR' }}
                </dd>
            </div>
            <div class="rounded-xl border border-border-subtle bg-surface-0/60 p-3">
                <dt class="text-ink-muted">Cargo Classification</dt>
                <dd class="mt-1 font-semibold text-ink-primary">{{ str_replace('_', ' ', $booking->cargo_type) }}</dd>
            </div>
            <div class="rounded-xl border border-border-subtle bg-surface-0/60 p-3">
                <dt class="text-ink-muted">Customs Clearance Channel</dt>
                <dd class="mt-1">
                    <x-ui.badge tone="emerald" size="xs">{{ str_replace('_', ' ', $booking->customs_channel ?? 'GREEN_CHANNEL') }}</x-ui.badge>
                </dd>
            </div>

            @if ($booking->origin_address || $booking->destination_address)
                <div class="sm:col-span-3 grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="rounded-xl border border-border-subtle bg-surface-0/60 p-3">
                        <dt class="text-ink-muted">Pickup Address</dt>
                        <dd class="mt-1 font-medium text-ink-primary break-words">{{ $booking->origin_address ?? 'Pinned Map Location' }}</dd>
                    </div>
                    <div class="rounded-xl border border-border-subtle bg-surface-0/60 p-3">
                        <dt class="text-ink-muted">Delivery Address</dt>
                        <dd class="mt-1 font-medium text-ink-primary break-words">{{ $booking->destination_address ?? 'Pinned Map Location' }}</dd>
                    </div>
                </div>
            @endif
        </dl>
    </div>
</x-ui.card>

@if ($booking->shipmentLegs && $booking->shipmentLegs->isNotEmpty())
    <x-ui.card title="Multi-Leg Routing Chain" icon="route" padding="p-4">
        <x-ui.table :dense="true" :card-mobile="true">
            <x-slot:head>
                <tr>
                    <th>#</th>
                    <th>Leg Type</th>
                    <th>Mode</th>
                    <th>Segment</th>
                    <th>Leg Fee</th>
                    <th>{{ __('booking.distance_label') }}</th>
                    <th>Status</th>
                </tr>
            </x-slot:head>

            @foreach ($booking->shipmentLegs->sortBy('sequence_order') as $leg)
                <tr>
                    <td class="font-mono font-bold text-ink-primary">{{ $leg->sequence_order }}</td>
                    <td>
                        <x-ui.badge tone="slate" size="xs">{{ ucwords(strtolower(str_replace('_', ' ', (string) $leg->leg_type))) }}</x-ui.badge>
                    </td>
                    <td class="font-mono text-xs text-cyan-glow">{{ $leg->transport_mode }}</td>
                    <td class="text-xs text-ink-primary whitespace-nowrap">
                        {{ $directory->formatHubLabel($leg->fromHub) ?: 'Pickup' }} &rarr; {{ $directory->formatHubLabel($leg->toHub) ?: 'Delivery' }}
                    </td>
                    <td class="font-mono tabular-nums text-ink-primary whitespace-nowrap">
                        {{ $fx->convertFromIdr((float) $leg->leg_fee_idr, $activeCurrency)['formatted'] }}
                    </td>
                    <td class="tabular-nums">{{ $leg->distance_km === null ? '—' : number_format((float) $leg->distance_km, 2).' km' }}</td>
                    <td>
                        <x-ui.badge :status="$leg->status" size="xs" />
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    </x-ui.card>
@endif
