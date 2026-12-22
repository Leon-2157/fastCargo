@php
    $fx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
    $activeCurrency = $fx->activeCurrency();
@endphp

@if ($booking->invoices->isNotEmpty())
    @php
        $invoice = $booking->invoices->first();
        $deadline = app(\App\Modules\Shared\Services\UnpaidBookingExpirationService::class)->paymentDeadline($invoice);
        $invoicePaid = $invoice->payment_status === 'PAID_SETTLED';
        $invoiceRefunded = in_array($invoice->payment_status, ['REFUNDED', 'PARTIALLY_REFUNDED'], true);
        $invoiceTone = $invoicePaid ? 'emerald' : ($invoiceRefunded ? 'cyan' : ($invoice->payment_status === 'CANCELLED' ? 'crimson' : 'amber'));
    @endphp
    <x-ui.card :title="__('Linked Invoice')" icon="file" padding="p-4">
        <x-slot:actions>
            <x-ui.badge :tone="$invoiceTone" size="xs">
                {{ __(str_replace('_', ' ', (string) $invoice->payment_status)) }}
            </x-ui.badge>
        </x-slot:actions>

        <div class="space-y-3">
            <div>
                <div class="font-mono tabular-nums text-xl font-bold text-blue-700">
                    {{ $fx->convertFromIdr((float) $invoice->total_invoice_amount, $activeCurrency)['formatted'] }}
                </div>
                <p class="mt-1 font-mono text-xs text-ink-muted">
                    {{ $invoice->invoice_number }}
                    @if ($invoice->payment_status === 'UNPAID' && $invoice->awaiting_customs_review)
                        &bull; {{ __('Awaiting document approval') }}
                    @elseif ($deadline)
                        &bull; {{ __('Payment deadline: :date', ['date' => app(\App\Modules\Shared\Services\UserTimezoneService::class)->format($deadline, auth('customer')->user(), 'd M Y, H:i T')]) }}
                    @endif
                </p>
            </div>

            <div class="flex flex-wrap gap-2">
                @if ($invoicePaid || $invoiceRefunded || $invoice->payment_status === 'CANCELLED')
                    <x-ui.button :href="route('customer.invoices.show', $invoice->id)" variant="secondary" size="sm" icon="file" class="flex-1">
                        {{ __('View Invoice') }}
                    </x-ui.button>
                @else
                    <x-ui.button :href="route('customer.invoices.show', $invoice->id)" variant="primary" size="sm" class="flex-1">
                        <i class="fas fa-credit-card text-xs" aria-hidden="true"></i>
                        <span>{{ __('Pay with QRIS') }}</span>
                    </x-ui.button>
                @endif

                <x-ui.button :href="route('customer.invoices.pdf', $invoice->id)" variant="secondary" size="sm" class="flex-1">
                    <i class="fas fa-file-pdf text-xs" aria-hidden="true"></i>
                    <span>{{ __('Download PDF') }}</span>
                </x-ui.button>
            </div>
        </div>
    </x-ui.card>
@endif

@if ($booking->manifests->isNotEmpty())
    @php $manifest = $booking->manifests->first(); @endphp
    <x-ui.card :title="__('Manifest Allocation')" icon="ship" padding="p-4">
        <dl class="grid grid-cols-1 gap-3 text-xs sm:grid-cols-2">
            <div>
                <dt class="text-ink-muted">{{ __('Manifest Number') }}</dt>
                <dd class="mt-0.5 font-mono font-semibold text-ink-primary">{{ $manifest->manifest_number }}</dd>
            </div>
            <div>
                <dt class="text-ink-muted">{{ __('Vessel / Vehicle') }}</dt>
                <dd class="mt-0.5 font-semibold text-ink-primary">{{ $manifest->vessel_or_vehicle_name }} ({{ $manifest->voyage_number }})</dd>
            </div>
            <div>
                <dt class="text-ink-muted">{{ __('Container ISO Serial') }}</dt>
                <dd class="mt-0.5 font-mono font-semibold text-blue-700">{{ $manifest->pivot->container_serial_number ?: __('Pending assignment') }}</dd>
            </div>
            <div>
                <dt class="text-ink-muted">{{ __('Security Seal') }}</dt>
                <dd class="mt-0.5 font-mono font-semibold text-ink-primary">{{ $manifest->pivot->seal_number ? str_replace('_', ' ', $manifest->pivot->seal_number) : __('Pending seal') }}</dd>
            </div>
            @if ($manifest->arrival_eta)
                <div class="sm:col-span-2">
                    <dt class="text-ink-muted">{{ __('Estimated Arrival (ETA)') }}</dt>
                    <dd class="mt-0.5 font-mono font-semibold text-ink-primary">{{ \Carbon\Carbon::parse($manifest->arrival_eta)->format('d M Y, H:i T') }}</dd>
                </div>
            @endif
        </dl>
    </x-ui.card>
@endif
