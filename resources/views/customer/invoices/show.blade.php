@extends('layouts.dashboard')

@section('title', __('Invoice') . ' ' . $invoice->invoice_number)
@section('align-dashboard-content', '1')
@section('cockpit-viewport', 'lg:h-dvh lg:overflow-hidden')

@section('content')
  <div class="flex min-h-0 flex-1 flex-col gap-3">
    <div class="shrink-0">
      <x-layout.page-header :title="__('Invoice') . ' ' . $invoice->invoice_number">
        <x-slot:breadcrumbs>
          <a href="{{ route('customer.invoices.index') }}" class="inline-flex min-h-[36px] sm:min-h-0 items-center text-blue-700 hover:underline">
            {{ __('nav.invoices_pay') }}
          </a>
          <span aria-hidden="true">/</span>
          <span aria-current="page" class="font-mono text-ink-primary">{{ $invoice->invoice_number }}</span>
        </x-slot:breadcrumbs>

        <x-slot:actions>
          <x-ui.button :href="route('customer.invoices.pdf', $invoice->id)" variant="secondary" size="sm" icon="file">
            {{ __('Download PDF') }}
          </x-ui.button>
        </x-slot:actions>
      </x-layout.page-header>
    </div>

    <div class="grid min-h-0 flex-1 grid-cols-1 items-stretch gap-3 lg:grid-cols-12">
      <div class="min-h-0 min-w-0 lg:col-span-8">
        @include('customer.invoices.partials.document-card')
      </div>

      <div class="min-h-0 min-w-0 lg:col-span-4">
        @include('customer.invoices.partials.payment-gateway-card')
      </div>
    </div>
  </div>
@endsection

@push('scripts')
  @include('customer.invoices.partials.checkout-poller-script')
@endpush
