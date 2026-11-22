<x-ui.card title="Consignment Specifications" icon="clipboard">
    <x-slot:actions>
        <x-ui.badge :tone="$statusTone" size="sm" dot>
            {{ str_replace('_', ' ', $booking->cargo_status) }}
        </x-ui.badge>
    </x-slot:actions>

    <dl class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
        <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
            <dt class="text-ink-muted">Origin Hub</dt>
            <dd class="mt-1 font-semibold text-ink-primary">
                <span class="font-mono text-cyan-glow">{{ $opShowOrigId }}</span> — {{ $opShowOrigHub?->city ?? $opShowOrigHub?->name ?? 'Origin' }}
            </dd>
        </div>
        <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
            <dt class="text-ink-muted">Destination Hub</dt>
            <dd class="mt-1 font-semibold text-ink-primary">
                <span class="font-mono text-cyan-glow">{{ $opShowDestId }}</span> — {{ $opShowDestHub?->city ?? $opShowDestHub?->name ?? 'Destination' }}
            </dd>
        </div>
        <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
            <dt class="text-ink-muted">Service &amp; Mode</dt>
            <dd class="mt-1">
                <x-ui.badge tone="cyan" size="xs">{{ $opShowMode }} ({{ $booking->service_tier ?? 'STANDARD' }})</x-ui.badge>
            </dd>
        </div>

        <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
            <dt class="text-ink-muted">Booking Model</dt>
            <dd class="mt-1 font-semibold text-ink-primary">{{ str_replace('_', ' ', $booking->booking_type) }}</dd>
        </div>
        <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
            <dt class="text-ink-muted">Cargo Classification</dt>
            <dd class="mt-1 font-semibold text-ink-primary">{{ str_replace('_', ' ', $booking->cargo_type) }}</dd>
        </div>
        <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
            <dt class="text-ink-muted">HS Tariff Code</dt>
            <dd class="mt-1 font-mono font-semibold text-cyan-glow">{{ $booking->hs_code ?? '8471.30' }}</dd>
        </div>

        @if ($booking->origin_address || $booking->destination_address)
            <div class="sm:col-span-3 grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
                    <dt class="text-ink-muted">Pickup Pin Address</dt>
                    <dd class="mt-1 font-medium text-ink-primary break-words">{{ $booking->origin_address ?? 'Pinned Location' }}</dd>
                </div>
                <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
                    <dt class="text-ink-muted">Delivery Pin Address</dt>
                    <dd class="mt-1 font-medium text-ink-primary break-words">{{ $booking->destination_address ?? 'Pinned Location' }}</dd>
                </div>
            </div>
        @endif

        <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
            <dt class="text-ink-muted">Gross Weight</dt>
            <dd class="mt-1 font-mono tabular-nums font-bold text-ink-primary">{{ number_format($booking->total_weight_kg, 2) }} KG</dd>
        </div>
        <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
            <dt class="text-ink-muted">Total Volumetric Metric</dt>
            <dd class="mt-1 font-mono tabular-nums font-bold text-ink-primary">{{ number_format($booking->total_volume_cbm, 4) }} CBM</dd>
        </div>
        <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
            <dt class="text-ink-muted">Declared Goods Value</dt>
            <dd class="mt-1 font-mono tabular-nums font-bold text-emerald-glow">IDR {{ number_format($booking->declared_goods_value, 0, ',', '.') }}</dd>
        </div>
    </dl>
</x-ui.card>

<x-ui.card title="Packing List Inspection" icon="box" padding="p-0">
    <x-ui.table dense card-mobile>
        <x-slot:head>
            <tr>
                <th>Item Description</th>
                <th>Package Unit</th>
                <th>Qty</th>
                <th>Weight (KG)</th>
                <th>Dimensions</th>
                <th>CBM</th>
                <th>Dangerous Goods</th>
            </tr>
        </x-slot:head>

        @foreach ($booking->items as $item)
            <tr>
                <td class="font-semibold text-ink-primary">{{ $item->item_name }}</td>
                <td class="font-mono text-xs">{{ $item->package_type }}</td>
                <td class="font-mono tabular-nums">{{ $item->quantity }}</td>
                <td class="font-mono tabular-nums">{{ number_format($item->weight_kg, 2) }}</td>
                <td class="font-mono tabular-nums text-xs whitespace-nowrap">{{ $item->length_cm }} × {{ $item->width_cm }} × {{ $item->height_cm }} cm</td>
                <td class="font-mono tabular-nums">{{ number_format($item->volume_cbm, 4) }}</td>
                <td>
                    @if ($item->is_dangerous_good)
                        <x-ui.badge tone="crimson" size="xs">HAZMAT</x-ui.badge>
                    @else
                        <span class="text-ink-muted">—</span>
                    @endif
                </td>
            </tr>
        @endforeach
    </x-ui.table>
</x-ui.card>
