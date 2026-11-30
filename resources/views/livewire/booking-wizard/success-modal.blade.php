@php
    $fx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
    $activeCurrency = $fx->activeCurrency();
    $modalBookingId = $createdBookingId ?: $booking->id;
    $modalTracking = $createdTrackingNumber ?: $booking->tracking_number;
    $promoDiscount = (float) ($step3Invoice->promo_discount_idr ?? 0);
    $creditUsed = (float) ($step3Invoice->credit_used_idr ?? 0);
    $netInvoiceIdr = (float) $step3Invoice->total_invoice_amount;
    $settledViaReductions = $netInvoiceIdr <= 0 && ($promoDiscount > 0 || $creditUsed > 0);
    $paidLabel = match (true) {
        $settledViaReductions && $creditUsed > 0 && $promoDiscount > 0 => __('Settled via Credit Wallet & Promo'),
        $settledViaReductions && $creditUsed > 0 => __('Settled via Credit Wallet'),
        $settledViaReductions => __('Settled via Promo'),
        default => __('Total Paid (QRIS)'),
    };
    $displayPaidIdr = $settledViaReductions ? ($creditUsed + $promoDiscount) : $payableAmount;
@endphp

<div id="wizardSuccessModal" role="dialog" aria-modal="true" aria-labelledby="wizardSuccessModalTitle"
    class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/55 backdrop-blur-sm p-4 overflow-y-auto">
    <div class="fc-modal-panel rounded-2xl border border-slate-200 bg-white shadow-xl w-full max-w-xl p-5 sm:p-6 space-y-5">
        <div class="flex items-start justify-between gap-3">
            <div class="flex items-center gap-3">
                <span class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-emerald-200 bg-emerald-50 text-[#047857]">
                    <x-icon name="check" :size="22" />
                </span>
                <div>
                    <h4 id="wizardSuccessModalTitle" class="font-display text-lg font-bold text-slate-900">
                        {{ __('booking.consignment_created') }}
                    </h4>
                    <p class="text-xs text-slate-600">
                        {{ __('Payment settled and multi-leg dispatch has been queued for your shipment.') }}
                    </p>
                </div>
            </div>

            <button type="button" wire:click="$set('showSuccessModal', false)" aria-label="{{ __('Close') }}"
                class="inline-flex min-h-[44px] min-w-[44px] shrink-0 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1D4ED8]">
                <x-icon name="close" :size="18" />
            </button>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50/75 px-4 py-3">
            <div>
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-600">{{ __('Tracking Number') }}</div>
                <div class="font-mono tabular-nums text-lg font-bold text-[#1D4ED8]">{{ $modalTracking }}</div>
            </div>
            <x-ui.badge tone="emerald" size="md" :dot="true">{{ __('PAID SETTLED') }}</x-ui.badge>
        </div>

        <div class="rounded-xl border border-slate-200 bg-slate-50 divide-y divide-slate-200 text-xs">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-1 px-3.5 py-2.5">
                <span class="text-slate-600 font-medium">{{ __('Corridor') }}</span>
                <span class="sm:col-span-2 font-mono text-slate-900">
                    {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->formatHubLabel($booking->originHub) }} &rarr; {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->formatHubLabel($booking->destinationHub) }} ({{ __($booking->service_tier ?: 'REGULAR') }} &middot; {{ $booking->shipmentLegs->count() }} {{ __('Legs') }})
                </span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-1 px-3.5 py-2.5">
                <span class="text-slate-600 font-medium">{{ __('Cargo & Load') }}</span>
                <span class="sm:col-span-2 font-mono tabular-nums text-slate-700">
                    {{ __(str_replace('_', ' ', (string) $booking->cargo_type)) }} &bull;
                    {{ number_format((float) $booking->total_weight_kg, 2) }} kg /
                    {{ number_format((float) $booking->total_volume_cbm, 4) }} cbm
                </span>
            </div>
            @if ($promoDiscount > 0)
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-1 px-3.5 py-2.5">
                    <span class="text-slate-600 font-medium">{{ __('Promo discount') }} ({{ $step3Invoice->promo_code }})</span>
                    <span class="sm:col-span-2 font-mono tabular-nums font-semibold text-[#047857]">
                        - {{ $fx->convertFromIdr($promoDiscount, $activeCurrency)['formatted'] }}
                    </span>
                </div>
            @endif
            @if ($creditUsed > 0)
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-1 px-3.5 py-2.5">
                    <span class="text-slate-600 font-medium">{{ __('Credit Wallet') }}</span>
                    <span class="sm:col-span-2 font-mono tabular-nums font-semibold text-[#047857]">
                        - {{ $fx->convertFromIdr($creditUsed, $activeCurrency)['formatted'] }}
                    </span>
                </div>
            @endif
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-1 px-3.5 py-2.5">
                <span class="text-slate-600 font-medium">{{ $paidLabel }}</span>
                <span class="sm:col-span-2 font-mono tabular-nums font-bold text-[#047857]">
                    {{ $fx->convertFromIdr($displayPaidIdr, $activeCurrency)['formatted'] }}
                    @if ($activeCurrency !== 'IDR')
                        <span class="ml-1 text-[11px] font-normal text-slate-600">(IDR {{ number_format($displayPaidIdr, 0, ',', '.') }})</span>
                    @endif
                </span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-1 px-3.5 py-2.5">
                <span class="text-slate-600 font-medium">{{ __('Estimated Transit') }}</span>
                <span class="sm:col-span-2 font-mono text-slate-900">{{ trans_choice('booking.tier_eta', $transitDays, ['days' => $transitDays]) }}</span>
            </div>
            @if ($booking->total_distance_km !== null)
                <div class="px-3.5 py-2.5 space-y-1">
                    <p class="text-xs font-medium text-slate-900">{{ __('booking.total_distance', ['km' => number_format((float) $booking->total_distance_km, 2)]) }}</p>
                    <p class="text-xs font-mono text-slate-600">{{ $booking->shipmentLegs->filter(fn ($leg) => $leg->distance_km !== null)->map(fn ($leg) => number_format((float) $leg->distance_km, 2).' km')->implode(' · ') }}</p>
                </div>
            @endif
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2.5 pt-1">
            <x-ui.button :href="route('customer.tracking.show', $modalBookingId)" variant="secondary" size="sm">
                {{ __('Track Shipment') }}
            </x-ui.button>
            <x-ui.button :href="route('customer.invoices.pdf', $step3Invoice->id)" variant="secondary" size="sm" icon="file">
                {{ __('Download Invoice PDF') }}
            </x-ui.button>
            <x-ui.button :href="route('customer.bookings.show', $modalBookingId)" variant="primary" size="sm">
                <span>{{ __('View Booking Detail') }}</span>
                <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i>
            </x-ui.button>
        </div>
    </div>
</div>
