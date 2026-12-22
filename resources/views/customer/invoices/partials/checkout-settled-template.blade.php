<template id="qris-settled-template">
  <div class="space-y-4 text-center py-2" role="status">
    <div class="mx-auto inline-flex h-14 w-14 items-center justify-center rounded-2xl border border-emerald-200 bg-emerald-50 text-emerald-700">
      <i class="fas fa-check text-2xl" aria-hidden="true"></i>
    </div>
    <div>
      <h3 class="font-display text-lg font-semibold text-emerald-700">{{ __('PAYMENT SETTLED') }}</h3>
      <p class="mt-1 text-xs text-ink-muted">{{ __('Escrow funded and shipment dispatched to operations.') }}</p>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-2">
      <a data-settled-tracking class="fc-btn fc-btn-primary min-h-[44px] inline-flex items-center justify-center">{{ __('Live Tracking') }} &rarr;</a>
      <a data-settled-pdf class="fc-btn fc-btn-ghost min-h-[44px] inline-flex items-center justify-center">{{ __('Download PDF') }}</a>
    </div>
  </div>
</template>
