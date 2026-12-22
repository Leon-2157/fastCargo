<div class="py-6 text-center space-y-3">
    <span class="inline-flex h-14 w-14 items-center justify-center rounded-2xl border border-crimson-glow/40 bg-crimson-glow/15 text-crimson-glow">
        <x-icon name="alert" :size="28" />
    </span>
    <h4 class="font-display text-lg font-bold text-ink-primary">{{ __('Checkout Closed') }}</h4>
    <p class="text-xs text-ink-secondary">
        {{ __('This invoice has been cancelled, refunded, or expired. Start a new booking to generate a fresh QRIS code.') }}
    </p>
    <div class="pt-2">
        <x-ui.button type="button" wire:click="resetWizardDraft" variant="primary" size="sm">
            {{ __('Start New Booking') }}
        </x-ui.button>
    </div>
</div>
