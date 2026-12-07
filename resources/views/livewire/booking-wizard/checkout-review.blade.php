@php
    $fx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
    $activeCurrency = $fx->activeCurrency();
    $preview = $checkoutPreview ?? [
        'gross_idr' => (float) $grandTotal,
        'promo_code' => null,
        'promo_discount_idr' => 0.0,
        'promo_valid' => false,
        'wallet_balance_idr' => (float) (auth('customer')->user()?->credit_balance_idr ?? 0),
        'wallet_applied_idr' => 0.0,
        'net_payable_idr' => (float) $grandTotal,
    ];
    $walletIdr = (float) $preview['wallet_balance_idr'];
    $grossIdr = (float) $preview['gross_idr'];
    $promoDiscountIdr = (float) $preview['promo_discount_idr'];
    $walletAppliedIdr = (float) $preview['wallet_applied_idr'];
    $netPayableIdr = (float) $preview['net_payable_idr'];
    $formattedGross = $fx->convertFromIdr($grossIdr, $activeCurrency)['formatted'];
    $formattedWallet = $fx->convertFromIdr($walletIdr, $activeCurrency)['formatted'];
    $formattedNet = $fx->convertFromIdr($netPayableIdr, $activeCurrency)['formatted'];
@endphp

<div class="space-y-4">
    @if ($isDomesticRoute)
        <x-ui.card :title="__('Recipient contact')" :telemetry-code="null" padding="p-4">
            <p class="mb-3 text-sm text-slate-600">{{ __('We use your account contact for any field you leave blank.') }}</p>
            <div class="grid gap-3 sm:grid-cols-2">
                <x-ui.input type="email" wire:model="recipientEmail" name="recipientEmail" autocomplete="section-recipient shipping email" :label="__('Recipient email')" :error="$errors->first('recipientEmail')" />
                <x-ui.input type="tel" wire:model="recipientPhone" name="recipientPhone" autocomplete="section-recipient shipping tel" :label="__('Recipient WhatsApp number')" :error="$errors->first('recipientPhone')" />
            </div>
        </x-ui.card>
    @endif

    <x-ui.card :title="__('Review Payment')" padding="p-4">
        <div class="space-y-4">
            <div class="grid gap-3 sm:grid-cols-2 items-start">
                <div class="space-y-2">
                    <div class="flex items-end gap-2">
                        <div class="flex-1 min-w-0">
                            <x-ui.input
                                name="promoCode"
                                wire:model.live.debounce.400ms="promoCode"
                                wire:keydown.enter.prevent="applyPromoCode"
                                :label="__('Promo code')"
                                maxlength="32"
                                :error="$errors->first('promoCode')"
                            />
                        </div>
                        <x-ui.button type="button" variant="secondary" size="sm"
                            wire:click="applyPromoCode"
                            wire:loading.attr="disabled"
                            wire:target="applyPromoCode"
                            class="shrink-0">
                            {{ __('Apply Promo') }}
                        </x-ui.button>
                        @if (!empty($promoCode))
                            <button type="button"
                                wire:click="clearPromoCode"
                                aria-label="{{ __('Clear promo code') }}"
                                class="inline-flex min-h-[44px] min-w-[44px] shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-500 transition hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1D4ED8]">
                                <x-icon name="close" :size="15" />
                            </button>
                        @endif
                    </div>

                    @if ($preview['promo_valid'] && $promoDiscountIdr > 0)
                        <p class="flex items-center gap-1.5 text-xs font-semibold text-[#047857]">
                            <x-icon name="check" :size="14" />
                            <span>{{ __('Promo :code applied (-:amount)', ['code' => $preview['promo_code'], 'amount' => $fx->convertFromIdr($promoDiscountIdr, $activeCurrency)['formatted']]) }}</span>
                        </p>
                    @endif
                </div>

                <label class="fc-surface-elevated rounded-xl border border-slate-200 bg-slate-50 flex min-h-[44px] items-center gap-2.5 px-3 py-2 text-xs transition {{ $walletIdr <= 0 ? 'opacity-60 cursor-not-allowed text-slate-500' : 'cursor-pointer text-slate-900 hover:bg-blue-50/50' }}">
                    <input type="checkbox"
                        wire:model.live="applyCreditWallet"
                        @disabled($walletIdr <= 0)
                        class="size-4 accent-[#1D4ED8] disabled:cursor-not-allowed">
                    <span>
                        <strong class="block">{{ __('Apply Credit Wallet Balance') }}</strong>
                        <span class="font-mono text-slate-600 tabular-nums">
                            {{ $formattedWallet }} {{ __('available') }}
                            @if ($walletIdr <= 0)
                                ({{ __('No credit balance') }})
                            @endif
                        </span>
                    </span>
                </label>
            </div>

            <div class="rounded-xl border border-slate-200 bg-slate-50/90 p-3.5 space-y-2 text-xs sm:text-sm">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-slate-600">{{ __('Estimated freight charges:') }}</span>
                    <span class="font-mono tabular-nums font-medium text-slate-900">{{ $formattedGross }}</span>
                </div>
                @if ($promoDiscountIdr > 0)
                    <div class="flex items-center justify-between gap-2 text-[#047857]">
                        <span class="font-medium">{{ __('Promo discount') }} ({{ $preview['promo_code'] }})</span>
                        <span class="font-mono tabular-nums font-semibold">- {{ $fx->convertFromIdr($promoDiscountIdr, $activeCurrency)['formatted'] }}</span>
                    </div>
                @endif
                @if ($walletAppliedIdr > 0)
                    <div class="flex items-center justify-between gap-2 text-[#047857]">
                        <span class="font-medium">{{ __('Credit Wallet') }}</span>
                        <span class="font-mono tabular-nums font-semibold">- {{ $fx->convertFromIdr($walletAppliedIdr, $activeCurrency)['formatted'] }}</span>
                    </div>
                @endif
                <div class="flex items-center justify-between gap-2 border-t border-slate-200 pt-2">
                    <span class="font-semibold text-slate-900">{{ __('Net Payable') }}</span>
                    <span class="text-right">
                        <strong class="font-mono text-base font-bold text-[#1D4ED8] tabular-nums">{{ $formattedNet }}</strong>
                        @if ($activeCurrency !== 'IDR')
                            <span class="block font-mono text-xs text-slate-500">(IDR {{ number_format($netPayableIdr, 0, ',', '.') }})</span>
                        @endif
                    </span>
                </div>
                @if ($netPayableIdr <= 0 && ($promoDiscountIdr > 0 || $walletAppliedIdr > 0))
                    <p class="text-xs font-medium text-[#047857]">
                        {{ __('Fully covered by your promo and Credit Wallet balance. Confirming will settle immediately without QRIS.') }}
                    </p>
                @endif
            </div>
        </div>
    </x-ui.card>

    @if ($errors->any() && !$errors->has('promoCode') && !$errors->has('recipientEmail') && !$errors->has('recipientPhone'))
        <x-ui.alert type="error" :dismissible="false">{{ $errors->first() }}</x-ui.alert>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-3 pt-3 pr-14 sm:pr-16 border-t border-slate-200">
        <x-ui.button type="button" variant="secondary" size="sm" wire:click="returnToCustomsReview">{{ $isDomesticRoute ? __('Edit cargo') : __('Back to customs') }}</x-ui.button>
        <x-ui.button type="button" size="sm" wire:click="proceedToPayment" wire:loading.attr="disabled" wire:target="proceedToPayment,applyPromoCode">{{ __('Confirm booking') }}</x-ui.button>
    </div>
</div>
