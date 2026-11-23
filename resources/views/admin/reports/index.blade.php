@extends('layouts.dashboard')

@section('title', 'Reports & Data Export Center — FastCargo Admin')

@section('content')
@php
  $invoiceOptions = [
    '' => 'All Statuses',
    'PAID_SETTLED' => 'PAID_SETTLED (Completed)',
    'UNPAID' => 'UNPAID (Pending)',
    'REFUNDED' => 'REFUNDED',
    'PARTIALLY_REFUNDED' => 'PARTIALLY_REFUNDED',
    'CANCELLED' => 'CANCELLED',
    'EXPIRED' => 'EXPIRED',
    'FAILED' => 'FAILED',
  ];
  $escrowOptions = [
    '' => 'All Statuses',
    'HELD_IN_ESCROW' => 'HELD_IN_ESCROW',
    'PARTIALLY_RELEASED' => 'PARTIALLY_RELEASED',
    'FULLY_SETTLED' => 'FULLY_SETTLED',
    'DISPUTE_FROZEN' => 'DISPUTE_FROZEN',
    'REFUNDED' => 'REFUNDED',
    'PARTIAL_REFUNDED' => 'PARTIAL_REFUNDED',
  ];
  $manifestOptions = [
    '' => 'All Statuses',
    'OPEN' => 'OPEN (Draft)',
    'LOCKED_SEALED' => 'LOCKED_SEALED',
    'SAILING' => 'SAILING (In Transit)',
    'ARRIVED' => 'ARRIVED',
  ];
  $bookingOptions = [
    '' => 'All Statuses',
    'BOOKED' => 'BOOKED',
    'GATE_IN' => 'GATE_IN',
    'CUSTOMS_INSPECTION' => 'CUSTOMS_INSPECTION',
    'SAILING' => 'SAILING',
    'WEATHER_HOLD' => 'WEATHER_HOLD',
    'DELIVERED' => 'DELIVERED',
    'FAILED' => 'FAILED',
    'CANCELLED' => 'CANCELLED',
  ];
@endphp

<div class="space-y-5 min-w-0">
  <x-layout.page-header
    title="Reports &amp; Data Export Center"
    subtitle="Generate verified Excel/CSV managerial exports for financial audit, manifest compliance, and escrow splits."
    badge="UTF-8 BOM Excel-Compatible"
    badge-tone="emerald"
  />

  <x-ui.card title="Executive Summary" icon="file">
    @if ($errors->any())
      <x-ui.alert type="danger">{{ $errors->first() }}</x-ui.alert>
    @endif
    <form action="{{ route('admin.reports.export-pdf') }}" method="GET" class="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
      <x-ui.input name="start_date" type="date" label="Start Date" :value="old('start_date')" />
      <x-ui.input name="end_date" type="date" label="End Date" :value="old('end_date')" />
      <x-ui.button type="submit">Export PDF Executive Summary</x-ui.button>
    </form>
  </x-ui.card>

  <div class="grid grid-cols-1 xl:grid-cols-2 gap-5">
    @include('admin.reports.partials.export-card', [
      'category' => 'invoices',
      'title' => 'Invoices & Revenue Ledger',
      'icon' => 'file',
      'badge' => number_format($counts['invoices']) . ' Invoices',
      'description' => 'Download itemized payment records including QRIS transaction references, gross values, tax, and settlement status.',
      'presets' => ['today' => 'Today', 'last_7_days' => 'Last 7 Days', 'this_month' => 'This Month', 'all' => 'All Time'],
      'withDates' => true,
      'filterType' => 'select',
      'filterId' => 'invoicesStatusFilter',
      'filterLabel' => 'Filter Payment Status',
      'filterOptions' => $invoiceOptions,
      'buttonLabel' => 'Export Invoices CSV',
      'buttonVariant' => 'primary',
    ])

    @include('admin.reports.partials.export-card', [
      'category' => 'escrow',
      'title' => 'Escrow & Revenue Splits',
      'icon' => 'shield',
      'badge' => number_format($counts['escrow']) . ' Escrow Records',
      'description' => 'Export escrow holdings across shipment milestones (30% gate-in, 40% sailing, 30% delivered) and operator 78% share splits.',
      'presets' => ['today' => 'Today', 'last_7_days' => 'Last 7 Days', 'this_month' => 'This Month', 'all' => 'All Time'],
      'withDates' => true,
      'filterType' => 'select',
      'filterId' => 'escrowStatusFilter',
      'filterLabel' => 'Filter Escrow Status',
      'filterOptions' => $escrowOptions,
      'buttonLabel' => 'Export Escrow Ledger CSV',
      'buttonVariant' => 'emerald',
    ])
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
    @include('admin.reports.partials.export-card', [
      'category' => 'manifests',
      'title' => 'Manifests & Fleet Operations',
      'icon' => 'ship',
      'badge' => number_format($counts['manifests']) . ' Manifests',
      'description' => 'Voyage logs, origin/destination corridors, consignment koli counts, and vessel departure/arrival stamps.',
      'presets' => ['this_month' => 'This Month', 'all' => 'All Time'],
      'withDates' => false,
      'filterType' => 'select',
      'filterId' => 'manifestsStatusFilter',
      'filterLabel' => 'Filter Operational Status',
      'filterOptions' => $manifestOptions,
      'buttonLabel' => 'Export Manifests CSV',
      'buttonVariant' => 'secondary',
    ])

    @include('admin.reports.partials.export-card', [
      'category' => 'bookings',
      'title' => 'Waybill Consignments',
      'icon' => 'box',
      'badge' => number_format($counts['bookings']) . ' Bookings',
      'description' => 'Cargo waybill records, shipper identities, declared weights/values, and latest GPS telemetry milestone coordinates.',
      'presets' => ['this_month' => 'This Month', 'all' => 'All Time'],
      'withDates' => false,
      'filterType' => 'select',
      'filterId' => 'bookingsStatusFilter',
      'filterLabel' => 'Filter Cargo Status',
      'filterOptions' => $bookingOptions,
      'buttonLabel' => 'Export Bookings CSV',
      'buttonVariant' => 'amber',
    ])

    @include('admin.reports.partials.export-card', [
      'category' => 'audit',
      'title' => 'Governance Audit Trail',
      'icon' => 'radar',
      'badge' => number_format($counts['audit']) . ' Logs',
      'description' => 'Immutable security logs of administrative actions, password resets, financial changes, and IP addresses.',
      'presets' => ['this_month' => 'This Month', 'all' => 'All Time'],
      'withDates' => false,
      'filterType' => 'text',
      'filterId' => 'auditActionFilterInput',
      'filterLabel' => 'Filter Action Code',
      'filterPlaceholder' => 'e.g. PASSWORD_RESET_REQUESTED',
      'buttonLabel' => 'Export Audit Trail CSV',
      'buttonVariant' => 'danger',
    ])
  </div>
</div>
@endsection
