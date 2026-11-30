@extends('layouts.dashboard')

@section('title', __('Invoice Dossier: :number', ['number' => $invoice->invoice_number]))

@section('content')
@php
  $statusBadge = match($invoice->payment_status) {
    'PAID_SETTLED' => ['tone' => 'emerald', 'label' => __('PAID & SETTLED')],
    'REFUNDED', 'PARTIALLY_REFUNDED' => ['tone' => 'cyan', 'label' => __('refund.status.' . $invoice->refundDisbursementState())],
    'CANCELLED' => ['tone' => 'crimson', 'label' => __('CANCELLED')],
    default => ['tone' => 'amber', 'label' => __(str_replace('_', ' ', $invoice->payment_status))],
  };
@endphp

<div class="space-y-4 min-w-0">
  <header class="adm-panel px-4 py-3 sm:px-5 flex flex-wrap items-center justify-between gap-3 min-w-0">
    <nav aria-label="{{ __('Breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-xs min-w-0">
      <a
        href="{{ route('admin.invoices.index') }}"
        class="inline-flex min-h-[44px] sm:min-h-0 items-center gap-1.5 font-semibold text-cyan-glow hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow rounded"
      >
        <span aria-hidden="true">&larr;</span>
        <span>{{ __('Master Invoices Ledger') }}</span>
      </a>
      <span class="text-slate-500" aria-hidden="true">/</span>
      <span class="font-mono font-bold text-[#38BDF8] tabular-nums truncate">{{ $invoice->invoice_number }}</span>
      @if($invoice->booking?->tracking_number)
        <span class="hidden sm:inline font-mono text-xs text-slate-400">&middot; {{ $invoice->booking->tracking_number }}</span>
      @endif
    </nav>

    <div class="flex flex-wrap items-center gap-2.5 shrink-0">
      <x-ui.badge :tone="$statusBadge['tone']" size="sm" dot>{{ $statusBadge['label'] }}</x-ui.badge>

      @if(! in_array($invoice->payment_status, ['PAID_SETTLED', 'REFUNDED', 'PARTIALLY_REFUNDED', 'CANCELLED'], true))
        <form
          method="POST"
          action="{{ route('admin.invoices.markPaid', $invoice->id) }}"
          onsubmit="return confirm({{ json_encode(__('Authorize manual bank wire settlement and fund escrow for this invoice?')) }});"
        >
          @csrf
          <x-ui.button type="submit" variant="emerald" size="sm" icon="check" class="sm:min-h-[34px]">
            {{ __('Authorize Manual Settlement') }}
          </x-ui.button>
        </form>
      @endif
    </div>
  </header>

  @if(session('info'))
    <x-ui.alert type="info">{{ session('info') }}</x-ui.alert>
  @endif

  <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start min-w-0">
    <div class="lg:col-span-5 space-y-4 min-w-0">
      @include('admin.invoices.partials.summary-shipper')
    </div>
    <div class="lg:col-span-7 space-y-4 min-w-0">
      @include('admin.invoices.partials.consignment-escrow-transactions')
    </div>
  </div>
</div>
@endsection
