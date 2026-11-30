@extends('layouts.dashboard')

@section('title', __('Verify Consignment: :tracking', ['tracking' => $booking->tracking_number]))

@section('content')
@php
    $latestInvoice = $booking->invoices->first();
    $hubPayStatus = $latestInvoice?->payment_status ?? 'UNPAID';
    $hubPayTone = match ($hubPayStatus) {
        'PAID_SETTLED' => 'emerald',
        'REFUNDED' => 'cyan',
        'PARTIALLY_REFUNDED' => 'indigo',
        'CANCELLED' => 'crimson',
        default => 'amber',
    };
    $hubIsRefundedOrFrozen = ($booking->escrowLedger?->isFrozenOrRefunded() ?? false)
        || $booking->invoices->contains(fn ($inv) => $inv->isRefundedOrPartial() || $inv->payment_status === 'CANCELLED');
    $hubOperationalHalted = $booking->isExecutionHalted() || $booking->cargo_status === 'CUSTOMS_HOLD'
        || $hubIsRefundedOrFrozen
        || $booking->shipmentLegs->contains(fn ($leg) => $leg->status === 'FAILED' || $leg->customs_status === 'CUSTOMS_HOLD');
    $opShowOrigHub = $booking->route?->originPort ?? $booking->originHub;
    $opShowDestHub = $booking->route?->destinationPort ?? $booking->destinationHub;
    $isPaidShipment = $booking->invoices->contains('payment_status', 'PAID_SETTLED');
    $finalLeg = $booking->shipmentLegs->sortByDesc('sequence_order')->first();
    $canOpenEpod = $isPaidShipment && $booking->hasPickupOrLegacyProgress() && ! $hubOperationalHalted
        && $profile?->country_code === $opShowDestHub?->country_code
        && (!$finalLeg || in_array($finalLeg->status, ['ARRIVED_HUB', 'IN_TRANSIT', 'HANDED_OVER', 'COMPLETED'], true));
    $opShowOrigId = $booking->route?->origin_port_id ?? $booking->origin_hub_id ?? '-';
    $opShowDestId = $booking->route?->destination_port_id ?? $booking->destination_hub_id ?? '-';
    $opShowMode = $booking->route?->transport_mode ?? ($booking->service_tier === 'EXPRESS' ? 'AIR / EXPRESS' : 'MULTI-LEG');
    $statusTone = match ($booking->cargo_status) {
        'DRAFT' => 'amber',
        'BOOKED', 'PICKED_UP', 'SAILING', 'IN_TRANSIT' => 'cyan',
        'GATE_IN' => 'indigo',
        'DELIVERED' => 'emerald',
        'FAILED', 'CANCELLED', 'CLAIM_HOLD' => 'crimson',
        default => 'slate',
    };
    $showHud = in_array($booking->cargo_status, ['SAILING', 'IN_TRANSIT', 'OUT_FOR_DELIVERY'], true) || ! empty($liveSnapshot['live']);
    $dwellStorage = app(\App\Modules\Shared\Services\HubDemurrageCalculator::class)->forBooking($booking);
@endphp

<div class="w-full min-w-0 space-y-5">
    {{-- Compact Top Sub-Header Bar --}}
    <header class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] px-4 py-3.5 sm:px-5 flex flex-wrap items-center justify-between gap-3 min-w-0">
        <div class="flex flex-wrap items-center gap-2 min-w-0">
            <a
                href="{{ route('operator.bookings.index') }}"
                class="inline-flex min-h-[44px] sm:min-h-[36px] items-center gap-1.5 text-xs font-medium text-[#A1A7B3] hover:text-[#F3F4F6] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF] rounded-lg px-1.5 -ml-1.5"
            >
                <span aria-hidden="true">&larr;</span>
                <span>{{ __('Back to Consignments') }}</span>
            </a>
            <span class="text-[#7C8494]" aria-hidden="true">/</span>
            <h1 class="font-mono text-sm sm:text-base font-bold tracking-tight text-[#F3F4F6] tabular-nums truncate">
                {{ $booking->tracking_number }}
            </h1>
            <span class="hidden sm:inline text-xs text-[#7C8494] truncate">
                &middot; {{ $booking->shipper?->name ?? __('Shipper') }}
            </span>
        </div>

        <div class="flex flex-wrap items-center gap-2 min-w-0">
            <x-ui.badge :tone="$hubPayTone" size="md">
                {{ __(str_replace('_', ' ', (string) $hubPayStatus)) }}
            </x-ui.badge>
            <x-ui.badge id="liveBookingStatusBadge" :status="$booking->cargo_status" size="md" dot>
                {{ __(str_replace('_', ' ', (string) $booking->cargo_status)) }}
            </x-ui.badge>
            @if ($booking->total_distance_km !== null)
                <span class="inline-flex items-center rounded-full bg-[#13161B] border border-white/[0.10] px-3 py-1 font-mono text-xs font-semibold tabular-nums text-[#F3F4F6]">
                    {{ number_format((float) $booking->total_distance_km, 2) }} km
                </span>
            @endif

            <div class="flex flex-wrap items-center gap-2 sm:pl-2 sm:border-l sm:border-white/[0.08]">
                @if ($isPaidShipment && !$hubOperationalHalted)
                    <x-ui.button :href="route('operator.bookings.label', $booking->id)" variant="secondary" size="sm" icon="file" class="min-h-[44px] sm:min-h-[36px]">
                        {{ __('A6 QR Label') }}
                    </x-ui.button>
                    <x-ui.button :href="route('operator.incidents.create', $booking->id)" variant="danger" size="sm" icon="alert" class="min-h-[44px] sm:min-h-[36px]">
                        {{ __('File Incident') }}
                    </x-ui.button>
                @endif
                @if (! in_array($booking->cargo_status, \App\Modules\Shared\Models\OpsCargoBooking::INACTIVE, true))
                    <x-ui.button :href="route('operator.bookings.eta.edit', $booking->id)" variant="secondary" size="sm" icon="clock" class="min-h-[44px] sm:min-h-[36px]">
                        {{ __('eta_check.edit') }}
                    </x-ui.button>
                @endif
                @if ($canOpenEpod)
                    <x-ui.button :href="route('operator.epod.form', $booking->id)" variant="emerald" size="sm" icon="check" class="min-h-[44px] sm:min-h-[36px]">
                        {{ __('ePOD Terminal') }}
                    </x-ui.button>
                @endif
            </div>
        </div>
    </header>

    @if ($hubIsRefundedOrFrozen)
        <x-ui.alert type="info" :dismissible="false">
            <strong>{{ __('Escrow & Invoice Status (:status):', ['status' => __(str_replace('_', ' ', (string) $hubPayStatus))]) }}</strong>
            {{ __('Dispatch, manifest loading, and ePOD actions are locked because escrow funds have been frozen or refunded.') }}
        </x-ui.alert>
    @elseif ($booking->cargo_status === 'FAILED' || $booking->shipmentLegs->contains('status', 'FAILED'))
        <x-ui.alert type="danger" :dismissible="false">
            <strong>{{ __('Exception Halted:') }}</strong> {{ __('Consignment execution is halted due to a failed leg or operational exception.') }}
        </x-ui.alert>
    @endif

    {{-- 58/42 Split Workspace --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start min-w-0">
        {{-- Left Column (58%): Sticky Live Corridor Map + Consignment Summary & Packing --}}
        <div class="lg:col-span-7 lg:sticky lg:top-20 space-y-4 min-w-0">
            <x-maps.corridor-map
                map-id="operatorBookingMap"
                :title="__('Live Corridor Telemetry')"
                height-class="h-[340px] sm:h-[420px] xl:h-[480px]"
                :show-hud="$showHud"
            />

            @include('operator.cargo_bookings.partials.pickup')
            @include('operator.cargo_bookings.partials.specifications-and-packing')
        </div>

        {{-- Right Column (42%): Stacked Leg Execution Chain + Milestone Feed + Actions + Compliance --}}
        <div class="lg:col-span-5 space-y-4 min-w-0">
            @include('operator.cargo_bookings.partials.legs-and-milestones')
            @include('operator.cargo_bookings.partials.operator-actions')

            @if ($isPaidShipment && !in_array($booking->cargo_status, ['DELIVERED', 'CANCELLED', 'FAILED'], true))
                <x-operations.smart-reroute
                    :booking="$booking"
                    :preview="route('operator.bookings.show', $booking->id)"
                    :apply="route('operator.bookings.reroute', $booking->id)"
                    :recommendations="$recommendations ?? null"
                />
            @endif

            @if ($dwellStorage)
                <x-ui.card :title="__('Warehouse Dwell Time')" icon="clock" padding="p-4">
                    <x-warehouse.dwell-time :booking="$booking" />
                </x-ui.card>
            @endif

            <x-customs.documents :booking="$booking" operator />
            @include('operator.cargo_bookings.partials.customs-clearance')
            <x-shipment.delivery-preference :booking="$booking" />

            @if ($booking->cargo_status === 'DELIVERED' || $booking->rating)
                @php
                    $opTz = app(\App\Modules\Shared\Services\UserTimezoneService::class);
                    $opViewer = auth('operator')->user();
                @endphp
                <x-ui.card :title="__('Customer Shipment Rating')" icon="sparkle" padding="p-4">
                    @if ($booking->rating)
                        <div class="space-y-2.5 text-xs">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-mono text-sm font-bold text-[#FBBF24] tabular-nums" aria-label="{{ __(':star out of 5 stars', ['star' => $booking->rating->rating]) }}">
                                    {{ str_repeat('★', (int) $booking->rating->rating) }}{{ str_repeat('☆', max(0, 5 - (int) $booking->rating->rating)) }}
                                </span>
                                <x-ui.badge tone="emerald" size="xs" class="font-mono tabular-nums">{{ $booking->rating->rating }}/5</x-ui.badge>
                            </div>
                            @if ($booking->rating->comment)
                                <p class="rounded-xl border border-white/[0.08] bg-[#13161B] p-3 text-[#E5E7EB] break-words">{{ $booking->rating->comment }}</p>
                            @else
                                <p class="text-[#A1A7B3]">{{ __('No written comment provided.') }}</p>
                            @endif
                            <p class="font-mono text-[11px] text-[#A1A7B3] tabular-nums">
                                {{ $opTz->format($booking->rating->updated_at ?? $booking->rating->created_at, $opViewer, 'd M Y, H:i') }}
                            </p>
                        </div>
                    @else
                        <p class="text-xs text-[#A1A7B3]">{{ __('Awaiting customer delivery rating.') }}</p>
                    @endif
                </x-ui.card>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
  @include('components.maps.corridor-map-init', [
      'mapElementId' => 'operatorBookingMap',
      'pollUrl' => route('operator.bookings.live', $booking->id, false),
  ])
@endpush
