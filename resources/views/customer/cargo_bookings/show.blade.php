@extends('layouts.dashboard')

@section('title', 'Booking ' . $booking->tracking_number)

@section('content')
@php
    $showHud = in_array($booking->cargo_status, ['SAILING', 'IN_TRANSIT', 'OUT_FOR_DELIVERY'], true) || ! empty($liveSnapshot['live']);
    $tabs = [
        'overview' => 'Overview & Trajectory',
        'cargo' => 'Cargo & Customs Docs',
        'payment' => 'Payment & PDFs',
        'epod' => 'Photos, e-POD & Claim',
    ];
@endphp

<div class="space-y-5 min-w-0">
    <x-layout.page-header
        :title="'Consignment ' . $booking->tracking_number"
        :subtitle="'Registered on ' . $booking->created_at->format('l, d F Y - H:i T')"
        :badge="str_replace('_', ' ', $booking->cargo_status)"
        :badge-tone="$booking->cargo_status === 'DELIVERED' ? 'emerald' : ($booking->cargo_status === 'CANCELLED' ? 'crimson' : 'cyan')"
    >
        <x-slot:breadcrumbs>
            <a href="{{ route('customer.bookings.index') }}" class="inline-flex min-h-[44px] sm:min-h-0 items-center hover:text-cyan-glow transition">My Shipments</a>
            <span aria-hidden="true">/</span>
            <span class="font-mono text-ink-primary">{{ $booking->tracking_number }}</span>
        </x-slot:breadcrumbs>

        <x-slot:actions>
            <x-ui.button :href="route('customer.tracking.show', $booking->id)" variant="primary" size="sm" icon="route">Live Telemetry</x-ui.button>
            <x-ui.button :href="route('customer.bookings.label', $booking->id)" variant="secondary" size="sm" icon="file">A6 QR Label</x-ui.button>
            <x-ui.button :href="config('app.portal_urls.landing') . '/track/' . $booking->tracking_number" target="_blank" rel="noopener noreferrer" variant="secondary" size="sm">
                Public Link
            </x-ui.button>
        </x-slot:actions>
    </x-layout.page-header>

    <x-maps.corridor-map
        map-id="shipmentMap"
        title="Shipment Route & Live Position"
        height-class="min-h-[320px] sm:min-h-[380px]"
        :show-hud="$showHud"
        :initial-status="$booking->cargo_status"
    />

    <div class="flex flex-wrap gap-2 border-b border-border-subtle pb-3" role="tablist" aria-label="Shipment detail tabs">
        @foreach ($tabs as $key => $label)
            <button type="button" role="tab" data-fc-tab="{{ $key }}" aria-selected="{{ $key === 'overview' ? 'true' : 'false' }}"
                class="min-h-[44px] rounded-xl border px-4 py-2 text-xs font-semibold transition cursor-pointer {{ $key === 'overview' ? 'border-cyan-glow bg-cyan-glow/15 text-cyan-glow' : 'border-border-hairline bg-surface-1 text-ink-secondary hover:text-ink-primary' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    <div data-fc-tab-panel="overview" class="space-y-5">
        <x-shipment.share :tracking-number="$booking->tracking_number" />
        @include('customer.cargo_bookings.partials.route-and-legs')
        <x-warehouse.dwell-time :booking="$booking" />
    </div>

    <div data-fc-tab-panel="cargo" class="space-y-5 hidden">
        @include('customer.cargo_bookings.partials.milestones-and-packing')
        <x-customs.documents :booking="$booking" />
        <x-ui.card title="Customs &amp; HS Compliance" icon="shield">
            <dl class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
                <div><dt class="text-ink-muted">HS Code</dt><dd class="mt-1 font-mono font-semibold text-cyan-glow">{{ $booking->hs_code ?? '8471.30' }}</dd></div>
                <div><dt class="text-ink-muted">Customs Channel</dt><dd class="mt-1"><x-ui.badge tone="emerald" size="xs">{{ $booking->customs_channel ?? 'GREEN_CHANNEL' }}</x-ui.badge></dd></div>
                <div><dt class="text-ink-muted">Declared Value</dt><dd class="mt-1 font-mono font-semibold text-ink-primary">IDR {{ number_format((float) $booking->declared_goods_value, 0, ',', '.') }}</dd></div>
            </dl>
        </x-ui.card>
    </div>

    <div data-fc-tab-panel="payment" class="grid grid-cols-1 lg:grid-cols-12 gap-5 hidden">
        <div class="lg:col-span-6 space-y-5">@include('customer.cargo_bookings.partials.sidebar-passport')</div>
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

    <div data-fc-tab-panel="epod" class="space-y-5 hidden">
        <x-ui.card title="Electronic Proof of Delivery (e-POD) &amp; Claim Status" icon="check">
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
@endsection

@push('scripts')
  @include('customer.tracking_events.partials.corridor-map-script')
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
            t.className = 'min-h-[44px] rounded-xl border px-4 py-2 text-xs font-semibold transition cursor-pointer ' +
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
      if (window.location.hash === "#customs") {
        document.querySelector('[data-fc-tab="cargo"]')?.click();
      } else if (window.location.hash === '#rating') {
        document.querySelector('[data-fc-tab="epod"]')?.click();
        document.getElementById('rating')?.scrollIntoView();
      }
      @endif
    })();
  </script>
@endpush
