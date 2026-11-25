@extends('layouts.dashboard')

@section('title', 'Booking ' . $booking->tracking_number)
@section('align-dashboard-content', '1')
@section('cockpit-viewport', 'lg:h-dvh lg:overflow-hidden')

@section('content')
@php
    $fx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
    $activeCurrency = $fx->activeCurrency();
    $declaredFormatted = $fx->convertFromIdr((float) $booking->declared_goods_value, $activeCurrency)['formatted'];
    $hasPaidInvoice = $booking->invoices->contains('payment_status', 'PAID_SETTLED');
    $canTrack = $hasPaidInvoice && $booking->cargo_status !== 'CANCELLED';
    $canCancel = ! $hasPaidInvoice && in_array($booking->cargo_status, ['DRAFT', 'BOOKED'], true);
    $tabs = [
        'overview' => 'Overview & Route',
        'cargo' => 'Cargo & Customs',
        'payment' => 'Payment & Escrow',
        'epod' => 'e-POD & Claims',
    ];
@endphp

<div class="flex min-h-0 flex-1 flex-col gap-3">
    <div class="shrink-0">
        <x-layout.page-header :title="'Consignment ' . $booking->tracking_number">
            <x-slot:breadcrumbs>
                <a href="{{ route('customer.bookings.index') }}" class="inline-flex min-h-[36px] sm:min-h-0 items-center text-cyan-glow hover:underline">{{ __('nav.my_bookings') }}</a>
                <span aria-hidden="true">/</span>
                <span class="font-mono text-ink-primary">{{ $booking->tracking_number }}</span>
            </x-slot:breadcrumbs>

            <x-slot:actions>
                @if ($canTrack)
                    <x-ui.button :href="route('customer.tracking.show', $booking->id)" variant="primary" size="sm" icon="map">Live Tracking</x-ui.button>
                @endif
                <x-ui.button :href="route('customer.bookings.label', $booking->id)" variant="secondary" size="sm" icon="file">A6 QR Label</x-ui.button>
                @if ($canCancel)
                    <form method="POST" action="{{ route('customer.bookings.cancel', $booking->id) }}" onsubmit="return confirm('Are you sure you want to cancel this consignment?');">
                        @csrf
                        @method('DELETE')
                        <x-ui.button type="submit" variant="danger" size="sm">Cancel Consignment</x-ui.button>
                    </form>
                @endif
            </x-slot:actions>
        </x-layout.page-header>
    </div>

    <div class="flex shrink-0 flex-wrap gap-2 border-b border-border-subtle pb-2.5" role="tablist" aria-label="Shipment detail tabs">
        @foreach ($tabs as $key => $label)
            <button type="button" role="tab" data-fc-tab="{{ $key }}" aria-selected="{{ $key === 'overview' ? 'true' : 'false' }}"
                class="min-h-[40px] rounded-xl border px-4 py-1.5 text-xs font-semibold transition cursor-pointer {{ $key === 'overview' ? 'border-cyan-glow bg-cyan-glow/15 text-cyan-glow' : 'border-border-hairline bg-surface-1 text-ink-secondary hover:text-ink-primary' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    <div class="min-h-0 flex-1 overflow-y-auto pr-0.5">
        <div data-fc-tab-panel="overview" class="space-y-4">
            @include('customer.cargo_bookings.partials.route-and-legs')
            <x-warehouse.dwell-time :booking="$booking" />
        </div>

        <div data-fc-tab-panel="cargo" class="space-y-4 hidden">
            @include('customer.cargo_bookings.partials.milestones-and-packing')
            <x-customs.documents :booking="$booking" />
            <x-ui.card title="Customs &amp; HS Compliance" icon="shield">
                <dl class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
                    <div><dt class="text-ink-muted">HS Code</dt><dd class="mt-1 font-mono font-semibold text-cyan-glow">{{ $booking->hs_code ?: '—' }}</dd></div>
                    <div><dt class="text-ink-muted">Customs Channel</dt><dd class="mt-1"><x-ui.badge tone="emerald" size="xs">{{ str_replace('_', ' ', $booking->customs_channel ?? 'GREEN_CHANNEL') }}</x-ui.badge></dd></div>
                    <div><dt class="text-ink-muted">Declared Value</dt><dd class="mt-1 font-mono font-semibold text-ink-primary tabular-nums">{{ $declaredFormatted }}</dd></div>
                </dl>
            </x-ui.card>
        </div>

        <div data-fc-tab-panel="payment" class="grid grid-cols-1 lg:grid-cols-12 gap-4 hidden">
            <div class="lg:col-span-6 space-y-4">@include('customer.cargo_bookings.partials.sidebar-passport')</div>
            <div class="lg:col-span-6">
                <x-ui.card title="3-Stage Escrow Milestones" icon="shield">
                    <div class="space-y-3 text-xs">
                        <div class="flex items-center justify-between rounded-xl border border-border-subtle bg-surface-0/70 p-3">
                            <span>Milestone 1 (30% Gate-In / Origin Dispatch)</span>
                            <x-ui.badge :tone="$booking->escrowLedger?->milestone_1_released_at ? 'emerald' : 'slate'" size="xs">{{ $booking->escrowLedger?->milestone_1_released_at ? 'RELEASED' : 'HELD' }}</x-ui.badge>
                        </div>
                        <div class="flex items-center justify-between rounded-xl border border-border-subtle bg-surface-0/70 p-3">
                            <span>Milestone 2 (40% International Linehaul)</span>
                            <x-ui.badge :tone="$booking->escrowLedger?->milestone_2_released_at ? 'emerald' : 'slate'" size="xs">{{ $booking->escrowLedger?->milestone_2_released_at ? 'RELEASED' : 'HELD' }}</x-ui.badge>
                        </div>
                        <div class="flex items-center justify-between rounded-xl border border-border-subtle bg-surface-0/70 p-3">
                            <span>Milestone 3 (30% Final ePOD Handover)</span>
                            <x-ui.badge :tone="$booking->escrowLedger?->milestone_3_released_at ? 'emerald' : 'slate'" size="xs">{{ $booking->escrowLedger?->milestone_3_released_at ? 'RELEASED' : 'HELD' }}</x-ui.badge>
                        </div>
                    </div>
                </x-ui.card>
            </div>
        </div>

        <div data-fc-tab-panel="epod" class="space-y-4 hidden">
            <x-ui.card title="Electronic Proof of Delivery (e-POD)" icon="check">
                @if ($booking->epod)
                    <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                        <div><dt class="text-ink-muted">Recipient</dt><dd class="mt-1 font-semibold text-ink-primary">{{ $booking->epod->recipient_name }}</dd></div>
                        <div><dt class="text-ink-muted">Delivered At</dt><dd class="mt-1 font-mono text-ink-primary">{{ ($booking->epod->confirmed_at ?? $booking->epod->created_at)?->format('d M Y, H:i T') }}</dd></div>
                    </dl>
                @else
                    <p class="text-xs text-ink-muted">e-POD signature and inspection proof will appear upon final-mile delivery completion.</p>
                @endif
            </x-ui.card>

            <x-ui.photo-gallery :photos="$booking->inspectionPhotos" role="customer" />
            @include('customer.cargo_bookings.partials.claims')
            <div id="rating"><x-shipment.rating :booking="$booking" /></div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
  <script>
    (function () {
      const tabs = document.querySelectorAll('[data-fc-tab]');
      const panels = document.querySelectorAll('[data-fc-tab-panel]');
      tabs.forEach(function (tab) {
        tab.addEventListener('click', function () {
          const target = tab.getAttribute('data-fc-tab');
          tabs.forEach(function (t) {
            const on = t.getAttribute('data-fc-tab') === target;
            t.setAttribute('aria-selected', String(on));
            t.className = 'min-h-[40px] rounded-xl border px-4 py-1.5 text-xs font-semibold transition cursor-pointer ' +
              (on ? 'border-cyan-glow bg-cyan-glow/15 text-cyan-glow' : 'border-border-hairline bg-surface-1 text-ink-secondary hover:text-ink-primary');
          });
          panels.forEach(function (p) {
            p.classList.toggle('hidden', p.getAttribute('data-fc-tab-panel') !== target);
          });
        });
      });
      @if (session('success') || $errors->hasAny(['category', 'description', 'photo']))
        document.querySelector('[data-fc-tab="epod"]')?.click();
      @else
      if (window.location.hash === '#customs') {
        document.querySelector('[data-fc-tab="cargo"]')?.click();
      } else if (window.location.hash === '#rating') {
        document.querySelector('[data-fc-tab="epod"]')?.click();
        document.getElementById('rating')?.scrollIntoView();
      }
      @endif
    })();
  </script>
@endpush
