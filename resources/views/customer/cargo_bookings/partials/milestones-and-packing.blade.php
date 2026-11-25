<x-ui.card title="Consignment Packing List" icon="box" padding="p-4">
    <x-ui.table :dense="true" :card-mobile="true">
        <x-slot:head>
            <tr>
                <th>Item Description</th>
                <th>Package Unit</th>
                <th>Qty</th>
                <th>Weight (KG)</th>
                <th>Dimensions (L&times;W&times;H)</th>
                <th>Volume (CBM)</th>
                <th>DG</th>
            </tr>
        </x-slot:head>

        @foreach ($booking->items as $item)
            <tr>
                <td class="font-semibold text-ink-primary">{{ $item->item_name }}</td>
                <td class="font-mono text-xs">{{ $item->package_type }}</td>
                <td class="font-mono tabular-nums">{{ $item->quantity }}</td>
                <td class="font-mono tabular-nums">{{ number_format($item->weight_kg, 2) }}</td>
                <td class="font-mono tabular-nums text-xs whitespace-nowrap">
                    {{ $item->length_cm }} &times; {{ $item->width_cm }} &times; {{ $item->height_cm }} cm
                </td>
                <td class="font-mono tabular-nums">{{ number_format($item->volume_cbm, 4) }}</td>
                <td>
                    @if ($item->is_dangerous_good)
                        <x-ui.badge tone="crimson" size="xs">HAZMAT</x-ui.badge>
                    @else
                        <span class="text-ink-muted">-</span>
                    @endif
                </td>
            </tr>
        @endforeach

        <tr class="bg-surface-0/80 font-semibold text-ink-primary">
            <td colspan="3">Total Aggregate Load</td>
            <td class="font-mono tabular-nums text-cyan-glow">{{ number_format($booking->total_weight_kg, 2) }} KG</td>
            <td></td>
            <td class="font-mono tabular-nums text-cyan-glow">{{ number_format($booking->total_volume_cbm, 4) }} CBM</td>
            <td></td>
        </tr>
    </x-ui.table>
</x-ui.card>
