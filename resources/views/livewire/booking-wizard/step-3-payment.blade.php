@php
    $fx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
    $directory = app(\App\Modules\Shared\Services\CountryDirectoryService::class);
    $activeCurrency = $fx->activeCurrency();
    $booking = $step3Invoice->booking;
    $baseAmount = (float) $step3Invoice->total_invoice_amount;
    $promoDiscount = (float) ($step3Invoice->promo_discount_idr ?? 0);
    $creditUsed = (float) ($step3Invoice->credit_used_idr ?? 0);
    $grossAmount = round($baseAmount + $promoDiscount + $creditUsed, 2);
    $payableAmount = (float) ($qrisData['payable_amount'] ?? $baseAmount);
    $uniqueCode = (int) ($qrisData['unique_code'] ?? max(0, (int) round($payableAmount - $baseAmount)));
    $payableInteger = (int) round($payableAmount);
    $qrPayloadText = (string) ($qrisData['qr_string'] ?? '');
    $expiresAt = $qrisData['expires_at'] ?? null;
    $expiresTs = $expiresAt?->timestamp ?? 0;
    $qrActive = (bool) ($qrisData['is_active'] ?? false);
    $remaining = $qrActive ? max(0, $expiresTs - now()->timestamp) : 0;
@endphp

@error('payment')
    <x-ui.alert type="danger" :dismissible="false" class="mb-4">{{ $message }}</x-ui.alert>
@enderror

<div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start" @if (!$isPaid && !$isCheckoutTerminated) wire:poll.4s="pollPaymentStatus" @endif>
    {{-- Left Column: Shipping Details, Route Legs & Packing Items --}}
    <div class="lg:col-span-6 fc-surface-elevated overflow-hidden min-w-0">
        <header class="flex flex-wrap items-center justify-between gap-2 border-b border-border-subtle px-4 py-3 bg-surface-0/70">
            <h3 class="font-display text-sm font-semibold text-ink-primary">{{ __('booking.shipping_details') }}</h3>
            <x-ui.badge :tone="$isPaid ? 'emerald' : 'amber'" size="sm" :dot="true" class="font-mono">
                {{ $isPaid ? __('PAID SETTLED') : __('UNPAID') }} &bull; {{ $step3Invoice->invoice_number }}
            </x-ui.badge>
        </header>

        <div class="p-4 space-y-4 text-xs min-w-0">
            <div class="rounded-xl border border-border-subtle bg-surface-0/75 divide-y divide-border-subtle">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-1 px-3 py-2.5">
                    <span class="text-ink-muted font-medium">{{ __('Tracking Reference') }}</span>
                    <span class="sm:col-span-2 font-mono font-bold text-cyan-glow tabular-nums">{{ $booking->tracking_number }}</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-1 px-3 py-2.5">
                    <span class="text-ink-muted font-medium">{{ __('Routing Corridor') }}</span>
                    <span class="sm:col-span-2 text-ink-primary font-mono">
                        <x-ui.badge tone="slate" size="xs">{{ $booking->origin_hub_id }}</x-ui.badge>
                        <i class="fas fa-arrow-right mx-1 text-ink-muted" aria-hidden="true"></i>
                        <x-ui.badge tone="cyan" size="xs">{{ $booking->destination_hub_id }}</x-ui.badge>
                        <span class="ml-1 text-ink-secondary">({{ __($booking->service_tier ?: 'REGULAR') }} &middot; {{ $booking->shipmentLegs->count() }} {{ __('Legs') }})</span>
                    </span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-1 px-3 py-2.5">
                    <span class="text-ink-muted font-medium">{{ __('Pickup Address') }}</span>
                    <span class="sm:col-span-2 text-ink-secondary break-words">{{ $booking->origin_address }}</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-1 px-3 py-2.5">
                    <span class="text-ink-muted font-medium">{{ __('Delivery Address') }}</span>
                    <span class="sm:col-span-2 text-ink-secondary break-words">{{ $booking->destination_address }}</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-1 px-3 py-2.5">
                    <span class="text-ink-muted font-medium">{{ __('Cargo & Load') }}</span>
                    <span class="sm:col-span-2 text-ink-secondary font-mono tabular-nums">
                        {{ __(str_replace('_', ' ', (string) $booking->cargo_type)) }} (HS {{ $booking->hs_code }}) &bull;
                        <strong class="text-ink-primary">{{ number_format((float) $booking->total_weight_kg, 2) }} kg</strong> /
                        <strong class="text-ink-primary">{{ number_format((float) $booking->total_volume_cbm, 4) }} cbm</strong>
                    </span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-1 px-3 py-2.5">
                    <span class="text-ink-muted font-medium">{{ __('Declared Value & ETA') }}</span>
                    <span class="sm:col-span-2 font-mono tabular-nums text-ink-primary">
                        {{ $fx->convertFromIdr((float) $booking->declared_goods_value, $activeCurrency)['formatted'] }}
                        @if ($activeCurrency !== 'IDR')
                            <span class="text-ink-muted">(IDR {{ number_format((float) $booking->declared_goods_value, 0, ',', '.') }})</span>
                        @endif
                        &middot; ~{{ $transitDays }} {{ __('Business Days') }}
                    </span>
                </div>
            </div>

            <div class="rounded-xl border border-border-subtle bg-surface-0/75 p-3 space-y-3">
                <div>
                    <div class="text-xs font-semibold text-ink-primary mb-2">
                        {{ $booking->total_distance_km === null ? __('Route legs') : __('booking.total_distance', ['km' => number_format((float) $booking->total_distance_km, 2)]) }}
                    </div>
                    <div class="space-y-1.5 max-h-32 overflow-y-auto pr-1">
                        @foreach ($booking->shipmentLegs as $leg)
                            @php
                                $legFrom = $leg->leg_type === 'FIRST_MILE' ? __('Pickup') : $directory->formatHubLabel($leg->fromHub);
                                $legTo = $leg->leg_type === 'LAST_MILE' ? __('Delivery') : $directory->formatHubLabel($leg->toHub);
                                $legTypeLabel = match ($leg->leg_type) {
                                    'FIRST_MILE' => __('First Mile'),
                                    'LAST_MILE' => __('Last Mile'),
                                    'FEEDER' => __('Feeder'),
                                    'DOMESTIC_LINEHAUL' => __('Domestic Linehaul'),
                                    'INTERNATIONAL_LINEHAUL' => __('International Linehaul'),
                                    default => __(str_replace('_', ' ', (string) $leg->leg_type)),
                                };
                            @endphp
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border-subtle bg-surface-1 px-2.5 py-1.5">
                                <span class="font-mono text-ink-primary">
                                    #{{ $leg->sequence_order }} {{ $legTypeLabel }}
                                    <span class="text-ink-muted">({{ $legFrom }} &rarr; {{ $legTo }} &bull; {{ __($leg->transport_mode) }}{{ $leg->distance_km === null ? '' : ' · '.number_format((float) $leg->distance_km, 2).' km' }})</span>
                                </span>
                                <span class="font-mono tabular-nums font-semibold text-cyan-glow whitespace-nowrap">
                                    {{ $fx->convertFromIdr((float) $leg->leg_fee_idr, $activeCurrency)['formatted'] }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div>
                    <div class="text-xs font-semibold uppercase tracking-wider text-ink-muted mb-2">{{ __('Packing Items') }}</div>
                    <div class="space-y-1.5">
                        @foreach ($booking->items as $bItem)
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border-subtle bg-surface-1 px-2.5 py-1.5">
                                <span class="text-ink-primary">
                                    <strong class="font-mono">{{ $bItem->quantity }}x</strong> {{ $bItem->item_name }}
                                    <span class="text-ink-muted">({{ __(str_replace('_', ' ', (string) $bItem->package_type)) }})</span>
                                    @if ($bItem->is_dangerous_good)
                                        <x-ui.badge tone="crimson" size="xs" class="ml-1">DG</x-ui.badge>
                                    @endif
                                </span>
                                <span class="font-mono tabular-nums text-ink-muted whitespace-nowrap">
                                    {{ number_format((float) $bItem->weight_kg, 1) }} kg
                                    @if ((float) $bItem->length_cm > 0 && (float) $bItem->width_cm > 0 && (float) $bItem->height_cm > 0)
                                        &bull; {{ (int) $bItem->length_cm }}x{{ (int) $bItem->width_cm }}x{{ (int) $bItem->height_cm }} cm
                                    @endif
                                </span>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                @if ($isCheckoutTerminated)
                    <x-ui.button type="button" variant="primary" size="sm" wire:click="resetWizardDraft">
                        <i class="fas fa-plus" aria-hidden="true"></i>
                        <span>{{ __('Start New Booking') }}</span>
                    </x-ui.button>
                @elseif (!$isPaid)
                    <x-ui.button type="button" variant="danger" size="sm"
                        wire:click="cancelAndEditConsignment"
                        wire:confirm="{{ __('Discard the current unpaid booking and QRIS code to edit your shipment?') }}"
                        wire:loading.attr="disabled"
                        wire:target="cancelAndEditConsignment,regenerateQris">
                        <i class="fas fa-times" aria-hidden="true"></i>
                        <span>{{ __('Edit Consignment') }}</span>
                    </x-ui.button>
                @else
                    <x-ui.button type="button" variant="emerald" size="sm" wire:click="$set('showSuccessModal', true)">
                        <i class="fas fa-check-circle" aria-hidden="true"></i>
                        <span>{{ __('View Booking Confirmation') }}</span>
                    </x-ui.button>
                    <x-ui.button :href="route('customer.invoices.show', $step3Invoice->id)" variant="secondary" size="sm">
                        {{ __('View Invoice Receipt') }}
                    </x-ui.button>
                @endif
            </div>
        </div>
    </div>

    {{-- Right Column: Dark Fintech QRIS Terminal --}}
    <div data-wizard-qris-checkout data-qris-active="{{ $qrActive ? '1' : '0' }}" class="lg:col-span-6 rounded-2xl border border-cyan-glow/40 bg-surface-0/95 shadow-glow-cyan overflow-hidden min-w-0">
        <header class="flex flex-wrap items-center justify-between gap-2 border-b border-cyan-glow/25 bg-cyan-glow/10 px-4 py-3">
            <div class="flex items-center gap-2">
                <i class="fas fa-qrcode text-cyan-glow" aria-hidden="true"></i>
                <h3 class="font-display text-sm font-semibold text-ink-primary">{{ __('booking.qris_payment') }}</h3>
            </div>
            @if ($isPaid)
                <x-ui.badge tone="emerald" size="sm" :dot="true">{{ __('booking.payment_confirmed') }}</x-ui.badge>
            @else
                <span data-qris-waiting @class(['hidden' => ! $qrActive])>
                    <x-ui.badge tone="amber" size="sm" :dot="true" :pulse="true">{{ __('booking.awaiting_payment') }}</x-ui.badge>
                </span>
                <span data-qris-failed @class(['hidden' => $qrActive])>
                    <x-ui.badge tone="crimson" size="sm" :dot="true">{{ __('booking.payment_failed') }}</x-ui.badge>
                </span>
            @endif
        </header>

        <div class="p-4 sm:p-5">
            @if ($isPaid)
                <div class="py-6 text-center space-y-3">
                    <span class="inline-flex h-14 w-14 items-center justify-center rounded-2xl border border-emerald-glow/40 bg-emerald-glow/15 text-emerald-glow">
                        <x-icon name="check" :size="28" />
                    </span>
                    <h4 class="font-display text-lg font-bold text-ink-primary">{{ __('booking.payment_settled') }}</h4>
                    <p class="text-xs text-ink-secondary">
                        {{ __('Escrow protection is active for') }} <span class="font-mono text-cyan-glow">{{ $booking->tracking_number }}</span>.
                    </p>
                    @if ($promoDiscount > 0 || $creditUsed > 0)
                        <div class="mx-auto max-w-sm rounded-xl border border-border-subtle bg-surface-1 p-3 text-left text-xs space-y-1.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-ink-muted">{{ __('Gross Charges') }}</span>
                                <span class="font-mono tabular-nums text-ink-primary">{{ $fx->convertFromIdr($grossAmount, $activeCurrency)['formatted'] }}</span>
                            </div>
                            @if ($promoDiscount > 0)
                                <div class="flex items-center justify-between gap-2 text-emerald-glow">
                                    <span>{{ __('Promo discount') }} ({{ $step3Invoice->promo_code }})</span>
                                    <span class="font-mono tabular-nums">- {{ $fx->convertFromIdr($promoDiscount, $activeCurrency)['formatted'] }}</span>
                                </div>
                            @endif
                            @if ($creditUsed > 0)
                                <div class="flex items-center justify-between gap-2 text-emerald-glow">
                                    <span>{{ __('Credit Wallet') }}</span>
                                    <span class="font-mono tabular-nums">- {{ $fx->convertFromIdr($creditUsed, $activeCurrency)['formatted'] }}</span>
                                </div>
                            @endif
                            <div class="flex items-center justify-between gap-2 border-t border-border-subtle pt-1.5 font-semibold">
                                <span class="text-ink-primary">{{ $baseAmount <= 0 ? __('Settled via Wallet / Promo') : __('Paid via QRIS') }}</span>
                                <span class="font-mono tabular-nums text-emerald-glow">
                                    {{ $fx->convertFromIdr($baseAmount <= 0 ? ($promoDiscount + $creditUsed) : $baseAmount, $activeCurrency)['formatted'] }}
                                </span>
                            </div>
                        </div>
                    @endif
                    <div class="pt-2">
                        <x-ui.button :href="route('customer.bookings.show', $booking->id)" variant="primary" size="sm">
                            <span>{{ __('View Booking Detail') }}</span>
                            <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i>
                        </x-ui.button>
                    </div>
                </div>
            @elseif ($isCheckoutTerminated)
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
            @elseif(empty($qrisData))
                <p>{{ __('Merchant QRIS is currently unavailable.') }}</p>
                <x-ui.button type="button" wire:click="regenerateQris">{{ __('Try again') }}</x-ui.button>
            @else
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-4 items-center">
                    <div class="sm:col-span-5 text-center space-y-2.5">
                        <div data-qris-payment-code @class(['fc-qris-frame mx-auto max-w-[200px]', 'hidden' => ! $qrActive])>
                            @if (!empty($qrisData['qr_svg']))
                                <div class="qris-checkout-svg w-full [&_svg]:w-full [&_svg]:h-auto [&_svg]:block">
                                    {!! $qrisData['qr_svg'] !!}
                                </div>
                            @else
                                <div class="py-8 text-canvas">
                                    <i class="fas fa-qrcode fa-4x" aria-hidden="true"></i>
                                </div>
                            @endif
                        </div>

                        <div id="wizardQrisCountdownWrap" data-expires-ts="{{ $expiresTs }}"
                            class="inline-flex items-center justify-center gap-1.5 rounded-full border border-border-subtle bg-surface-1 px-3 py-1 text-xs text-ink-secondary">
                            <i class="fas fa-clock text-crimson-glow" aria-hidden="true"></i>
                            <strong id="wizardQrisCountdown" @class(['font-mono tabular-nums text-ink-primary [&.text-danger]:text-crimson-glow', 'text-danger' => ! $qrActive])>{{ sprintf('%02d:%02d', intdiv($remaining, 60), $remaining % 60) }}</strong>
                        </div>
                    </div>

                    <div class="sm:col-span-7 space-y-3 min-w-0">
                        <div class="rounded-xl border border-border-subtle bg-surface-1 p-3 space-y-2 text-xs">
                            @if ($promoDiscount > 0 || $creditUsed > 0)
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-ink-muted">{{ __('Gross Charges:') }}</span>
                                    <span class="font-mono tabular-nums text-ink-primary">{{ $fx->convertFromIdr($grossAmount, $activeCurrency)['formatted'] }}</span>
                                </div>
                                @if ($promoDiscount > 0)
                                    <div class="flex items-center justify-between gap-2 text-emerald-glow">
                                        <span>{{ __('Promo discount') }} ({{ $step3Invoice->promo_code }})</span>
                                        <span class="font-mono tabular-nums">- {{ $fx->convertFromIdr($promoDiscount, $activeCurrency)['formatted'] }}</span>
                                    </div>
                                @endif
                                @if ($creditUsed > 0)
                                    <div class="flex items-center justify-between gap-2 text-emerald-glow">
                                        <span>{{ __('Credit Wallet') }}</span>
                                        <span class="font-mono tabular-nums">- {{ $fx->convertFromIdr($creditUsed, $activeCurrency)['formatted'] }}</span>
                                    </div>
                                @endif
                            @endif
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-ink-muted">{{ __('Total Estimated:') }}</span>
                                <span class="font-mono tabular-nums text-ink-primary">{{ $fx->convertFromIdr($baseAmount, $activeCurrency)['formatted'] }}</span>
                            </div>
                            @if ($uniqueCode > 0)
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-ink-muted">{{ __('Unique Code:') }}</span>
                                    <span class="font-mono tabular-nums font-semibold text-amber-glow">+ {{ number_format($uniqueCode, 0, ',', '.') }}</span>
                                </div>
                            @endif
                            <div class="flex items-center justify-between gap-2 border-t border-border-subtle pt-2">
                                <span class="font-semibold text-ink-primary">{{ __('Payable:') }}</span>
                                <div class="flex items-center gap-2">
                                    <span class="text-right">
                                        <span class="block font-mono tabular-nums text-sm font-bold text-cyan-glow">
                                            {{ $fx->convertFromIdr($payableAmount, $activeCurrency)['formatted'] }}
                                        </span>
                                        @if ($activeCurrency !== 'IDR')
                                            <span class="block font-mono tabular-nums text-[11px] text-ink-muted">
                                                QRIS: IDR {{ number_format($payableAmount, 0, ',', '.') }}
                                            </span>
                                        @endif
                                    </span>
                                    <button type="button"
                                        data-wizard-copy data-qris-copy @disabled(! $qrActive) data-copy-value="{{ $payableInteger }}"
                                        aria-label="{{ __('Copy exact payable amount') }}"
                                        class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-lg border border-border-hairline bg-surface-0 text-cyan-glow transition hover:bg-cyan-glow/15 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow">
                                        <i class="fas fa-copy" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center justify-between gap-2 text-xs">
                            <span class="text-ink-muted truncate">
                                {{ __('Ref:') }} <code class="font-mono text-ink-primary">{{ $qrisData['transaction_ref'] ?? 'QRIS-PENDING' }}</code>
                            </span>
                            @if ($qrPayloadText !== '')
                                <button type="button"
                                    data-wizard-copy data-qris-copy @disabled(! $qrActive) data-copy-value="{{ $qrPayloadText }}"
                                    aria-label="{{ __('Copy QRIS payload') }}"
                                    class="inline-flex min-h-[44px] shrink-0 items-center gap-1.5 rounded-lg border border-border-subtle bg-surface-2 px-3 text-xs font-semibold text-ink-primary transition hover:border-cyan-glow/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow">
                                    <i class="fas fa-copy" aria-hidden="true"></i>
                                    <span>{{ __('Copy QRIS') }}</span>
                                </button>
                            @endif
                        </div>

                        <div class="flex items-center gap-2.5 rounded-xl border border-cyan-glow/30 bg-cyan-glow/10 px-3 py-2.5 text-xs text-ink-primary" role="status">
                            <span data-qris-waiting @class(['h-3.5 w-3.5 shrink-0 animate-spin rounded-full border-2 border-cyan-glow border-t-transparent', 'hidden' => ! $qrActive]) aria-hidden="true"></span>
                            <span data-qris-waiting @class(['hidden' => ! $qrActive])>{{ __('booking.checking_payment') }}</span>
                            <span data-qris-failed @class(['text-crimson-glow', 'hidden' => $qrActive])>{{ __('booking.payment_failed') }}</span>
                        </div>

                        <x-ui.button type="button" variant="secondary" size="sm" wire:click="regenerateQris" wire:loading.attr="disabled" wire:target="regenerateQris,cancelAndEditConsignment" class="w-full">
                            <i class="fas fa-sync-alt" aria-hidden="true"></i>
                            <span>{{ __('booking.regenerate_qris') }}</span>
                        </x-ui.button>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>

@if ($showSuccessModal)
    @include('livewire.booking-wizard.success-modal')
@endif
