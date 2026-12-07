@php
    $directory = app(\App\Modules\Shared\Services\CountryDirectoryService::class);
    $fx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
    $tz = app(\App\Modules\Shared\Services\UserTimezoneService::class);
    $customerViewer = auth('customer')->user();
    $activeCurrency = $fx->activeCurrency();
    $statusTone = match ($booking->cargo_status) {
        'BOOKED', 'PICKED_UP', 'SAILING', 'IN_TRANSIT', 'OUT_FOR_DELIVERY' => 'cyan',
        'GATE_IN' => 'indigo',
        'CUSTOMS_INSPECTION', 'CUSTOMS_HOLD', 'WEATHER_HOLD' => 'amber',
        'DELIVERED' => 'emerald',
        'CANCELLED', 'FAILED', 'CLAIM_HOLD' => 'crimson',
        default => 'slate',
    };
    $channelRaw = strtoupper((string) ($booking->customs_channel ?: 'GREEN_CHANNEL'));
    $channelTone = match (true) {
        str_contains($channelRaw, 'RED') => 'crimson',
        str_contains($channelRaw, 'YELLOW') || str_contains($channelRaw, 'AMBER') => 'amber',
        default => 'emerald',
    };
    $sortedLegs = ($booking->shipmentLegs ?? collect())->sortBy('sequence_order')->values();
    $linehaulLeg = $sortedLegs->first(fn ($l) => in_array($l->leg_type, ['INTERNATIONAL_LINEHAUL', 'DOMESTIC_LINEHAUL'], true));
    $distinctModes = $sortedLegs->pluck('transport_mode')->filter()->unique()->values();
    $showOrigHub = $linehaulLeg?->fromHub ?? $booking->route?->originPort ?? $booking->originHub;
    $showDestHub = $linehaulLeg?->toHub ?? $booking->route?->destinationPort ?? $booking->destinationHub;
    $showMode = $distinctModes->count() > 1
        ? $distinctModes->implode(' + ')
        : ($linehaulLeg?->transport_mode ?? $booking->route?->transport_mode ?? ($booking->service_tier === 'EXPRESS' ? 'AIR / EXPRESS' : 'MULTI-LEG'));
@endphp

<x-ui.card :heading-level="2" :title="__('Route & Transit Corridor')" icon="route" padding="p-4">
    <x-slot:actions>
        @if ($booking->total_distance_km !== null)
            <x-ui.badge tone="slate" size="xs" class="font-mono tabular-nums">
                {{ __('booking.total_distance', ['km' => number_format((float) $booking->total_distance_km, 2)]) }}
            </x-ui.badge>
        @endif
        <x-ui.badge :tone="$statusTone" size="sm" :dot="true">
            {{ __(str_replace('_', ' ', (string) $booking->cargo_status)) }}
        </x-ui.badge>
    </x-slot:actions>

    <div class="space-y-3">
        <div class="grid grid-cols-1 sm:grid-cols-11 gap-3 items-center rounded-xl border border-slate-200 bg-slate-50 p-3.5 text-center">
            <div class="sm:col-span-4 space-y-0.5 min-w-0">
                <span class="text-[11px] font-semibold uppercase tracking-wider text-emerald-700">{{ __('Origin Hub') }}</span>
                <h3 class="font-display text-sm font-bold text-ink-primary break-words">{{ $showOrigHub?->name ?? __('Origin Hub') }}</h3>
                <p class="text-xs text-ink-muted">{{ $directory->formatHubLabel($showOrigHub) }}</p>
            </div>

            <div class="sm:col-span-3 flex flex-col items-center justify-center gap-1">
                <i class="fas fa-arrow-right rotate-90 sm:rotate-0 text-lg text-blue-700" aria-hidden="true"></i>
                <span class="font-mono text-[11px] font-semibold uppercase tracking-wider text-ink-muted">{{ __($showMode) }}</span>
            </div>

            <div class="sm:col-span-4 space-y-0.5 min-w-0">
                <span class="text-[11px] font-semibold uppercase tracking-wider text-blue-700">{{ __('Destination Hub') }}</span>
                <h3 class="font-display text-sm font-bold text-ink-primary break-words">{{ $showDestHub?->name ?? __('Destination Hub') }}</h3>
                <p class="text-xs text-ink-muted">{{ $directory->formatHubLabel($showDestHub) }}</p>
            </div>
        </div>

        <dl class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                <dt class="text-ink-muted">{{ __('Booking Model & Tier') }}</dt>
                <dd class="mt-1 font-semibold text-ink-primary">
                    {{ __(str_replace('_', ' ', (string) $booking->booking_type)) }} &bull; {{ __($booking->service_tier ?? 'REGULAR') }}
                </dd>
            </div>
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                <dt class="text-ink-muted">{{ __('Cargo Classification') }}</dt>
                <dd class="mt-1 font-semibold text-ink-primary">{{ __(str_replace('_', ' ', (string) $booking->cargo_type)) }}</dd>
            </div>
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                <dt class="text-ink-muted">{{ __('Customs Clearance Channel') }}</dt>
                <dd class="mt-1">
                    <x-ui.badge :tone="$channelTone" :status="$channelRaw" size="xs">{{ __(str_replace('_', ' ', $channelRaw)) }}</x-ui.badge>
                </dd>
            </div>

            @if ($booking->origin_address || $booking->destination_address)
                <div class="sm:col-span-3 grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <dt class="text-ink-muted">{{ __('Pickup Address') }}</dt>
                        <dd class="mt-1 font-medium text-ink-primary break-words">{{ $booking->origin_address ?? __('Pinned Map Location') }}</dd>
                        @if ($booking->pickup_instructions)
                            <dt class="mt-2">{{ __('Pickup instructions') }}</dt>
                            <dd class="break-words">{{ $booking->pickup_instructions }}</dd>
                        @endif
                        @include('components.shipment.departure')
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <dt class="text-ink-muted">{{ __('Delivery Address') }}</dt>
                        <dd class="mt-1 font-medium text-ink-primary break-words">{{ $booking->destination_address ?? __('Pinned Map Location') }}</dd>
                    </div>
                </div>
            @endif
        </dl>
    </div>
</x-ui.card>

@if ($booking->shipmentLegs && $booking->shipmentLegs->isNotEmpty())
    <x-ui.card :title="__('Multi-Leg Routing Chain')" icon="route" padding="p-4">
        <x-ui.table :dense="true" :card-mobile="true">
            <x-slot:head>
                <tr>
                    <th>#</th>
                    <th>{{ __('Leg Type') }}</th>
                    <th>{{ __('Mode') }}</th>
                    <th>{{ __('Segment') }}</th>
                    <th>{{ __('Leg Fee') }}</th>
                    <th>{{ __('booking.distance_label') }}</th>
                    <th>{{ __('Customs') }}</th>
                    <th>{{ __('Status') }}</th>
                </tr>
            </x-slot:head>

            @foreach ($booking->shipmentLegs->sortBy('sequence_order') as $leg)
                @php
                    $segFrom = $leg->leg_type === 'FIRST_MILE' ? __('Pickup') : ($directory->formatHubLabel($leg->fromHub) ?: __('Pickup'));
                    $segTo = $leg->leg_type === 'LAST_MILE' ? __('Delivery') : ($directory->formatHubLabel($leg->toHub) ?: __('Delivery'));
                    $legCustomsStatus = $leg->customs_status ?: null;
                @endphp
                <tr>
                    <td data-label="#" class="font-mono font-bold text-ink-primary">{{ $leg->sequence_order }}</td>
                    <td data-label="{{ __('Leg Type') }}">
                        <x-ui.badge tone="slate" size="xs">{{ __(ucwords(strtolower(str_replace('_', ' ', (string) $leg->leg_type)))) }}</x-ui.badge>
                    </td>
                    <td data-label="{{ __('Mode') }}" class="font-mono text-xs font-semibold text-blue-700">{{ __($leg->transport_mode) }}</td>
                    <td data-label="{{ __('Segment') }}" class="text-xs text-ink-primary whitespace-nowrap">
                        {{ $segFrom }} &rarr; {{ $segTo }}
                    </td>
                    <td data-label="{{ __('Leg Fee') }}" class="font-mono tabular-nums text-ink-primary whitespace-nowrap">
                        {{ $fx->convertFromIdr((float) $leg->leg_fee_idr, $activeCurrency)['formatted'] }}
                    </td>
                    <td data-label="{{ __('booking.distance_label') }}" class="tabular-nums">{{ $leg->distance_km === null ? '-' : number_format((float) $leg->distance_km, 2).' km' }}</td>
                    <td data-label="{{ __('Customs') }}" class="text-xs">
                        @if ($legCustomsStatus || $leg->customs_notes || $leg->customs_reference)
                            <div class="space-y-1">
                                @if ($legCustomsStatus)
                                    <x-ui.badge :status="$legCustomsStatus" size="xs">{{ __(str_replace('_', ' ', $legCustomsStatus)) }}</x-ui.badge>
                                @endif
                                @if ($leg->customs_reference)
                                    <div class="font-mono text-[11px] text-blue-700">{{ $leg->customs_reference }}</div>
                                @endif
                                @if ($leg->customs_notes)
                                    <p class="text-[11px] text-ink-secondary break-words leading-snug">{{ $leg->customs_notes }}</p>
                                @endif
                                @if ($leg->customs_cleared_at)
                                    <div class="font-mono text-[10px] text-ink-muted tabular-nums">{{ $tz->format($leg->customs_cleared_at, $customerViewer, 'd M Y, H:i') }}</div>
                                @endif
                            </div>
                        @else
                            <span class="text-ink-muted">-</span>
                        @endif
                    </td>
                    <td data-label="{{ __('Status') }}">
                        <x-ui.badge :status="$leg->status" size="xs" />
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    </x-ui.card>
@endif
