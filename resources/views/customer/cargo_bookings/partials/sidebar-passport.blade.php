{{-- Consignment Passport Card --}}
<x-ui.card class="text-center">
    <div class="space-y-4">
        <div class="inline-flex h-16 w-16 items-center justify-center rounded-2xl border border-cyan-glow/35 bg-cyan-glow/12 text-cyan-glow mx-auto">
            <i class="fas fa-qrcode text-3xl" aria-hidden="true"></i>
        </div>

        <div>
            <h3 class="font-mono text-lg font-bold text-ink-primary tabular-nums">{{ $booking->tracking_number }}</h3>
            <p class="text-xs text-ink-muted">ASEAN Multi-Modal Consignment Passport</p>
        </div>

        <dl class="rounded-xl border border-border-subtle bg-surface-0/75 p-3.5 text-left text-xs space-y-2">
            <div class="flex items-center justify-between gap-2">
                <dt class="text-ink-muted">Shipper</dt>
                <dd class="font-semibold text-ink-primary text-right">{{ $booking->shipper?->name }}</dd>
            </div>
            <div class="flex items-center justify-between gap-2">
                <dt class="text-ink-muted">Declared Value</dt>
                <dd class="font-mono tabular-nums font-semibold text-ink-primary">
                    IDR {{ number_format($booking->declared_goods_value, 0, ',', '.') }}
                </dd>
            </div>
            <div class="flex items-center justify-between gap-2">
                <dt class="text-ink-muted">HS Code</dt>
                <dd class="font-mono font-semibold text-cyan-glow">{{ $booking->hs_code ?? '8471.30' }}</dd>
            </div>
        </dl>

        @php
            $hasPaidInvoice = $booking->invoices->contains('payment_status', 'PAID_SETTLED');
        @endphp

        @if (!$hasPaidInvoice && in_array($booking->cargo_status, ['DRAFT', 'BOOKED']))
            <form method="POST" action="{{ route('customer.bookings.cancel', $booking->id) }}"
                onsubmit="return confirm('Are you sure you want to cancel this consignment?');">
                @csrf
                @method('DELETE')
                <x-ui.button type="submit" variant="danger" size="sm" class="w-full">
                    <i class="fas fa-times-circle" aria-hidden="true"></i>
                    <span>Cancel Consignment</span>
                </x-ui.button>
            </form>
        @endif
    </div>
</x-ui.card>

{{-- Manifest Allocation Card --}}
@if ($booking->manifests->isNotEmpty())
    @php $manifest = $booking->manifests->first(); @endphp
    <x-ui.card title="Manifest Allocation" icon="ship">
        <dl class="space-y-3 text-xs">
            <div>
                <dt class="text-ink-muted">Manifest Number</dt>
                <dd class="mt-0.5 font-mono font-semibold text-ink-primary">{{ $manifest->manifest_number }}</dd>
            </div>
            <div>
                <dt class="text-ink-muted">Vessel / Vehicle</dt>
                <dd class="mt-0.5 font-semibold text-ink-primary">
                    {{ $manifest->vessel_or_vehicle_name }} ({{ $manifest->voyage_number }})
                </dd>
            </div>
            <div>
                <dt class="text-ink-muted">Container ISO Serial</dt>
                <dd class="mt-0.5 font-mono font-semibold text-cyan-glow">
                    {{ $manifest->pivot->container_serial_number ?? 'FCGU-892104-7' }}
                </dd>
            </div>
            <div>
                <dt class="text-ink-muted">Security Seal</dt>
                <dd class="mt-0.5 font-mono font-semibold text-crimson-glow">
                    {{ $manifest->pivot->seal_number ?? 'PENDING_SEAL' }}
                </dd>
            </div>
            <div>
                <dt class="text-ink-muted">Estimated Arrival (ETA)</dt>
                <dd class="mt-0.5 font-mono font-semibold text-ink-primary">
                    {{ \Carbon\Carbon::parse($manifest->arrival_eta)->format('d M Y, H:i T') }}
                </dd>
            </div>
        </dl>
    </x-ui.card>
@endif

{{-- Linked Invoices Card --}}
@if ($booking->invoices->isNotEmpty())
    @php
        $invoice = $booking->invoices->first();
        $invoicePaid = $invoice->payment_status === 'PAID_SETTLED';
        $invoiceRefunded = in_array($invoice->payment_status, ['REFUNDED', 'PARTIALLY_REFUNDED'], true);
        $invoiceTone = $invoicePaid ? 'emerald' : ($invoiceRefunded ? 'cyan' : ($invoice->payment_status === 'CANCELLED' ? 'crimson' : 'amber'));
    @endphp
    <x-ui.card title="Linked Invoice" icon="file">
        <x-slot:actions>
            <x-ui.badge :tone="$invoiceTone" size="xs">
                {{ str_replace('_', ' ', $invoice->payment_status) }}
            </x-ui.badge>
        </x-slot:actions>

        <div class="space-y-4">
            <div>
                <div class="font-mono tabular-nums text-xl font-bold text-cyan-glow">
                    IDR {{ number_format($invoice->total_invoice_amount, 0, ',', '.') }}
                </div>
                <p class="mt-1 font-mono text-xs text-ink-muted">
                    {{ $invoice->invoice_number }} &bull; Due: {{ \Carbon\Carbon::parse($invoice->due_date)->format('d M Y') }}
                </p>
            </div>

            <div class="flex flex-col gap-2">
                @if ($invoicePaid || $invoiceRefunded || $invoice->payment_status === 'CANCELLED')
                    <x-ui.button :href="route('customer.invoices.show', $invoice->id)" variant="secondary" size="sm" icon="file" class="w-full">
                        View Invoice
                    </x-ui.button>
                @else
                    <x-ui.button :href="route('customer.invoices.show', $invoice->id)" variant="primary" size="sm" class="w-full">
                        <i class="fas fa-credit-card text-xs" aria-hidden="true"></i>
                        <span>Pay with QRIS</span>
                    </x-ui.button>
                @endif

                <x-ui.button :href="route('customer.invoices.pdf', $invoice->id)" variant="secondary" size="sm" class="w-full">
                    <i class="fas fa-file-pdf text-xs" aria-hidden="true"></i>
                    <span>Download PDF Invoice</span>
                </x-ui.button>
            </div>
        </div>
    </x-ui.card>
@endif
