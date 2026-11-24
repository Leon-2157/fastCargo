@php
    $modalBookingId = $createdBookingId ?: $booking->id;
    $modalTracking = $createdTrackingNumber ?: $booking->tracking_number;
@endphp

<div id="wizardSuccessModal" role="dialog" aria-modal="true" aria-labelledby="wizardSuccessModalTitle"
    class="fixed inset-0 z-50 flex items-center justify-center bg-canvas/80 backdrop-blur-md p-4 overflow-y-auto">
    <div class="fc-modal-panel w-full max-w-xl p-5 sm:p-6 space-y-5">
        <div class="flex items-start justify-between gap-3">
            <div class="flex items-center gap-3">
                <span class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-emerald-glow/40 bg-emerald-glow/15 text-emerald-glow">
                    <x-icon name="check" :size="22" />
                </span>
                <div>
                    <h4 id="wizardSuccessModalTitle" class="font-display text-lg font-bold text-ink-primary">
                        {{ __('booking.consignment_created') }}
                    </h4>
                    <p class="text-xs text-ink-muted">
                        Payment settled and multi-leg dispatch has been queued for your shipment.
                    </p>
                </div>
            </div>

            <button type="button" wire:click="$set('showSuccessModal', false)" aria-label="Close"
                class="inline-flex min-h-[44px] min-w-[44px] shrink-0 items-center justify-center rounded-lg text-ink-secondary transition hover:bg-surface-2 hover:text-ink-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow">
                <x-icon name="close" :size="18" />
            </button>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-emerald-glow/35 bg-emerald-glow/10 px-4 py-3">
            <div>
                <div class="text-[11px] font-semibold uppercase tracking-wider text-ink-muted">Tracking Number</div>
                <div class="font-mono tabular-nums text-lg font-bold text-cyan-glow">{{ $modalTracking }}</div>
            </div>
            <x-ui.badge tone="emerald" size="md" :dot="true">PAID SETTLED</x-ui.badge>
        </div>

        <div class="rounded-xl border border-border-subtle bg-surface-0/80 divide-y divide-border-subtle text-xs">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-1 px-3.5 py-2.5">
                <span class="text-ink-muted font-medium">Corridor</span>
                <span class="sm:col-span-2 font-mono text-ink-primary">
                    {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->formatHubLabel($booking->originHub) }} &rarr; {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->formatHubLabel($booking->destinationHub) }} ({{ $booking->service_tier }} &middot; {{ $booking->shipmentLegs->count() }} Legs)
                </span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-1 px-3.5 py-2.5">
                <span class="text-ink-muted font-medium">Cargo &amp; Load</span>
                <span class="sm:col-span-2 font-mono tabular-nums text-ink-secondary">
                    {{ str_replace('_', ' ', $booking->cargo_type) }} &bull;
                    {{ number_format((float) $booking->total_weight_kg, 2) }} kg /
                    {{ number_format((float) $booking->total_volume_cbm, 4) }} cbm
                </span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-1 px-3.5 py-2.5">
                <span class="text-ink-muted font-medium">Total Paid (QRIS)</span>
                <span class="sm:col-span-2 font-mono tabular-nums font-bold text-emerald-glow">
                    IDR {{ number_format($payableAmount, 0, ',', '.') }}
                </span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-1 px-3.5 py-2.5">
                <span class="text-ink-muted font-medium">Estimated Transit</span>
                <span class="sm:col-span-2 font-mono text-ink-primary">{{ trans_choice('booking.tier_eta', $transitDays, ['days' => $transitDays]) }}</span>
            </div>
            @if ($booking->total_distance_km !== null)
                <p class="text-xs text-ink-primary">{{ __('booking.total_distance', ['km' => number_format((float) $booking->total_distance_km, 2)]) }}</p>
                <p class="text-xs text-ink-secondary">{{ $booking->shipmentLegs->filter(fn ($leg) => $leg->distance_km !== null)->map(fn ($leg) => number_format((float) $leg->distance_km, 2).' km')->implode(' · ') }}</p>
            @endif
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2.5 pt-1">
            <x-ui.button :href="route('customer.tracking.show', $modalBookingId)" variant="secondary" size="sm">
                Track Shipment
            </x-ui.button>
            <x-ui.button :href="route('customer.invoices.pdf', $step3Invoice->id)" variant="secondary" size="sm" icon="file">
                Download Invoice PDF
            </x-ui.button>
            <x-ui.button :href="route('customer.bookings.show', $modalBookingId)" variant="primary" size="sm">
                <span>View Booking Detail</span>
                <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i>
            </x-ui.button>
        </div>
    </div>
</div>
