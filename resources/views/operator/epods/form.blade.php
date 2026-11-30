@extends('layouts.dashboard')

@section('title', __('Electronic Proof of Delivery (ePOD)'))
@section('hide-layout-errors', '1')

@section('content')
@php
    $epodHub = $booking->destinationHub ?? $booking->route?->destinationPort;
    $epodDefaultLat = $booking->destination_lat ?? $epodHub?->latitude ?? 1.2654;
    $epodDefaultLng = $booking->destination_lng ?? $epodHub?->longitude ?? 103.8198;
    $epodBackRoute = route('operator.bookings.show', $booking->id);
@endphp

<div class="w-full min-w-0 space-y-5 pb-24">
    {{-- Compact Obsidian Sub-Header --}}
    <header class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] px-5 py-4 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 min-w-0">
        <div class="space-y-1.5 min-w-0">
            <nav aria-label="{{ __('Breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-xs min-w-0">
                <a
                    href="{{ $epodBackRoute }}"
                    class="inline-flex min-h-[44px] sm:min-h-[36px] items-center gap-1.5 rounded-full bg-[#13161B] border border-white/[0.10] hover:border-[#1A73FF]/60 px-3.5 py-1.5 font-mono font-semibold text-[#F3F4F6] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                >
                    <span aria-hidden="true">&larr;</span>
                    <span class="tabular-nums">{{ $booking->tracking_number }}</span>
                </a>
                <span class="text-[#A1A7B3]" aria-hidden="true">/</span>
                <span class="font-medium text-[#A1A7B3]">{{ __('ePOD Terminal') }}</span>
            </nav>
            <div class="min-w-0">
                <h1 class="font-display text-lg sm:text-xl font-bold tracking-tight text-[#F3F4F6]">
                    {{ __('Electronic Proof of Delivery (ePOD)') }}
                </h1>
                <p class="mt-0.5 text-xs text-[#A1A7B3] break-words">
                    {{ __('Consignment: :tracking • Shipper: :shipper', ['tracking' => $booking->tracking_number, 'shipper' => $booking->shipper?->name ?? __('Shipper')]) }}
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <span class="inline-flex items-center rounded-full bg-[#13161B] border border-white/[0.08] px-3 py-1.5 font-mono text-xs font-semibold tabular-nums text-[#F3F4F6]">
                {{ number_format((float) $booking->total_weight_kg, 1) }} kg
                @if ($epodHub?->id)
                    <span class="ml-1.5 text-[#60A5FA]">{{ $epodHub->id }}</span>
                @endif
            </span>
            <x-ui.badge tone="emerald" size="md" dot>
                {{ __('FINAL MILE HANDOVER') }}
            </x-ui.badge>
        </div>
    </header>

    @if ($errors->any())
        <x-ui.alert type="danger">
            {{ $errors->first() }}
        </x-ui.alert>
    @endif

    <form
        method="POST"
        action="{{ route('operator.epod.store', $booking->id) }}"
        enctype="multipart/form-data"
        id="epodForm"
        class="w-full min-w-0"
    >
        @csrf

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start min-w-0">
            {{-- Left Column (7/12): Recipient Fields, GPS Coordinates, Map Picker & Handover Photo --}}
            <div class="lg:col-span-7 min-w-0">
                <section class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] p-5 sm:p-6 space-y-5 min-w-0">
                    <div class="flex items-center gap-3 border-b border-white/[0.07] pb-4 min-w-0">
                        <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-[#22C55E]/35 bg-[#22C55E]/15 text-[#4ADE80]">
                            <x-icon name="check" :size="18" />
                        </span>
                        <div class="min-w-0">
                            <h2 class="font-display text-base font-semibold text-[#F3F4F6] leading-snug">
                                {{ __('Final Mile Delivery Handover') }}
                            </h2>
                            <p class="mt-0.5 text-xs text-[#A1A7B3]">
                                {{ __('Recipient & Handover Details') }}
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 min-w-0">
                        <x-ui.input
                            name="recipient_name"
                            :label="__('Authorized Recipient Name')"
                            :value="old('recipient_name')"
                            :placeholder="__('Full name of receiver')"
                            :error="$errors->first('recipient_name')"
                            class="bg-[#13161B]"
                            required
                        />
                        <x-ui.select
                            name="recipient_relation"
                            :label="__('Recipient Relationship')"
                            :options="[
                                'CONSIGNEE' => __('Receiver / Consignee'),
                                'WAREHOUSE' => __('Warehouse Staff'),
                                'FAMILY' => __('Family / Representative'),
                                'SECURITY' => __('Security Desk'),
                            ]"
                            :selected="old('recipient_relation', 'CONSIGNEE')"
                            :error="$errors->first('recipient_relation')"
                            class="bg-[#13161B]"
                        />
                        <x-ui.input
                            name="recipient_phone"
                            :label="__('Recipient Contact Phone')"
                            :value="old('recipient_phone')"
                            placeholder="+628123456789"
                            :error="$errors->first('recipient_phone')"
                            class="bg-[#13161B]"
                            required
                        />
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end min-w-0">
                        <div class="sm:col-span-5 min-w-0">
                            <x-ui.input
                                id="epodLat"
                                type="number"
                                step="0.0000001"
                                name="latitude"
                                :label="__('Delivery Latitude')"
                                :value="old('latitude', $epodDefaultLat)"
                                class="font-mono tabular-nums bg-[#13161B]"
                                :error="$errors->first('latitude')"
                                required
                            />
                        </div>
                        <div class="sm:col-span-5 min-w-0">
                            <x-ui.input
                                id="epodLng"
                                type="number"
                                step="0.0000001"
                                name="longitude"
                                :label="__('Delivery Longitude')"
                                :value="old('longitude', $epodDefaultLng)"
                                class="font-mono tabular-nums bg-[#13161B]"
                                :error="$errors->first('longitude')"
                                required
                            />
                        </div>
                        <div class="sm:col-span-2 min-w-0">
                            <button
                                type="button"
                                id="epodGpsBtn"
                                title="{{ __('Use current GPS') }}"
                                aria-label="{{ __('Use current GPS') }}"
                                data-label-default="{{ __('GPS') }}"
                                data-label-loading="{{ __('Locating...') }}"
                                data-err-unsupported="{{ __('Browser geolocation is unavailable on this device. Enter coordinates manually or click the map.') }}"
                                data-err-denied="{{ __('Location access was denied. Enable browser location permission or pick coordinates on the map.') }}"
                                data-err-unavailable="{{ __('Current GPS position is unavailable. Please retry or click the map.') }}"
                                data-err-timeout="{{ __('GPS lookup timed out. Please retry or click the map.') }}"
                                data-ok-updated="{{ __('Device GPS coordinates applied.') }}"
                                class="w-full min-h-[44px] inline-flex items-center justify-center gap-1.5 rounded-full bg-[#13161B] border border-white/[0.14] hover:border-[#1A73FF] hover:bg-[#1A1E26] px-4 py-2 text-xs font-semibold text-[#F3F4F6] transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF] disabled:opacity-60 disabled:cursor-wait"
                            >
                                <x-icon name="crosshair" :size="15" class="text-[#3B82F6] shrink-0" />
                                <span data-gps-label>{{ __('GPS') }}</span>
                            </button>
                        </div>
                    </div>

                    <p id="epodGpsFeedback" role="status" aria-live="polite" class="hidden text-xs font-medium rounded-xl px-3 py-2 border"></p>

                    <x-maps.coordinate-picker
                        :jurisdiction-country="$booking->destinationHub?->country_code ?? $booking->route?->destinationPort?->country_code"
                        id="epodMiniMapPicker"
                        lat-input-id="epodLat"
                        lng-input-id="epodLng"
                        :center-lat="(float) old('latitude', $epodDefaultLat)"
                        :center-lng="(float) old('longitude', $epodDefaultLng)"
                        :center-zoom="12"
                        height-class="min-h-[260px]"
                        :label="__('Delivery Handover GPS Pin')"
                        :hint="__('Drag or click the pin on the map to fine-tune the final-mile handover GPS coordinate.')"
                    />

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-center rounded-xl border border-white/[0.08] bg-[#13161B] p-4 text-xs min-w-0">
                        <div class="min-w-0">
                            <label for="epodPhotoInput" class="fc-label mb-1.5">{{ __('Optional Handover Photo') }}</label>
                            <input
                                id="epodPhotoInput"
                                type="file"
                                name="photo"
                                accept=".jpg,.jpeg,.png,.webp"
                                class="fc-input min-h-[44px] w-full text-xs file:mr-3 file:rounded-full file:border-0 file:bg-[#1A73FF]/20 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-[#93C5FD] hover:file:bg-[#1A73FF]/30 cursor-pointer"
                            />
                            @error('photo')
                                <p role="alert" class="mt-1.5 text-xs font-medium text-[#FCA5A5]">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="font-mono tabular-nums text-[#A1A7B3] space-y-1.5 min-w-0">
                            <div class="break-words">{{ __('Timestamp:') }} <span class="font-semibold text-[#F3F4F6]">{{ now()->format('d M Y H:i T') }}</span></div>
                            <div class="break-words">{{ __('Waybill:') }} <span class="font-semibold text-[#60A5FA]">{{ $booking->tracking_number }}</span> ({{ number_format((float) $booking->total_weight_kg, 1) }} kg)</div>
                        </div>
                    </div>
                </section>
            </div>

            {{-- Right Column (5/12): Crisp White Signature Pad, Submit CTA, Compliance Notice & Delivery Preference --}}
            <div class="lg:col-span-5 space-y-4 min-w-0">
                <section class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] p-5 space-y-4 min-w-0">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-white/[0.07] pb-3.5 min-w-0">
                        <div class="min-w-0">
                            <label for="signatureCanvas" class="font-display text-base font-semibold text-[#F3F4F6] block">
                                {{ __('Recipient Electronic Signature') }}
                            </label>
                            <p class="mt-0.5 text-xs text-[#A1A7B3]">
                                {{ __('Sign cleanly inside the white pad below') }}
                            </p>
                        </div>
                        <span
                            id="epodSignatureState"
                            data-signed-label="{{ __('Signed') }}"
                            data-unsigned-label="{{ __('Unsigned') }}"
                            class="inline-flex items-center gap-1.5 rounded-full border border-white/[0.12] bg-[#13161B] px-2.5 py-1 font-mono text-[11px] font-semibold text-[#A1A7B3] shrink-0"
                        >
                            <span id="epodSignatureDot" class="h-1.5 w-1.5 rounded-full bg-[#7C8494]" aria-hidden="true"></span>
                            <span id="epodSignatureLabel">{{ __('Unsigned') }}</span>
                        </span>
                    </div>

                    <div class="space-y-2 min-w-0">
                        <div class="rounded-xl bg-[#F8FAFC] border border-white/15 p-1 overflow-hidden">
                            <canvas
                                id="signatureCanvas"
                                width="600"
                                height="200"
                                tabindex="-1"
                                class="w-full h-[200px] block cursor-crosshair touch-none rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                                aria-label="{{ __('Recipient electronic signature pad') }}"
                            ></canvas>
                        </div>
                        <input type="hidden" name="signature_data" id="signatureData">
                        @error('signature_data')
                            <p role="alert" class="text-xs font-medium text-[#FCA5A5]">{{ $message }}</p>
                        @enderror
                        <p id="epodSignatureError" role="alert" class="hidden text-xs font-medium text-[#FCA5A5]">
                            {{ __('Please draw the recipient signature inside the pad before submitting.') }}
                        </p>
                        <p class="text-xs text-[#A1A7B3]">
                            {{ __('Sign with finger or stylus on touchscreen devices, or mouse pointer on desktop.') }}
                        </p>
                    </div>

                    <div class="space-y-2.5 pt-1">
                        <button
                            type="button"
                            onclick="clearSignature()"
                            class="w-full min-h-[48px] inline-flex items-center justify-center gap-2 rounded-full border border-[#EF4444]/40 bg-[#EF4444]/14 hover:bg-[#EF4444]/24 px-5 text-xs font-semibold text-[#FCA5A5] transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#EF4444]"
                        >
                            <x-icon name="close" :size="15" class="shrink-0" />
                            <span>{{ __('Clear Pad') }}</span>
                        </button>

                        <button
                            type="submit"
                            id="epodSubmitBtn"
                            disabled
                            aria-disabled="true"
                            data-submitting-label="{{ __('Submitting ePOD...') }}"
                            class="w-full min-h-[48px] inline-flex items-center justify-center gap-2 rounded-full bg-[#22C55E] hover:bg-[#34D399] px-6 py-3 text-sm font-bold text-[#041E0F] shadow-[0_6px_20px_-6px_rgba(34,197,94,0.55)] transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#22C55E] focus-visible:ring-offset-2 focus-visible:ring-offset-[#0B0D10] disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:bg-[#22C55E]"
                        >
                            <x-icon name="check" :size="18" class="shrink-0" />
                            <span data-submit-label>{{ __('Confirm Delivery & Release Escrow') }}</span>
                        </button>
                    </div>
                </section>

                <section class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] p-5 space-y-3 min-w-0">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-[#1A73FF]/35 bg-[#1A73FF]/15 text-[#60A5FA]">
                            <x-icon name="shield" :size="16" />
                        </span>
                        <h2 class="font-display text-sm sm:text-base font-semibold text-[#F3F4F6]">
                            {{ __('Compliance Notice') }}
                        </h2>
                    </div>

                    <div class="space-y-2.5 text-xs text-[#A1A7B3] leading-relaxed">
                        <p>{{ __('Signing and confirming this ePOD executes the final operational milestone:') }}</p>
                        <ul class="space-y-2 list-disc pl-4 text-[#A1A7B3]">
                            <li>{!! __('Booking status transitions to :status.', ['status' => '<strong class="text-[#4ADE80] font-semibold">DELIVERED</strong>']) !!}</li>
                            <li>{{ __('Admin Escrow Ledger final milestone (30%) is unlocked and released to the operator settlement ledger.') }}</li>
                            <li>{{ __('Delivery confirmation timestamp and GPS geofence are locked immutably into the audit trail.') }}</li>
                        </ul>
                    </div>
                </section>

                <x-shipment.delivery-preference :booking="$booking" />
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
  (function () {
    function initEpodTerminal() {
      const form = document.getElementById('epodForm');
      const latInput = document.getElementById('epodLat');
      const lngInput = document.getElementById('epodLng');
      const epodGpsBtn = document.getElementById('epodGpsBtn');
      const epodGpsFeedback = document.getElementById('epodGpsFeedback');
      const submitBtn = document.getElementById('epodSubmitBtn');
      const sigError = document.getElementById('epodSignatureError');

      function showGpsFeedback(message, isError) {
        if (!epodGpsFeedback) return;
        epodGpsFeedback.textContent = message;
        epodGpsFeedback.setAttribute('role', isError ? 'alert' : 'status');
        epodGpsFeedback.className = isError
          ? 'text-xs font-medium rounded-xl px-3 py-2 border border-[#EF4444]/35 bg-[#EF4444]/12 text-[#FCA5A5]'
          : 'text-xs font-medium rounded-xl px-3 py-2 border border-[#22C55E]/35 bg-[#22C55E]/12 text-[#86EFAC]';
      }

      function applyCoords(pos) {
        if (!latInput || !lngInput) return;
        latInput.value = pos.coords.latitude.toFixed(7);
        lngInput.value = pos.coords.longitude.toFixed(7);
        latInput.dispatchEvent(new Event('change'));
        if (epodGpsBtn) {
          showGpsFeedback(epodGpsBtn.getAttribute('data-ok-updated') || 'Device GPS coordinates applied.', false);
        }
      }

      function setGpsLoading(loading) {
        if (!epodGpsBtn) return;
        const label = epodGpsBtn.querySelector('[data-gps-label]');
        epodGpsBtn.disabled = loading;
        if (label) {
          label.textContent = loading
            ? (epodGpsBtn.getAttribute('data-label-loading') || 'Locating...')
            : (epodGpsBtn.getAttribute('data-label-default') || 'GPS');
        }
      }

      if (epodGpsBtn) {
        epodGpsBtn.addEventListener('click', function () {
          if (!navigator.geolocation) {
            showGpsFeedback(epodGpsBtn.getAttribute('data-err-unsupported') || 'Geolocation unavailable.', true);
            return;
          }

          setGpsLoading(true);
          navigator.geolocation.getCurrentPosition(
            function (pos) {
              setGpsLoading(false);
              applyCoords(pos);
            },
            function (err) {
              setGpsLoading(false);
              let key = 'data-err-unavailable';
              if (err && err.code === 1) key = 'data-err-denied';
              else if (err && err.code === 3) key = 'data-err-timeout';
              showGpsFeedback(epodGpsBtn.getAttribute(key) || 'Unable to acquire GPS coordinates.', true);
            },
            { enableHighAccuracy: true, timeout: 8000 }
          );
        });
      }

      const canvas = document.getElementById('signatureCanvas');
      const signatureData = document.getElementById('signatureData');
      const sigState = document.getElementById('epodSignatureState');
      const sigDot = document.getElementById('epodSignatureDot');
      const sigLabel = document.getElementById('epodSignatureLabel');
      if (!canvas) return;

      const ctx = canvas.getContext('2d');
      let drawing = false;
      let hasDrawnStroke = false;
      let strokeDistance = 0;
      let lastPos = null;
      ctx.strokeStyle = '#0F172A';
      ctx.lineWidth = 2.5;
      ctx.lineCap = 'round';
      ctx.lineJoin = 'round';

      function setSignedState(isSigned) {
        if (submitBtn) {
          submitBtn.disabled = !isSigned;
          submitBtn.setAttribute('aria-disabled', isSigned ? 'false' : 'true');
        }
        if (isSigned && sigError) {
          sigError.classList.add('hidden');
        }
        if (!sigState || !sigDot || !sigLabel) return;
        const signedText = sigState.getAttribute('data-signed-label') || 'Signed';
        const unsignedText = sigState.getAttribute('data-unsigned-label') || 'Unsigned';
        if (isSigned) {
          sigState.className = 'inline-flex items-center gap-1.5 rounded-full border border-[#22C55E]/35 bg-[#22C55E]/14 px-2.5 py-1 font-mono text-[11px] font-semibold text-[#4ADE80] shrink-0';
          sigDot.className = 'h-1.5 w-1.5 rounded-full bg-[#22C55E]';
          sigLabel.textContent = signedText;
        } else {
          sigState.className = 'inline-flex items-center gap-1.5 rounded-full border border-white/[0.12] bg-[#13161B] px-2.5 py-1 font-mono text-[11px] font-semibold text-[#A1A7B3] shrink-0';
          sigDot.className = 'h-1.5 w-1.5 rounded-full bg-[#7C8494]';
          sigLabel.textContent = unsignedText;
        }
      }

      setSignedState(false);

      function getPos(e) {
        const rect = canvas.getBoundingClientRect();
        const touch = e.touches && e.touches.length ? e.touches[0] : e;
        return {
          x: (touch.clientX - rect.left) * (canvas.width / rect.width),
          y: (touch.clientY - rect.top) * (canvas.height / rect.height)
        };
      }

      function startDraw(e) {
        drawing = true;
        lastPos = getPos(e);
        ctx.beginPath();
        ctx.moveTo(lastPos.x, lastPos.y);
        e.preventDefault();
      }

      function draw(e) {
        if (!drawing) return;
        const pos = getPos(e);
        if (lastPos) {
          strokeDistance += Math.hypot(pos.x - lastPos.x, pos.y - lastPos.y);
          if (strokeDistance > 4) {
            hasDrawnStroke = true;
          }
        }
        ctx.lineTo(pos.x, pos.y);
        ctx.stroke();
        lastPos = pos;
        e.preventDefault();
      }

      function stopDraw() {
        if (!drawing) return;
        drawing = false;
        lastPos = null;
        if (hasDrawnStroke) {
          if (signatureData) signatureData.value = canvas.toDataURL('image/png');
          setSignedState(true);
        } else {
          if (signatureData) signatureData.value = '';
          setSignedState(false);
        }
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
        hasDrawnStroke = false;
        strokeDistance = 0;
        if (signatureData) signatureData.value = '';
        setSignedState(false);
      };

      if (form) {
        form.addEventListener('submit', function (e) {
          if (!hasDrawnStroke || !signatureData || !signatureData.value) {
            e.preventDefault();
            if (sigError) sigError.classList.remove('hidden');
            canvas.focus();
            return;
          }
          if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.setAttribute('aria-disabled', 'true');
            const labelEl = submitBtn.querySelector('[data-submit-label]');
            const busyText = submitBtn.getAttribute('data-submitting-label');
            if (labelEl && busyText) {
              labelEl.textContent = busyText;
            }
          }
        });
      }
    }

    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', initEpodTerminal);
    } else {
      initEpodTerminal();
    }
  })();
</script>
@endpush
