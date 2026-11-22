@extends('layouts.dashboard')

@section('title', 'Invoice ' . $invoice->invoice_number)

@section('content')
  <x-layout.page-header
    :title="'Invoice ' . $invoice->invoice_number"
    :subtitle="'Issued on ' . $invoice->created_at->format('d F Y') . ' · Due Date: ' . \Carbon\Carbon::parse($invoice->due_date)->format('d F Y')"
  >
    <x-slot:breadcrumbs>
      <a href="{{ route('customer.invoices.index') }}" class="inline-flex min-h-[44px] sm:min-h-0 items-center text-cyan-glow hover:underline">
        &larr; Back to Invoices
      </a>
      <span aria-hidden="true">/</span>
      <span class="font-mono text-ink-secondary">{{ $invoice->invoice_number }}</span>
    </x-slot:breadcrumbs>

    <x-slot:actions>
      <x-ui.button :href="route('customer.invoices.pdf', $invoice->id)" variant="secondary" size="sm" icon="file">
        Download PDF
      </x-ui.button>
    </x-slot:actions>
  </x-layout.page-header>

  <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start min-w-0">
    <div class="lg:col-span-8 min-w-0">
      @include('customer.invoices.partials.document-card')
    </div>

    <div class="lg:col-span-4 min-w-0">
      @include('customer.invoices.partials.payment-gateway-card')
    </div>
  </div>
@endsection

@push('scripts')
  @include('customer.invoices.partials.checkout-poller-script')
@endpush
