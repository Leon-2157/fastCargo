@extends('layouts.dashboard')

@section('title', 'Verify Consignment: ' . $booking->tracking_number)

@section('content')
@php
    $latestInvoice = $booking->invoices->first();
    $hubPayStatus = $latestInvoice?->payment_status ?? 'UNPAID';
    $hubIsRefundedOrFrozen = ($booking->escrowLedger?->isFrozenOrRefunded() ?? false)
        || $booking->invoices->contains(fn ($inv) => $inv->isRefundedOrPartial() || $inv->payment_status === 'CANCELLED');
    $hubOperationalHalted = in_array($booking->cargo_status, ['FAILED', 'CANCELLED', 'DELIVERED', 'CLAIM_HOLD'], true)
        || $hubIsRefundedOrFrozen
        || $booking->shipmentLegs->contains('status', 'FAILED');
    $opShowOrigHub = $booking->route?->originPort ?? $booking->originHub;
    $opShowDestHub = $booking->route?->destinationPort ?? $booking->destinationHub;
    $opShowOrigId = $booking->route?->origin_port_id ?? $booking->origin_hub_id ?? '—';
    $opShowDestId = $booking->route?->destination_port_id ?? $booking->destination_hub_id ?? '—';
    $opShowMode = $booking->route?->transport_mode ?? ($booking->service_tier === 'EXPRESS' ? 'AIR / EXPRESS' : 'MULTI-LEG');
    $statusTone = match ($booking->cargo_status) {
        'DRAFT' => 'amber',
        'BOOKED', 'SAILING', 'IN_TRANSIT' => 'cyan',
        'GATE_IN' => 'indigo',
        'DELIVERED' => 'emerald',
        'FAILED', 'CANCELLED', 'CLAIM_HOLD' => 'crimson',
        default => 'slate',
    };
@endphp

<div class="space-y-5 min-w-0">
    <x-layout.page-header
        :title="'Inspection Terminal: ' . $booking->tracking_number"
        :subtitle="'Shipper: ' . ($booking->shipper?->name ?? 'Shipper') . ' (' . ($booking->shipper?->email ?? 'Shipper') . ')'"
        :badge="str_replace('_', ' ', $booking->cargo_status)"
        :badge-tone="$statusTone"
    >
        <x-slot:breadcrumbs>
            <a href="{{ route('operator.bookings.index') }}" class="inline-flex min-h-[44px] sm:min-h-0 items-center hover:text-cyan-glow transition">Consignments</a>
            <span aria-hidden="true">/</span>
            <span class="font-mono text-ink-primary">{{ $booking->tracking_number }}</span>
        </x-slot:breadcrumbs>
        <x-slot:actions>
            <x-ui.button :href="route('operator.bookings.index')" variant="secondary" size="sm">
                Back to Consignments
            </x-ui.button>
            <x-ui.button :href="route('operator.bookings.label', $booking->id)" variant="secondary" size="sm" icon="file">
                A6 QR Label
            </x-ui.button>
            @if (! $hubOperationalHalted)
                <x-ui.button :href="route('operator.epod.form', $booking->id)" variant="emerald" size="sm" icon="check">
                    ePOD Terminal
                </x-ui.button>
            @endif
            <x-ui.button :href="route('operator.incidents.create', $booking->id)" variant="danger" size="sm" icon="alert">
                File Incident
            </x-ui.button>
        </x-slot:actions>
    </x-layout.page-header>

    @if ($hubIsRefundedOrFrozen)
        <x-ui.alert type="info" :dismissible="false">
            <strong>Escrow &amp; Invoice Status ({{ $hubPayStatus }}):</strong>
            Dispatch, manifest loading, and ePOD actions are locked because escrow funds have been frozen or refunded.
        </x-ui.alert>
    @elseif ($booking->cargo_status === 'FAILED' || $booking->shipmentLegs->contains('status', 'FAILED'))
        <x-ui.alert type="danger" :dismissible="false">
            <strong>Exception Halted:</strong> Consignment execution is halted due to a failed leg or operational exception.
        </x-ui.alert>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start min-w-0">
        <div class="lg:col-span-8 space-y-5 min-w-0">
            @include('operator.cargo_bookings.partials.specifications-and-packing')
            <x-maps.corridor-map map-id="operatorBookingMap" title="Shipment Route &amp; Live Position" :initial-status="$booking->cargo_status" />
            @include('operator.cargo_bookings.partials.legs-and-milestones')
        <x-warehouse.dwell-time :booking="$booking" />
            <x-customs.documents :booking="$booking" operator />
            @include('operator.cargo_bookings.partials.customs-clearance')
        </div>

        <div class="lg:col-span-4 space-y-5 min-w-0">
            @include('operator.cargo_bookings.partials.operator-actions')
            <x-shipment.delivery-preference :booking="$booking" />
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
