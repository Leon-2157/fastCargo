<div
  id="operatorQrScannerModal"
  class="modal fixed inset-0 z-[1055] overflow-y-auto p-4 sm:p-6"
  tabindex="-1"
  role="dialog"
  aria-modal="true"
  aria-labelledby="operatorQrScannerModal-title"
  aria-hidden="true"
>
  <div class="fc-modal-panel mx-auto my-4 sm:my-8 w-full max-w-3xl rounded-2xl bg-[#0B0D10] border border-white/[0.08] shadow-2xl overflow-hidden text-[#F3F4F6]">
    <header class="flex items-start justify-between gap-4 border-b border-white/[0.08] p-4 sm:p-6 min-w-0">
      <div class="flex items-start gap-3 min-w-0">
        <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#1A73FF]/15 border border-[#1A73FF]/35 text-[#60A5FA]" aria-hidden="true">
          <x-icon name="radar" :size="20" />
        </span>
        <div class="min-w-0">
          <h2 id="operatorQrScannerModal-title" class="font-display text-base sm:text-lg font-bold tracking-tight text-[#F3F4F6] leading-snug">
            {{ __('Live Camera QR Waybill Scanner') }}
          </h2>
          <p class="mt-0.5 text-xs text-[#A1A7B3] leading-relaxed">
            {{ __('Scan cargo A6 QR label or enter tracking code manually') }}
          </p>
        </div>
      </div>

      <button
        type="button"
        data-bs-dismiss="modal"
        data-fc-dismiss="modal"
        aria-label="{{ __('Close modal') }}"
        class="inline-flex min-h-[44px] min-w-[44px] shrink-0 items-center justify-center rounded-full border border-white/[0.10] bg-[#13161B] text-[#A1A7B3] transition hover:border-white/[0.20] hover:bg-[#1A1E26] hover:text-[#F3F4F6] cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
      >
        <x-icon name="close" :size="18" />
      </button>
    </header>

    <div class="p-4 sm:p-6 text-sm text-[#A1A7B3] min-w-0">
      <div
        id="qrScannerRoot"
        data-lookup-url="{{ route('operator.scanner.lookup', [], false) }}"
        class="space-y-4 min-w-0"
      >
        <div class="grid grid-cols-1 md:grid-cols-12 gap-4 sm:gap-5 items-start min-w-0">
          <div class="md:col-span-6 rounded-xl border border-white/[0.08] bg-[#13161B] p-3.5 sm:p-4 space-y-3.5 min-w-0">
            <div class="relative overflow-hidden rounded-xl border border-white/[0.08] bg-[#06070A] aspect-video flex items-center justify-center">
              <video id="qrScannerVideo" class="h-full w-full object-cover hidden" playsinline muted></video>
              <canvas id="qrScannerCanvas" class="hidden"></canvas>
              <div id="qrScannerCameraPlaceholder" class="p-4 text-center space-y-2.5 text-xs text-[#A1A7B3]">
                <span class="mx-auto inline-flex h-11 w-11 items-center justify-center rounded-full bg-[#1A73FF]/15 border border-[#1A73FF]/30 text-[#60A5FA]" aria-hidden="true">
                  <x-icon name="radar" :size="22" />
                </span>
                <p class="max-w-[28ch] mx-auto leading-relaxed">
                  {{ __('Camera preview initializes when scanner starts, or use manual waybill lookup.') }}
                </p>
              </div>
              <div class="pointer-events-none absolute inset-4 rounded-xl border border-[#1A73FF]/25" aria-hidden="true"></div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
              <x-ui.button
                type="button"
                id="qrStartCameraBtn"
                variant="primary"
                size="sm"
                icon="radar"
                class="rounded-full min-h-[44px] px-4 bg-[#1A73FF] hover:bg-[#1461DB] border-[#1A73FF] text-white font-semibold"
              >
                {{ __('Start Camera') }}
              </x-ui.button>
              <button
                type="button"
                id="qrStopCameraBtn"
                class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-full border border-white/[0.14] bg-[#0B0D10] px-4 py-2 text-xs font-semibold text-[#F3F4F6] transition hover:border-[#1A73FF]/55 hover:bg-[#1A1E26] cursor-pointer select-none whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
              >
                {{ __('Stop Camera') }}
              </button>
            </div>

            <div class="flex items-center gap-2 rounded-lg border border-white/[0.07] bg-[#0B0D10] px-3 py-2 min-w-0">
              <span class="h-2 w-2 shrink-0 rounded-full bg-[#1A73FF]" aria-hidden="true"></span>
              <span id="qrScannerStatusText" class="text-[11px] font-mono tabular-nums text-[#A1A7B3] truncate">
                {{ __('Ready') }}
              </span>
            </div>
          </div>

          <div class="md:col-span-6 space-y-3.5 min-w-0">
            <div class="rounded-xl border border-white/[0.08] bg-[#13161B] p-3.5 sm:p-4 space-y-3 min-w-0">
              <form id="qrManualLookupForm" class="space-y-2.5">
                <label for="qrManualCodeInput" class="block text-xs font-semibold text-[#F3F4F6]">
                  {{ __('Manual Waybill / QR Code') }}
                </label>
                <div class="flex flex-col sm:flex-row gap-2 min-w-0">
                  <input
                    id="qrManualCodeInput"
                    type="text"
                    class="fc-input min-h-[44px] min-w-0 flex-1 rounded-xl border border-white/[0.10] bg-[#0B0D10] px-3.5 text-xs font-mono uppercase text-[#F3F4F6] placeholder-[#7C8494] focus:border-[#1A73FF] focus:outline-none"
                    placeholder="RPN-..."
                    autocomplete="off"
                    required
                  >
                  <x-ui.button
                    type="submit"
                    variant="primary"
                    size="sm"
                    icon="search"
                    class="rounded-full min-h-[44px] shrink-0 px-4 bg-[#1A73FF] hover:bg-[#1461DB] border-[#1A73FF] text-white font-semibold"
                  >
                    {{ __('Lookup') }}
                  </x-ui.button>
                </div>
              </form>
              <p class="text-[11px] text-[#A1A7B3] leading-relaxed">
                {{ __('Enter a tracking code to inspect shipment status, active leg, and quick actions.') }}
              </p>
            </div>

            <div
              id="qrLookupError"
              role="alert"
              class="hidden rounded-xl border border-[#EF4444]/40 bg-[#EF4444]/12 px-3.5 py-2.5 text-xs text-[#FCA5A5] break-words"
            ></div>

            <div
              id="qrLookupResult"
              class="hidden rounded-xl border border-[#1A73FF]/35 bg-[#13161B] p-4 space-y-3 text-xs min-w-0"
            >
              <div class="flex items-start justify-between gap-2.5 min-w-0">
                <div class="min-w-0">
                  <div id="qrResTracking" class="font-mono text-sm font-bold text-[#60A5FA] tabular-nums truncate">-</div>
                  <div id="qrResCorridor" class="mt-0.5 font-mono text-[11px] text-[#A1A7B3] break-words">-</div>
                </div>
                <span id="qrResStatus" class="fc-badge fc-badge-cyan shrink-0">-</span>
              </div>
              <div id="qrResLegInfo" class="rounded-lg border border-white/[0.07] bg-[#0B0D10] px-3 py-2 text-[11px] text-[#A1A7B3] break-words">-</div>
              <div id="qrResActions" class="flex flex-wrap gap-2 pt-2 border-t border-white/[0.08] [&>.fc-btn]:min-h-[44px] sm:[&>.fc-btn]:min-h-[38px]"></div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

