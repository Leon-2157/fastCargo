@extends('layouts.dashboard')

@section('title', __('Reports & Data Export Center'))
@section('hide-layout-errors', '1')

@section('content')
@php
  $invoiceOptions = [
    '' => __('All Statuses'),
    'PAID_SETTLED' => __('PAID_SETTLED (Completed)'),
    'UNPAID' => __('UNPAID (Pending)'),
    'OVERDUE' => __('OVERDUE'),
    'PARTIALLY_PAID' => __('PARTIALLY_PAID'),
    'REFUNDED' => __('REFUNDED'),
    'PARTIALLY_REFUNDED' => __('PARTIALLY_REFUNDED'),
    'CANCELLED' => __('CANCELLED'),
    'EXPIRED' => __('EXPIRED'),
    'FAILED' => __('FAILED'),
  ];
  $escrowOptions = [
    '' => __('All Statuses'),
    'HELD_IN_ESCROW' => __('HELD_IN_ESCROW'),
    'PARTIALLY_RELEASED' => __('PARTIALLY_RELEASED'),
    'FULLY_SETTLED' => __('FULLY_SETTLED'),
    'DISPUTE_FROZEN' => __('DISPUTE_FROZEN'),
    'REFUNDED' => __('REFUNDED'),
    'PARTIAL_REFUNDED' => __('PARTIAL_REFUNDED'),
  ];
  $manifestOptions = [
    '' => __('All Statuses'),
    'PREPARING' => __('PREPARING'),
    'OPEN' => __('OPEN (Draft)'),
    'LOCKED_SEALED' => __('LOCKED_SEALED'),
    'SAILING' => __('SAILING (In Transit)'),
    'ARRIVED' => __('ARRIVED'),
    'UNLOADED' => __('UNLOADED'),
  ];
  $bookingOptions = [
    '' => __('All Statuses'),
    'DRAFT' => __('DRAFT'),
    'BOOKED' => __('BOOKED'),
    'PICKED_UP' => __('pickup.picked_up'),
    'GATE_IN' => __('GATE_IN'),
    'CUSTOMS_INSPECTION' => __('CUSTOMS_INSPECTION'),
    'CUSTOMS_CLEARED' => __('CUSTOMS_CLEARED'),
    'CUSTOMS_HOLD' => __('CUSTOMS_HOLD'),
    'IN_TRANSIT' => __('IN_TRANSIT'),
    'SAILING' => __('SAILING'),
    'OUT_FOR_DELIVERY' => __('OUT_FOR_DELIVERY'),
    'WEATHER_HOLD' => __('WEATHER_HOLD'),
    'CLAIM_HOLD' => __('CLAIM_HOLD'),
    'DELIVERED' => __('DELIVERED'),
    'FAILED' => __('FAILED'),
    'CANCELLED' => __('CANCELLED'),
  ];
@endphp

<section aria-label="{{ __('Reports & Data Export Center') }}" class="space-y-3.5 min-w-0 pb-6">
  <span class="sr-only">{{ __('Reports & Data Export Center') }}</span>

  <div class="adm-panel px-4 py-3 min-w-0">
    <div class="flex flex-col xl:flex-row xl:items-end xl:justify-between gap-3 min-w-0">
      <div class="flex items-center gap-3 min-w-0">
        <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-sky-400/15 border border-sky-400/30 text-sky-300">
          <x-icon name="file" :size="18" />
        </span>
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-2">
            <h2 class="font-display text-sm font-semibold text-slate-50 m-0">{{ __('Executive Summary PDF') }}</h2>
            <x-ui.badge tone="emerald" size="xs">{{ __('UTF-8 BOM Excel-Compatible') }}</x-ui.badge>
          </div>
          <p class="mt-0.5 text-xs text-slate-400 leading-snug">
            {{ __('Generate verified Excel/CSV managerial exports for financial audit, manifest compliance, and escrow splits.') }}
          </p>
        </div>
      </div>

      <form action="{{ route('admin.reports.export-pdf') }}" method="GET" class="grid grid-cols-1 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] gap-2.5 sm:items-end shrink-0">
        <x-ui.input
          id="pdfStartDate"
          name="start_date"
          type="date"
          :label="__('Start Date')"
          :value="old('start_date')"
          class="sm:min-h-[38px] text-xs"
        />
        <x-ui.input
          id="pdfEndDate"
          name="end_date"
          type="date"
          :label="__('End Date')"
          :value="old('end_date')"
          class="sm:min-h-[38px] text-xs"
        />
        <x-ui.button type="submit" variant="primary" size="sm" icon="file" class="w-full sm:w-auto sm:min-h-[38px]">
          {{ __('Export PDF Executive Summary') }}
        </x-ui.button>
      </form>
    </div>

    @if ($errors->any())
      <x-ui.alert type="danger" class="mt-2.5">{{ $errors->first() }}</x-ui.alert>
    @endif
  </div>

  <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3.5 items-stretch">
    @include('admin.reports.partials.export-card', [
      'category' => 'invoices',
      'title' => __('Invoices & Revenue Ledger'),
      'icon' => 'file',
      'badge' => __(':count Invoices', ['count' => number_format($counts['invoices'])]),
      'description' => __('Download itemized payment records including QRIS transaction references, gross values, tax, and settlement status.'),
      'presets' => ['today' => __('Today'), 'last_7_days' => __('Last 7 Days'), 'this_month' => __('This Month'), 'all' => __('All Time')],
      'withDates' => true,
      'filterType' => 'select',
      'filterId' => 'invoicesStatusFilter',
      'filterLabel' => __('Filter Payment Status'),
      'filterOptions' => $invoiceOptions,
      'buttonLabel' => __('Export Invoices CSV'),
      'buttonVariant' => 'primary',
    ])

    @include('admin.reports.partials.export-card', [
      'category' => 'escrow',
      'title' => __('Escrow & Revenue Splits'),
      'icon' => 'shield',
      'badge' => __(':count Escrow Records', ['count' => number_format($counts['escrow'])]),
      'description' => __('Export escrow holdings across shipment milestones (30% gate-in, 40% sailing, 30% delivered) and operator 78% share splits.'),
      'presets' => ['today' => __('Today'), 'last_7_days' => __('Last 7 Days'), 'this_month' => __('This Month'), 'all' => __('All Time')],
      'withDates' => true,
      'filterType' => 'select',
      'filterId' => 'escrowStatusFilter',
      'filterLabel' => __('Filter Escrow Status'),
      'filterOptions' => $escrowOptions,
      'buttonLabel' => __('Export Escrow Ledger CSV'),
      'buttonVariant' => 'emerald',
    ])

    @include('admin.reports.partials.export-card', [
      'category' => 'manifests',
      'title' => __('Manifests & Fleet Operations'),
      'icon' => 'ship',
      'badge' => __(':count Manifests', ['count' => number_format($counts['manifests'])]),
      'description' => __('Voyage logs, origin/destination corridors, consignment koli counts, and vessel departure/arrival stamps.'),
      'presets' => ['today' => __('Today'), 'last_7_days' => __('Last 7 Days'), 'this_month' => __('This Month'), 'all' => __('All Time')],
      'withDates' => true,
      'filterType' => 'select',
      'filterId' => 'manifestsStatusFilter',
      'filterLabel' => __('Filter Operational Status'),
      'filterOptions' => $manifestOptions,
      'buttonLabel' => __('Export Manifests CSV'),
      'buttonVariant' => 'secondary',
    ])

    @include('admin.reports.partials.export-card', [
      'category' => 'bookings',
      'title' => __('Waybill Consignments'),
      'icon' => 'box',
      'badge' => __(':count Bookings', ['count' => number_format($counts['bookings'])]),
      'description' => __('Cargo waybill records, shipper identities, declared weights/values, and latest GPS telemetry milestone coordinates.'),
      'presets' => ['today' => __('Today'), 'last_7_days' => __('Last 7 Days'), 'this_month' => __('This Month'), 'all' => __('All Time')],
      'withDates' => true,
      'filterType' => 'select',
      'filterId' => 'bookingsStatusFilter',
      'filterLabel' => __('Filter Cargo Status'),
      'filterOptions' => $bookingOptions,
      'buttonLabel' => __('Export Bookings CSV'),
      'buttonVariant' => 'amber',
    ])

    @include('admin.reports.partials.export-card', [
      'category' => 'audit',
      'title' => __('Governance Audit Trail'),
      'icon' => 'radar',
      'badge' => __(':count Logs', ['count' => number_format($counts['audit'])]),
      'description' => __('Immutable security logs of administrative actions, password resets, financial changes, and IP addresses.'),
      'presets' => ['today' => __('Today'), 'last_7_days' => __('Last 7 Days'), 'this_month' => __('This Month'), 'all' => __('All Time')],
      'withDates' => true,
      'filterType' => 'text',
      'filterId' => 'auditActionFilterInput',
      'filterLabel' => __('Filter Action Code'),
      'filterPlaceholder' => __('e.g. PASSWORD_RESET_REQUESTED'),
      'filterList' => 'auditActionSuggestions',
      'buttonLabel' => __('Export Audit Trail CSV'),
      'buttonVariant' => 'danger',
    ])
  </div>

  @if (! empty($availableAuditActions) && $availableAuditActions->isNotEmpty())
    <datalist id="auditActionSuggestions">
      @foreach ($availableAuditActions as $actionCode)
        <option value="{{ $actionCode }}"></option>
      @endforeach
    </datalist>
  @endif
</section>
@endsection
