@php
    $fx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
    $activeCurrency = $fx->activeCurrency();
    $walletIdr = (float) auth('customer')->user()?->credit_balance_idr;
    $formattedTotal = $fx->convertFromIdr((float) $grandTotal, $activeCurrency)['formatted'];
    $formattedWallet = $fx->convertFromIdr($walletIdr, $activeCurrency)['formatted'];
@endphp

<div class="space-y-4">
    <x-ui.card title="Review Payment" padding="p-4">
        <p class="mb-3 text-sm text-ink-secondary">
            Estimated freight charges:
            <strong class="font-mono text-cyan-glow tabular-nums">{{ $formattedTotal }}</strong>
            @if ($activeCurrency !== 'IDR')
                <span class="ml-1 font-mono text-xs text-ink-muted">(IDR {{ number_format((float) $grandTotal, 0, ',', '.') }})</span>
            @endif
        </p>
        <div class="grid gap-3 sm:grid-cols-2">
            <x-ui.input name="promoCode" wire:model="promoCode" label="Promo code" maxlength="32" :error="$errors->first('promoCode')" />
            <label class="fc-surface-elevated flex min-h-[44px] cursor-pointer items-center gap-2.5 px-3 py-2 text-xs text-ink-primary">
                <input type="checkbox" wire:model="applyCreditWallet" class="size-4 accent-cyan-glow">
                <span>
                    <strong class="block">Apply Credit Wallet Balance</strong>
                    <span class="font-mono text-ink-muted tabular-nums">{{ $formattedWallet }} available</span>
                </span>
            </label>
        </div>
    </x-ui.card>

    @if ($errors->any() && !$errors->has('promoCode'))
        <x-ui.alert type="error" :dismissible="false">{{ $errors->first() }}</x-ui.alert>
    @endif

    <div class="flex flex-wrap justify-between gap-3">
        <x-ui.button type="button" variant="secondary" size="sm" wire:click="returnToCustomsReview">Back to customs</x-ui.button>
        <x-ui.button type="button" size="sm" wire:click="proceedToPayment" wire:loading.attr="disabled" wire:target="proceedToPayment">Confirm booking</x-ui.button>
    </div>
</div>
