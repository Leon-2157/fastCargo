@extends('layouts.landing')

@section('title', 'Shipment Not Found — FastCargo')
@section('body-class', 'page-dark')
@section('header-class', 'site-header--solid')

@section('content')
<div class="fc-orbital-grid min-h-[75vh] flex items-center justify-center px-4 py-12 sm:px-6 lg:px-8">
  <div class="w-full max-w-xl">
    <x-ui.card padding="p-6 sm:p-8" class="border-amber-glow/35">
      <div class="text-center space-y-5">
        <div class="mx-auto inline-flex h-14 w-14 items-center justify-center rounded-2xl border border-amber-glow/35 bg-amber-glow/10 text-amber-glow">
          <x-icon name="alert" :size="28" />
        </div>

        <div class="space-y-2">
          <x-ui.badge tone="amber" size="xs" dot>Waybill Lookup</x-ui.badge>
          <h1 class="font-display text-2xl sm:text-3xl font-bold text-ink-primary">
            Tracking Number Not Found
          </h1>
          <p class="text-sm leading-relaxed text-ink-secondary">
            No shipment was located under tracking identifier
            <code class="font-mono text-xs text-amber-glow bg-canvas/80 border border-amber-glow/30 px-2 py-0.5 rounded">{{ $trackingNumber }}</code>.
            Verify the waybill code and search again.
          </p>
        </div>

        <div class="fc-surface-elevated p-4 text-left space-y-3">
          <form id="notFoundTrackForm" action="" method="GET" class="space-y-2.5">
            <label for="notFoundInput" class="fc-label">Re-enter Waybill Number</label>
            <div class="flex flex-col gap-2.5 sm:flex-row">
              <input
                type="text"
                id="notFoundInput"
                class="fc-input min-h-[44px] flex-1 font-mono text-sm"
                placeholder="Enter waybill number (e.g. RPN-...)"
                autocomplete="off"
                required
              >
              <x-ui.button type="submit" variant="primary" size="md" icon="search" class="w-full sm:w-auto shrink-0">
                Search Again
              </x-ui.button>
            </div>
          </form>

          @if(!empty($demoTrackingNumber))
            <div class="pt-1 text-center">
              <a
                href="{{ route('tracking.public', $demoTrackingNumber, false) }}"
                class="inline-flex min-h-[44px] items-center gap-1.5 rounded-lg px-2 text-xs font-mono text-cyan-glow hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
              >
                <span>&rarr; View Live Demo Shipment ({{ $demoTrackingNumber }})</span>
              </a>
            </div>
          @endif
        </div>

        <div class="flex flex-col gap-2.5 sm:flex-row sm:justify-center">
          <x-ui.button variant="secondary" href="/" class="w-full sm:w-auto">
            Back to Home
          </x-ui.button>
          @if(!empty($waSupportPhone))
            <x-ui.button
              variant="emerald"
              href="https://wa.me/{{ $waSupportPhone }}?text={{ urlencode('Hello FastCargo, I need assistance tracking waybill ' . $trackingNumber) }}"
              target="_blank"
              rel="noopener noreferrer"
              class="w-full sm:w-auto"
            >
              Contact WhatsApp Support
            </x-ui.button>
          @endif
        </div>
      </div>
    </x-ui.card>
  </div>
</div>
@endsection

@push('scripts')
<script>
  (function () {
    const bindNotFoundSearch = () => {
      const form = document.getElementById('notFoundTrackForm');
      const input = document.getElementById('notFoundInput');
      if (!form || !input) return;
      form.addEventListener('submit', (ev) => {
        ev.preventDefault();
        const code = input.value.trim();
        if (code) {
          window.location.href = '/track/' + encodeURIComponent(code);
        }
      });
    };
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', bindNotFoundSearch, { once: true });
    } else {
      bindNotFoundSearch();
    }
  })();
</script>
@endpush
