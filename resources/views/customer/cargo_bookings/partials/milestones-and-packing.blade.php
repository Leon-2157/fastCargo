<x-ui.card :title="__('Consignment Packing List')" icon="box" padding="p-4">
    <x-ui.table :dense="true" :card-mobile="true">
        <x-slot:head>
            <tr>
                <th>{{ __('Item Description') }}</th>
                <th>{{ __('Package Unit') }}</th>
                <th>{{ __('Qty') }}</th>
                <th>{{ __('Weight (KG)') }}</th>
                <th>{{ __('Dimensions') }} (L&times;W&times;H)</th>
                <th>{{ __('Volume (CBM)') }}</th>
                <th>{{ __('DG') }}</th>
            </tr>
        </x-slot:head>

        @foreach ($booking->items as $item)
            <tr>
                <td data-label="{{ __('Item Description') }}" class="font-semibold text-ink-primary">{{ $item->item_name }}</td>
                <td data-label="{{ __('Package Unit') }}" class="font-mono text-xs">{{ __(str_replace('_', ' ', (string) $item->package_type)) }}</td>
                <td data-label="{{ __('Qty') }}" class="font-mono tabular-nums">{{ $item->quantity }}</td>
                <td data-label="{{ __('Weight (KG)') }}" class="font-mono tabular-nums">{{ number_format($item->weight_kg, 2) }}</td>
                <td data-label="{{ __('Dimensions') }}" class="font-mono tabular-nums text-xs whitespace-nowrap">
                    {{ $item->length_cm }} &times; {{ $item->width_cm }} &times; {{ $item->height_cm }} cm
                </td>
                <td data-label="{{ __('Volume (CBM)') }}" class="font-mono tabular-nums">{{ number_format($item->volume_cbm, 4) }}</td>
                <td data-label="{{ __('DG') }}">
                    @if ($item->is_dangerous_good)
                        <x-ui.badge tone="crimson" size="xs">{{ __('HAZMAT') }}</x-ui.badge>
                    @else
                        <span class="text-ink-muted">-</span>
                    @endif
                </td>
            </tr>
        @endforeach

        <tr class="bg-slate-50 font-semibold text-ink-primary">
            <td data-label="{{ __('Total Aggregate Load') }}" colspan="3">{{ __('Total Aggregate Load') }}</td>
            <td data-label="{{ __('Weight (KG)') }}" class="font-mono tabular-nums text-blue-700">{{ number_format($booking->total_weight_kg, 2) }} KG</td>
            <td class="hidden sm:table-cell"></td>
            <td data-label="{{ __('Volume (CBM)') }}" class="font-mono tabular-nums text-blue-700">{{ number_format($booking->total_volume_cbm, 4) }} CBM</td>
            <td class="hidden sm:table-cell"></td>
        </tr>
    </x-ui.table>
</x-ui.card>
