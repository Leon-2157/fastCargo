{{-- Compact 3-Column Consignment Summary Card (Matches booking-detail.jpg) --}}
<section class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] p-4 sm:p-5 space-y-4 min-w-0">
    <div class="flex flex-wrap items-center justify-between gap-2 min-w-0">
        <h2 class="font-display text-sm sm:text-base font-semibold text-[#F3F4F6]">
            {{ __('Consignment Summary') }}
        </h2>
        <div class="flex flex-wrap items-center gap-1.5">
            <x-ui.badge tone="cyan" size="xs">{{ __($opShowMode) }} ({{ __($booking->service_tier ?? 'STANDARD') }})</x-ui.badge>
            <x-ui.badge tone="slate" size="xs">{{ __(str_replace('_', ' ', (string) $booking->booking_type)) }}</x-ui.badge>
        </div>
    </div>

    <dl class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs min-w-0">
        <div class="rounded-xl bg-[#13161B] border border-white/[0.08] p-3.5 space-y-1 min-w-0">
            <dt class="text-[11px] font-medium text-[#7C8494]">{{ __('Origin Pickup') }}</dt>
            <dd class="font-semibold text-[#F3F4F6] break-words">
                {{ $opShowOrigHub?->city ?? $opShowOrigHub?->name ?? __('Origin') }}
            </dd>
            <dd class="text-[11px] text-[#A1A7B3] font-mono break-words">
                {{ $opShowOrigId }}
                @if ($opShowOrigHub?->name)
                    <span class="font-sans text-[#7C8494]"> &middot; {{ $opShowOrigHub->name }}</span>
                @endif
            </dd>
        </div>

        <div class="rounded-xl bg-[#13161B] border border-white/[0.08] p-3.5 space-y-1 min-w-0">
            <dt class="text-[11px] font-medium text-[#7C8494]">{{ __('Destination Delivery') }}</dt>
            <dd class="font-semibold text-[#F3F4F6] break-words">
                {{ $opShowDestHub?->city ?? $opShowDestHub?->name ?? __('Destination') }}
            </dd>
            <dd class="text-[11px] text-[#A1A7B3] font-mono break-words">
                {{ $opShowDestId }}
                @if ($opShowDestHub?->name)
                    <span class="font-sans text-[#7C8494]"> &middot; {{ $opShowDestHub->name }}</span>
                @endif
            </dd>
        </div>

        <div class="rounded-xl bg-[#13161B] border border-white/[0.08] p-3.5 space-y-1 min-w-0">
            <dt class="text-[11px] font-medium text-[#7C8494]">{{ __('Cargo & Load') }}</dt>
            <dd class="font-mono tabular-nums font-semibold text-[#F3F4F6]">
                {{ __(str_replace('_', ' ', (string) $booking->cargo_type)) }} &middot; {{ number_format((float) $booking->total_weight_kg, 2) }} kg &middot; {{ number_format((float) $booking->total_volume_cbm, 3) }} cbm
            </dd>
            <dd class="text-[11px] text-[#A1A7B3] truncate">
                {{ __('Shipper') }}: {{ $booking->shipper?->name ?? __('Shipper') }}
            </dd>
        </div>
    </dl>

    @if ($booking->origin_address || $booking->destination_address)
        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs min-w-0">
            <div class="rounded-xl bg-[#13161B] border border-white/[0.08] p-3 min-w-0">
                <dt class="text-[11px] font-medium text-[#7C8494]">{{ __('Pickup Pin Address') }}</dt>
                <dd class="mt-1 font-medium text-[#F3F4F6] break-words">{{ $booking->origin_address ?? __('Pinned Location') }}</dd>
                @if ($booking->pickup_instructions)
                    <dt class="mt-2">{{ __('Pickup instructions') }}</dt>
                    <dd class="break-words">{{ $booking->pickup_instructions }}</dd>
                @endif
                @include('components.shipment.departure')
            </div>
            <div class="rounded-xl bg-[#13161B] border border-white/[0.08] p-3 min-w-0">
                <dt class="text-[11px] font-medium text-[#7C8494]">{{ __('Delivery Pin Address') }}</dt>
                <dd class="mt-1 font-medium text-[#F3F4F6] break-words">{{ $booking->destination_address ?? __('Pinned Location') }}</dd>
            </div>
        </dl>
    @endif

    <dl class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs min-w-0 pt-1 border-t border-white/[0.06]">
        <div class="min-w-0">
            <dt class="text-[11px] text-[#7C8494]">{{ __('HS Tariff Code') }}</dt>
            <dd class="mt-0.5 font-mono font-semibold text-[#60A5FA] tabular-nums">{{ $booking->hs_code ?: __('Not assigned') }}</dd>
        </div>
        <div class="min-w-0">
            <dt class="text-[11px] text-[#7C8494]">{{ __('Gross Weight') }}</dt>
            <dd class="mt-0.5 font-mono tabular-nums font-semibold text-[#F3F4F6]">{{ number_format((float) $booking->total_weight_kg, 2) }} KG</dd>
        </div>
        <div class="min-w-0">
            <dt class="text-[11px] text-[#7C8494]">{{ __('Total Volumetric Metric') }}</dt>
            <dd class="mt-0.5 font-mono tabular-nums font-semibold text-[#F3F4F6]">{{ number_format((float) $booking->total_volume_cbm, 4) }} CBM</dd>
        </div>
        <div class="min-w-0">
            <dt class="text-[11px] text-[#7C8494]">{{ __('Declared Goods Value') }}</dt>
            <dd class="mt-0.5 font-mono tabular-nums font-semibold text-[#4ADE80]">IDR {{ number_format((float) $booking->declared_goods_value, 0, ',', '.') }}</dd>
        </div>
    </dl>
</section>

{{-- Packing List Inspection --}}
<x-ui.card :title="__('Packing List Inspection')" icon="box" padding="p-0">
    <x-ui.table dense card-mobile class="[&_.fc-table-wrap]:border-0 [&_.fc-table-wrap]:rounded-none">
        <x-slot:head>
            <tr>
                <th>{{ __('Item') }}</th>
                <th>{{ __('Qty') }}</th>
                <th>{{ __('Weight') }}</th>
                <th>{{ __('Dimensions / CBM') }}</th>
                <th>{{ __('Hazmat') }}</th>
            </tr>
        </x-slot:head>

        @foreach ($booking->items as $item)
            <tr>
                <td data-label="{{ __('Item') }}" class="min-w-0">
                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-[#7C8494] mb-0.5">{{ __('Item') }}</span>
                    <div class="font-semibold text-[#F3F4F6] break-words">{{ $item->item_name }}</div>
                    <div class="mt-0.5 font-mono text-[11px] text-[#A1A7B3]">{{ __(str_replace('_', ' ', (string) $item->package_type)) }}</div>
                </td>
                <td data-label="{{ __('Qty') }}" class="font-mono tabular-nums whitespace-nowrap">
                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-[#7C8494] mb-0.5">{{ __('Qty') }}</span>
                    {{ $item->quantity }}
                </td>
                <td data-label="{{ __('Weight') }}" class="font-mono tabular-nums whitespace-nowrap">
                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-[#7C8494] mb-0.5">{{ __('Weight') }}</span>
                    {{ number_format((float) $item->weight_kg, 2) }} kg
                </td>
                <td data-label="{{ __('Dimensions / CBM') }}" class="font-mono tabular-nums text-xs">
                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-[#7C8494] mb-0.5">{{ __('Dimensions / CBM') }}</span>
                    <div class="whitespace-nowrap text-[#F3F4F6]">{{ $item->length_cm }} &times; {{ $item->width_cm }} &times; {{ $item->height_cm }} cm</div>
                    <div class="text-[11px] text-[#A1A7B3]">{{ number_format((float) $item->volume_cbm, 4) }} cbm</div>
                </td>
                <td data-label="{{ __('Hazmat') }}">
                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-[#7C8494] mb-0.5">{{ __('Hazmat') }}</span>
                    @if ($item->is_dangerous_good)
                        <x-ui.badge tone="crimson" size="xs">{{ __('HAZMAT') }}</x-ui.badge>
                    @else
                        <span class="text-[#7C8494]">-</span>
                    @endif
                </td>
            </tr>
        @endforeach
    </x-ui.table>
</x-ui.card>
