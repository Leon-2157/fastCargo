@extends('layouts.dashboard')

@section('title', 'Invoice Dossier — ' . $invoice->invoice_number)

@section('content')
@php
  $statusBadge = match($invoice->payment_status) {
    'PAID_SETTLED' => ['tone' => 'emerald', 'label' => 'PAID & SETTLED'],
    'REFUNDED' => ['tone' => 'cyan', 'label' => 'REFUNDED'],
    'PARTIALLY_REFUNDED' => ['tone' => 'indigo', 'label' => 'PARTIALLY REFUNDED'],
    'CANCELLED' => ['tone' => 'crimson', 'label' => 'CANCELLED'],
    default => ['tone' => 'amber', 'label' => str_replace('_', ' ', $invoice->payment_status)],
  };
@endphp

<div class="space-y-5 min-w-0">
  <x-layout.page-header
    :title="'Invoice Dossier: ' . $invoice->invoice_number"
    subtitle="Billing inspection, escrow funding verification, and gateway settlement audit trail."
    :badge="$statusBadge['label']"
    :badge-tone="$statusBadge['tone']"
  >
    <x-slot:breadcrumbs>
      <a href="{{ route('admin.invoices.index') }}" class="inline-flex min-h-[44px] sm:min-h-0 items-center hover:text-cyan-glow transition">Master Invoices Ledger</a>
      <span aria-hidden="true">/</span>
      <span class="font-mono text-ink-primary">{{ $invoice->invoice_number }}</span>
    </x-slot:breadcrumbs>

    <x-slot:actions>
      <x-ui.button :href="route('admin.invoices.index')" variant="secondary" size="sm">
        Back to Master Invoices Ledger
      </x-ui.button>

      @if(! in_array($invoice->payment_status, ['PAID_SETTLED', 'REFUNDED', 'PARTIALLY_REFUNDED', 'CANCELLED'], true))
        <form
          method="POST"
          action="{{ route('admin.invoices.markPaid', $invoice->id) }}"
          onsubmit="return confirm('Authorize manual bank wire settlement and fund escrow for this invoice?');"
        >
          @csrf
          <x-ui.button type="submit" variant="emerald" size="sm" icon="check">
            Authorize Manual Settlement
          </x-ui.button>
        </form>
      @endif
    </x-slot:actions>
  </x-layout.page-header>

  @if(session('info'))
    <x-ui.alert type="info">{{ session('info') }}</x-ui.alert>
  @endif

  <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start min-w-0">
    <div class="lg:col-span-5 space-y-5 min-w-0">
      @include('admin.invoices.partials.summary-shipper')
    </div>
    <div class="lg:col-span-7 space-y-5 min-w-0">
      @include('admin.invoices.partials.consignment-escrow-transactions')
    </div>
  </div>
</div>
@endsection
