<div class="space-y-4 text-center">
  <div class="mx-auto inline-flex h-14 w-14 items-center justify-center rounded-2xl border border-rose-200 bg-rose-50 text-rose-700">
    <x-icon name="alert" :size="26" />
  </div>
  <div>
    <h3 class="font-display text-base font-semibold text-rose-700">{{ __('Invoice Cancelled') }}</h3>
    <p class="mt-1 text-xs text-ink-muted">
      {{ __('Unpaid invoices not settled within 24 hours are automatically cancelled along with their booking.') }}
    </p>
  </div>
  <x-ui.button :href="route('customer.bookings.create')" variant="primary" size="sm" icon="plus" class="w-full">
    {{ __('Create New Booking') }}
  </x-ui.button>
</div>
