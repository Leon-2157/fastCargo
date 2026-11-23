<div class="space-y-4">
    <x-ui.card title="Review Payment" :telemetry-code="null">
        <p class="mb-3 text-sm">Estimated freight charges: <strong class="text-cyan-glow">Rp {{ number_format($grandTotal, 2, ',', '.') }}</strong></p>
        <div class="grid gap-3 sm:grid-cols-2">
            <x-ui.input name="promoCode" wire:model="promoCode" label="Promo code" maxlength="32" :error="$errors->first('promoCode')" />
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" wire:model="applyCreditWallet">
                <span>Apply Credit Wallet Balance<br>Rp {{ number_format((float) auth('customer')->user()?->credit_balance_idr, 2, ',', '.') }} available</span>
            </label>
        </div>
    </x-ui.card>
    <x-customs.landed-cost :estimate="$landedCost" />
    @if ($errors->any() && !$errors->has('promoCode'))
        <x-ui.alert type="error" :dismissible="false">{{ $errors->first() }}</x-ui.alert>
    @endif
    <div class="flex flex-wrap justify-between gap-3">
        <x-ui.button type="button" variant="secondary" wire:click="returnToCustomsReview">Back to customs</x-ui.button>
        <x-ui.button type="button" wire:click="proceedToPayment" wire:loading.attr="disabled" wire:target="proceedToPayment">Confirm booking</x-ui.button>
    </div>
</div>
