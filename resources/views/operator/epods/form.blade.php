@extends('layouts.dashboard')

@section('title', 'Electronic Proof of Delivery (ePOD)')

@section('content')
    <x-shipment.delivery-preference :booking="$booking" />
@php
    $epodHub = $booking->destinationHub ?? $booking->route?->destinationPort;
    $epodDefaultLat = $booking->destination_lat ?? $epodHub?->latitude ?? 1.2654;
    $epodDefaultLng = $booking->destination_lng ?? $epodHub?->longitude ?? 103.8198;
@endphp

<div class="space-y-5 min-w-0">
    <x-layout.page-header
        title="Electronic Proof of Delivery (ePOD)"
        :subtitle="'Consignment: ' . $booking->tracking_number . ' • Shipper: ' . ($booking->shipper?->name ?? 'Shipper')"
        badge="FINAL MILE HANDOVER"
        badge-tone="emerald"
    >
        <x-slot:breadcrumbs>
            <a href="{{ route('operator.bookings.show', $booking->id) }}" class="inline-flex min-h-[44px] sm:min-h-0 items-center hover:text-cyan-glow transition">{{ $booking->tracking_number }}</a>
            <span aria-hidden="true">/</span>
            <span class="text-ink-primary">ePOD Terminal</span>
        </x-slot:breadcrumbs>
        <x-slot:actions>
            <x-ui.button :href="route('operator.bookings.show', $booking->id)" variant="secondary" size="sm">
                Back to Consignment
            </x-ui.button>
        </x-slot:actions>
    </x-layout.page-header>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start min-w-0">
        <div class="lg:col-span-8 min-w-0">
            <x-ui.card title="Final Mile Delivery Handover" icon="check">
                <form method="POST" action="{{ route('operator.epod.store', $booking->id) }}" enctype="multipart/form-data" id="epodForm" class="space-y-5">
                    @csrf

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <x-ui.input
                            name="recipient_name"
                            label="Authorized Recipient Name"
                            :value="old('recipient_name')"
                            placeholder="Full name of receiver"
                            :error="$errors->first('recipient_name')"
                            required
                        />
                        <x-ui.select
                            name="recipient_relation"
                            label="Recipient Relationship"
                            :options="['CONSIGNEE' => 'Receiver / Consignee', 'WAREHOUSE' => 'Warehouse Staff', 'FAMILY' => 'Family / Representative', 'SECURITY' => 'Security Desk']"
                            :selected="old('recipient_relation', 'CONSIGNEE')"
                        />
                        <x-ui.input
                            name="recipient_phone"
                            label="Recipient Contact Phone"
                            :value="old('recipient_phone')"
                            placeholder="+628123456789"
                            :error="$errors->first('recipient_phone')"
                            required
                        />
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
                        <div class="sm:col-span-5">
                            <x-ui.input
                                id="epodLat"
                                type="number"
                                step="0.0000001"
                                name="latitude"
                                label="Delivery Latitude"
                                :value="old('latitude', $epodDefaultLat)"
                                class="font-mono tabular-nums"
                                :error="$errors->first('latitude')"
                                required
                            />
                        </div>
                        <div class="sm:col-span-5">
                            <x-ui.input
                                id="epodLng"
                                type="number"
                                step="0.0000001"
                                name="longitude"
                                label="Delivery Longitude"
                                :value="old('longitude', $epodDefaultLng)"
                                class="font-mono tabular-nums"
                                :error="$errors->first('longitude')"
                                required
                            />
                        </div>
                        <div class="sm:col-span-2">
                            <x-ui.button type="button" id="epodGpsBtn" variant="secondary" size="md" icon="crosshair" class="w-full">
                                GPS
                            </x-ui.button>
                        </div>
                    </div>

                    <x-maps.coordinate-picker
                        :jurisdiction-country="$booking->destinationHub?->country_code ?? $booking->route?->destinationPort?->country_code"
                        id="epodMiniMapPicker"
                        lat-input-id="epodLat"
                        lng-input-id="epodLng"
                        :center-lat="$epodDefaultLat"
                        :center-lng="$epodDefaultLng"
                        :center-zoom="12"
                        height-class="min-h-[240px]"
                        label="Delivery Handover GPS Pin"
                        hint="Drag or click the pin on the map to fine-tune the final-mile handover GPS coordinate."
                    />

                    <div class="space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <label for="signatureCanvas" class="fc-label mb-0">Recipient Electronic Signature</label>
                            <button
                                type="button"
                                onclick="clearSignature()"
                                class="min-h-[44px] inline-flex items-center px-3 rounded-lg border border-crimson-glow/40 bg-crimson-glow/12 text-xs font-semibold text-[#FDA4AF] hover:bg-crimson-glow/20 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-crimson-glow"
                            >
                                Clear Pad
                            </button>
                        </div>
                        <div class="rounded-xl border border-border-strong bg-white overflow-hidden">
                            <canvas
                                id="signatureCanvas"
                                width="600"
                                height="180"
                                class="w-full h-[180px] block cursor-crosshair touch-none"
                                aria-label="Recipient electronic signature pad"
                            ></canvas>
                        </div>
                        <input type="hidden" name="signature_data" id="signatureData">
                        <p class="text-xs text-ink-muted">Sign with finger or stylus on touchscreen devices, or mouse pointer on desktop.</p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-center rounded-xl border border-border-subtle bg-surface-0/60 p-3 text-xs">
                        <div>
                            <label for="epodPhotoInput" class="fc-label mb-1">Optional Handover Photo</label>
                            <input id="epodPhotoInput" type="file" name="photo" accept="image/*" class="fc-input min-h-[44px] text-xs" />
                        </div>
                        <div class="font-mono text-ink-muted">
                            <div>Timestamp: <span class="text-ink-primary">{{ now()->format('d M Y H:i T') }}</span></div>
                            <div>Waybill: <span class="text-cyan-glow">{{ $booking->tracking_number }}</span> ({{ number_format((float) $booking->total_weight_kg, 1) }} kg)</div>
                        </div>
                    </div>

                    <x-ui.button type="submit" variant="emerald" size="lg" icon="check">
                        Confirm Delivery &amp; Release Escrow
                    </x-ui.button>
                </form>
            </x-ui.card>
        </div>

        <div class="lg:col-span-4 min-w-0">
            <x-ui.card title="Compliance Notice" icon="shield">
                <div class="space-y-3 text-xs text-ink-secondary leading-relaxed">
                    <p>Signing and confirming this ePOD executes the final operational milestone:</p>
                    <ul class="space-y-2 list-disc pl-4 text-ink-muted">
                        <li>Booking status transitions to <strong class="text-emerald-glow">DELIVERED</strong>.</li>
                        <li>Admin Escrow Ledger final milestone (30%) is unlocked and released to the operator settlement ledger.</li>
                        <li>Delivery confirmation timestamp and GPS geofence are locked immutably into the audit trail.</li>
                    </ul>
                </div>
            </x-ui.card>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
  (function () {
    function initEpodTerminal() {
      const latInput = document.getElementById('epodLat');
      const lngInput = document.getElementById('epodLng');
      const epodGpsBtn = document.getElementById('epodGpsBtn');

      function applyCoords(pos) {
        if (!latInput || !lngInput) return;
        latInput.value = pos.coords.latitude.toFixed(7);
        lngInput.value = pos.coords.longitude.toFixed(7);
        latInput.dispatchEvent(new Event('change'));
      }

      if (epodGpsBtn && navigator.geolocation) {
        epodGpsBtn.addEventListener('click', function () {
          navigator.geolocation.getCurrentPosition(applyCoords, null, { timeout: 5000 });
        });
      }

      if (navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(applyCoords, null, { timeout: 5000 });
      }

      const canvas = document.getElementById('signatureCanvas');
      const signatureData = document.getElementById('signatureData');
      if (!canvas) return;

      const ctx = canvas.getContext('2d');
      let drawing = false;
      ctx.strokeStyle = '#0F172A';
      ctx.lineWidth = 2.5;
      ctx.lineCap = 'round';

      function getPos(e) {
        const rect = canvas.getBoundingClientRect();
        const touch = e.touches ? e.touches[0] : e;
        return {
          x: (touch.clientX - rect.left) * (canvas.width / rect.width),
          y: (touch.clientY - rect.top) * (canvas.height / rect.height)
        };
      }

      function startDraw(e) {
        drawing = true;
        const pos = getPos(e);
        ctx.beginPath();
        ctx.moveTo(pos.x, pos.y);
        e.preventDefault();
      }

      function draw(e) {
        if (!drawing) return;
        const pos = getPos(e);
        ctx.lineTo(pos.x, pos.y);
        ctx.stroke();
        e.preventDefault();
      }

      function stopDraw() {
        if (!drawing) return;
        drawing = false;
        if (signatureData) signatureData.value = canvas.toDataURL();
      }

      canvas.addEventListener('mousedown', startDraw);
      canvas.addEventListener('mousemove', draw);
      canvas.addEventListener('mouseup', stopDraw);
      canvas.addEventListener('mouseleave', stopDraw);
      canvas.addEventListener('touchstart', startDraw, { passive: false });
      canvas.addEventListener('touchmove', draw, { passive: false });
      canvas.addEventListener('touchend', stopDraw);

      window.clearSignature = function () {
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        if (signatureData) signatureData.value = '';
      };
    }

    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', initEpodTerminal);
    } else {
      initEpodTerminal();
    }
  })();
</script>
@endpush
