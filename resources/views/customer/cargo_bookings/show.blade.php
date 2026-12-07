@extends('layouts.dashboard')

@section('title', __('Booking') . ' ' . $booking->tracking_number)
@section('align-dashboard-content', '1')
@section('cockpit-viewport', 'lg:h-dvh lg:overflow-hidden')

@section('content')
@php
    $fx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
    $tz = app(\App\Modules\Shared\Services\UserTimezoneService::class);
    $customerViewer = auth('customer')->user();
    $activeCurrency = $fx->activeCurrency();
    $declaredFormatted = $fx->convertFromIdr((float) $booking->declared_goods_value, $activeCurrency)['formatted'];
    $hasPaidInvoice = $booking->invoices->contains('payment_status', 'PAID_SETTLED');
    $canTrack = $hasPaidInvoice && $booking->cargo_status !== 'CANCELLED';
    $canCancel = ! $hasPaidInvoice && in_array($booking->cargo_status, ['DRAFT', 'BOOKED'], true)
        && ! $booking->hasPickupOrLegacyProgress();
    $canDownloadLabel = ! in_array($booking->cargo_status, ['CANCELLED', 'FAILED'], true);
    $isTerminalBooking = in_array($booking->cargo_status, ['DELIVERED', 'CANCELLED', 'FAILED'], true);
    $deletableCustomsDocs = $isTerminalBooking
        ? collect()
        : $booking->customsDocuments->where('verification_status', '!=', 'VERIFIED');
    $channelRaw = strtoupper((string) ($booking->customs_channel ?: 'GREEN_CHANNEL'));
    $channelTone = match (true) {
        str_contains($channelRaw, 'RED') => 'crimson',
        str_contains($channelRaw, 'YELLOW') || str_contains($channelRaw, 'AMBER') => 'amber',
        default => 'emerald',
    };
    $tabs = [
        'overview' => __('Overview & Route'),
        'cargo' => __('Cargo & Customs'),
        'payment' => __('Payment & Escrow'),
        'epod' => __('e-POD & Claims'),
    ];
@endphp

<div class="flex min-h-0 flex-1 flex-col gap-3">
    <div class="shrink-0">
        <x-layout.page-header :title="__('Consignment') . ' ' . $booking->tracking_number">
            <x-slot:breadcrumbs>
                <a href="{{ route('customer.bookings.index') }}" class="inline-flex min-h-[36px] sm:min-h-0 items-center text-blue-700 hover:underline">{{ __('nav.my_bookings') }}</a>
                <span aria-hidden="true">/</span>
                <span aria-current="page" class="font-mono text-ink-primary">{{ $booking->tracking_number }}</span>
            </x-slot:breadcrumbs>

            <x-slot:actions>
                @if ($canTrack)
                    <x-ui.button :href="route('customer.tracking.show', $booking->id)" variant="primary" size="sm" icon="map">{{ __('Live Tracking') }}</x-ui.button>
                @endif
                @if ($canDownloadLabel)
                    <x-ui.button :href="route('customer.bookings.label', $booking->id)" variant="secondary" size="sm" icon="file">{{ __('A6 QR Label') }}</x-ui.button>
                @endif
                @if ($canCancel)
                    <form method="POST" action="{{ route('customer.bookings.cancel', $booking->id) }}" onsubmit="return confirm({{ json_encode(__('Are you sure you want to cancel this consignment?')) }});">
                        @csrf
                        @method('DELETE')
                        <x-ui.button type="submit" variant="danger" size="sm">{{ __('Cancel Consignment') }}</x-ui.button>
                    </form>
                @endif
            </x-slot:actions>
        </x-layout.page-header>
    </div>

    <div class="flex shrink-0 flex-wrap gap-2 border-b border-border-subtle pb-2.5" role="tablist" aria-label="{{ __('Shipment detail tabs') }}">
        @foreach ($tabs as $key => $label)
            <button type="button" role="tab" data-fc-tab="{{ $key }}" aria-selected="{{ $key === 'overview' ? 'true' : 'false' }}"
                class="min-h-[40px] rounded-xl border px-4 py-1.5 text-xs font-semibold transition cursor-pointer border-[#CBD5E1] bg-white text-[#334155] hover:border-blue-300 hover:bg-slate-50 hover:text-[#0F172A] aria-selected:border-[#0F294A] aria-selected:bg-[#0F294A] aria-selected:text-white aria-selected:shadow-sm aria-selected:hover:border-[#0F294A] aria-selected:hover:bg-[#0F294A] aria-selected:hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">
                {{ $label }}
            </button>
        @endforeach
    </div>

    <div class="min-h-0 flex-1 overflow-y-auto pr-0.5">
        <div data-fc-tab-panel="overview" class="space-y-3">
            @include('customer.cargo_bookings.partials.route-and-legs')
            <div id="delivery-slot"><x-shipment.delivery-preference :booking="$booking" :editable="true" /></div>
            <x-warehouse.dwell-time :booking="$booking" />
        </div>

        <div data-fc-tab-panel="cargo" class="space-y-4 hidden">
            @include('customer.cargo_bookings.partials.pickup')
            @include('customer.cargo_bookings.partials.milestones-and-packing')
            <x-customs.documents :booking="$booking" />
            @if ($deletableCustomsDocs->isNotEmpty())
                <x-ui.card :title="__('Manage Unverified Customs Documents')" icon="file" padding="p-4">
                    <ul class="space-y-2 text-xs">
                        @foreach ($deletableCustomsDocs as $doc)
                            <li class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                                <div class="min-w-0 flex items-center gap-2">
                                    <span class="truncate font-semibold text-ink-primary">{{ $doc->original_name }}</span>
                                    <x-ui.badge :status="$doc->verification_status" size="xs" />
                                </div>
                                <form
                                    method="POST"
                                    action="{{ route('customer.bookings.customs.destroy', [$booking, $doc]) }}"
                                    onsubmit="if (!confirm({{ json_encode(__('Remove this unverified customs document?')) }})) return false; const b = this.querySelector('button[type=submit]'); if (b) { b.disabled = true; }"
                                >
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.button type="submit" variant="danger" size="sm">{{ __('Remove') }}</x-ui.button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                </x-ui.card>
            @endif
            <x-ui.card :title="__('Customs & HS Compliance')" icon="shield">
                <dl class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
                    <div><dt class="text-ink-muted">{{ __('HS Code') }}</dt><dd class="mt-1 font-mono font-semibold text-blue-700">{{ $booking->hs_code ?: '-' }}</dd></div>
                    <div><dt class="text-ink-muted">{{ __('Customs Channel') }}</dt><dd class="mt-1"><x-ui.badge :tone="$channelTone" :status="$channelRaw" size="xs">{{ __(str_replace('_', ' ', $channelRaw)) }}</x-ui.badge></dd></div>
                    <div><dt class="text-ink-muted">{{ __('Declared Value') }}</dt><dd class="mt-1 font-mono font-semibold text-ink-primary tabular-nums">{{ $declaredFormatted }}</dd></div>
                </dl>
            </x-ui.card>
        </div>

        <div data-fc-tab-panel="payment" class="grid grid-cols-1 lg:grid-cols-12 gap-4 hidden">
            <div class="lg:col-span-6 space-y-4">@include('customer.cargo_bookings.partials.sidebar-passport')</div>
            <div class="lg:col-span-6">
                <x-ui.card :title="__('3-Stage Escrow Milestones')" icon="shield">
                    <div class="space-y-3 text-xs">
                        <div class="flex items-center justify-between rounded-xl border border-slate-200 bg-slate-50 p-3 text-slate-800">
                            <span>{{ __('Milestone 1 (30% Gate-In / Origin Dispatch)') }}</span>
                            <x-ui.badge :tone="$booking->escrowLedger?->milestone_1_released_at ? 'emerald' : 'slate'" size="xs">{{ $booking->escrowLedger?->milestone_1_released_at ? __('RELEASED') : __('HELD') }}</x-ui.badge>
                        </div>
                        <div class="flex items-center justify-between rounded-xl border border-slate-200 bg-slate-50 p-3 text-slate-800">
                            <span>{{ __('Milestone 2 (40% International Linehaul)') }}</span>
                            <x-ui.badge :tone="$booking->escrowLedger?->milestone_2_released_at ? 'emerald' : 'slate'" size="xs">{{ $booking->escrowLedger?->milestone_2_released_at ? __('RELEASED') : __('HELD') }}</x-ui.badge>
                        </div>
                        <div class="flex items-center justify-between rounded-xl border border-slate-200 bg-slate-50 p-3 text-slate-800">
                            <span>{{ __('Milestone 3 (30% Final ePOD Handover)') }}</span>
                            <x-ui.badge :tone="$booking->escrowLedger?->milestone_3_released_at ? 'emerald' : 'slate'" size="xs">{{ $booking->escrowLedger?->milestone_3_released_at ? __('RELEASED') : __('HELD') }}</x-ui.badge>
                        </div>
                    </div>
                </x-ui.card>
            </div>
        </div>

        <div data-fc-tab-panel="epod" class="space-y-4 hidden">
            <x-ui.card :title="__('Electronic Proof of Delivery (e-POD)')" icon="check">
                @if ($booking->epod)
                    @php
                        $epodRelationLabel = match ($booking->epod->recipient_relation) {
                            'CONSIGNEE' => __('Receiver / Consignee'),
                            'WAREHOUSE' => __('Warehouse Staff'),
                            'FAMILY' => __('Family / Representative'),
                            'SECURITY' => __('Security Desk'),
                            default => $booking->epod->recipient_relation ?: '-',
                        };
                    @endphp
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-12 items-start">
                        <dl class="md:col-span-7 grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                            <div>
                                <dt class="text-ink-muted">{{ __('Recipient') }}</dt>
                                <dd class="mt-1 font-semibold text-ink-primary">{{ $booking->epod->recipient_name }}</dd>
                            </div>
                            <div>
                                <dt class="text-ink-muted">{{ __('Recipient Relation') }}</dt>
                                <dd class="mt-1 font-medium text-ink-primary">{{ $epodRelationLabel }}</dd>
                            </div>
                            <div>
                                <dt class="text-ink-muted">{{ __('Recipient Phone') }}</dt>
                                <dd class="mt-1 font-mono tabular-nums text-ink-primary">{{ $booking->epod->recipient_phone ?: '-' }}</dd>
                            </div>
                            <div>
                                <dt class="text-ink-muted">{{ __('Delivered At') }}</dt>
                                <dd class="mt-1 font-mono tabular-nums text-ink-primary">{{ $tz->format($booking->epod->confirmed_at ?? $booking->epod->created_at, $customerViewer, 'd M Y, H:i T') }}</dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-ink-muted">{{ __('Delivery GPS Coordinates') }}</dt>
                                <dd class="mt-1 font-mono tabular-nums text-ink-primary">
                                    @if ($booking->epod->latitude !== null && $booking->epod->longitude !== null)
                                        {{ number_format((float) $booking->epod->latitude, 5) }}, {{ number_format((float) $booking->epod->longitude, 5) }}
                                    @else
                                        -
                                    @endif
                                </dd>
                            </div>
                        </dl>
                        <div class="md:col-span-5">
                            <div class="text-xs text-ink-muted mb-1.5">{{ __('Electronic Signature') }}</div>
                            @if ($hasSignatureImage)
                                <div class="rounded-xl border border-slate-200 bg-white p-3 flex items-center justify-center min-h-[112px]">
                                    <img
                                        src="{{ route('customer.bookings.epod.signature', $booking->id) }}"
                                        alt="{{ __('Recipient electronic signature') }}"
                                        class="h-32 w-full object-contain"
                                        loading="lazy" decoding="async"
                                    >
                                </div>
                            @else
                                <p class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs text-ink-muted">{{ __('No signature image attached.') }}</p>
                            @endif
                        </div>
                    </div>
                @else
                    <p class="text-xs text-ink-muted">{{ __('e-POD signature and inspection proof will appear upon final-mile delivery completion.') }}</p>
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
      const storageKey = 'fc_active_tab_{{ $booking->id }}';
      const tabs = document.querySelectorAll('[data-fc-tab]');
      const panels = document.querySelectorAll('[data-fc-tab-panel]');
      function activateTab(target) {
        if (!target) return;
        tabs.forEach(function (t) {
          const on = t.getAttribute('data-fc-tab') === target;
          t.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        panels.forEach(function (p) {
          p.classList.toggle('hidden', p.getAttribute('data-fc-tab-panel') !== target);
        });
      }
      tabs.forEach(function (tab) {
        tab.addEventListener('click', function () {
          const key = tab.getAttribute('data-fc-tab');
          activateTab(key);
          try { sessionStorage.setItem(storageKey, key); } catch (_) {}
        });
      });
      panels.forEach(function (panel) {
        panel.querySelectorAll('form').forEach(function (form) {
          form.addEventListener('submit', function () {
            const key = panel.getAttribute('data-fc-tab-panel');
            try { if (key) sessionStorage.setItem(storageKey, key); } catch (_) {}
          });
        });
      });
      function applyHash() {
        const hash = window.location.hash;
        if (hash === '#customs' || hash === '#cargo') {
          activateTab('cargo');
          if (hash === '#customs') document.getElementById('customs')?.scrollIntoView();
          return true;
        }
        if (hash === '#payment') {
          activateTab('payment');
          return true;
        }
        if (hash === '#epod' || hash === '#claims' || hash === '#rating') {
          activateTab('epod');
          if (hash === '#rating' || hash === '#claims') {
            document.getElementById(hash.slice(1))?.scrollIntoView();
          }
          return true;
        }
        if (hash === '#overview' || hash === '#delivery-slot') {
          activateTab('overview');
          if (hash === '#delivery-slot') document.getElementById('delivery-slot')?.scrollIntoView();
          return true;
        }
        return false;
      }
      @if ($errors->hasAny(['document', 'document_type']))
        activateTab('cargo');
        document.getElementById('customs')?.scrollIntoView();
      @elseif ($errors->hasAny(['category', 'description', 'photo']))
        activateTab('epod');
        document.getElementById('claims')?.scrollIntoView();
      @elseif ($errors->hasAny(['rating', 'comment']))
        activateTab('epod');
        document.getElementById('rating')?.scrollIntoView();
      @elseif ($errors->hasAny(['delivery_slot_preference', 'delivery_slot_notes']))
        activateTab('overview');
        document.getElementById('delivery-slot')?.scrollIntoView();
      @else
        if (!applyHash()) {
          try {
            const saved = sessionStorage.getItem(storageKey);
            if (saved) {
              activateTab(saved);
              sessionStorage.removeItem(storageKey);
            }
          } catch (_) {}
        }
      @endif
      window.addEventListener('hashchange', applyHash);
    })();
  </script>
@endpush
