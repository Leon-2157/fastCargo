<x-ui.modal id="operatorQrScannerModal" title="Live Camera QR Waybill Scanner" subtitle="Scan cargo A6 QR label or enter tracking code manually" size="lg">
  <div id="qrScannerRoot"
    data-lookup-url="{{ route('operator.scanner.lookup', [], false) }}"
    class="space-y-4">
    <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-start">
      <div class="md:col-span-6 space-y-2.5">
        <div class="relative overflow-hidden rounded-xl border border-cyan-glow/35 bg-canvas aspect-video flex items-center justify-center">
          <video id="qrScannerVideo" class="h-full w-full object-cover hidden" playsinline muted></video>
          <canvas id="qrScannerCanvas" class="hidden"></canvas>
          <div id="qrScannerCameraPlaceholder" class="p-4 text-center space-y-2 text-xs text-ink-muted">
            <x-icon name="radar" :size="28" class="mx-auto text-cyan-glow" />
            <p>Camera preview initializes when scanner starts, or use manual waybill lookup.</p>
          </div>
          <div class="pointer-events-none absolute inset-4 border border-cyan-glow/40 rounded-lg" aria-hidden="true"></div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <x-ui.button type="button" id="qrStartCameraBtn" variant="primary" size="sm" icon="radar">
            Start Camera
          </x-ui.button>
          <x-ui.button type="button" id="qrStopCameraBtn" variant="secondary" size="sm">
            Stop Camera
          </x-ui.button>
          <span id="qrScannerStatusText" class="text-[11px] font-mono text-ink-muted">Ready</span>
        </div>
      </div>

      <div class="md:col-span-6 space-y-3">
        <form id="qrManualLookupForm" class="space-y-2">
          <label for="qrManualCodeInput" class="fc-label text-xs">Manual Waybill / QR Code</label>
          <div class="flex gap-2">
            <input id="qrManualCodeInput" type="text" class="fc-input min-h-[44px] flex-1 font-mono text-xs uppercase" placeholder="RPN-..." autocomplete="off" required>
            <x-ui.button type="submit" variant="secondary" size="sm" icon="search">Lookup</x-ui.button>
          </div>
        </form>

        <div id="qrLookupError" role="alert" class="hidden rounded-xl border border-crimson-glow/40 bg-crimson-glow/12 px-3 py-2 text-xs text-[#FDA4AF]"></div>

        <div id="qrLookupResult" class="hidden rounded-xl border border-cyan-glow/35 bg-surface-0/85 p-3.5 space-y-3 text-xs">
          <div class="flex items-start justify-between gap-2">
            <div>
              <div id="qrResTracking" class="font-mono text-sm font-bold text-cyan-glow">—</div>
              <div id="qrResCorridor" class="font-mono text-[11px] text-ink-secondary">—</div>
            </div>
            <span id="qrResStatus" class="fc-badge fc-badge-cyan">—</span>
          </div>
          <div id="qrResLegInfo" class="text-[11px] text-ink-muted">—</div>
          <div id="qrResActions" class="flex flex-wrap gap-2 pt-1 border-t border-border-subtle"></div>
        </div>
      </div>
    </div>
  </div>
</x-ui.modal>

