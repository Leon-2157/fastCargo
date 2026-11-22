{{-- Milestone Event History --}}
<x-ui.card title="Milestone Event History" icon="radar">
    @if ($booking->trackingEvents->isEmpty())
        <p class="text-sm text-ink-muted">No operational tracking milestones recorded yet.</p>
    @else
        <ul class="divide-y divide-border-subtle">
            @foreach ($booking->trackingEvents as $event)
                <li class="flex flex-col sm:flex-row sm:items-start justify-between gap-3 py-3 first:pt-0 last:pb-0">
                    <div class="flex items-start gap-3 min-w-0">
                        <span class="mt-0.5 inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full border border-cyan-glow/35 bg-cyan-glow/12 text-cyan-glow">
                            <x-icon name="check" :size="14" />
                        </span>
                        <div class="min-w-0">
                            <h4 class="text-sm font-semibold text-ink-primary">{{ $event->event_name }}</h4>
                            <div class="mt-1 flex flex-wrap items-center gap-2 text-xs text-ink-muted">
                                <span>Status:</span>
                                <x-ui.badge :status="$event->current_status" size="xs" />
                                @if ($event->latitude && $event->longitude)
                                    <span class="font-mono tabular-nums">
                                        &bull; GPS: {{ number_format($event->latitude, 4) }}, {{ number_format($event->longitude, 4) }}
                                    </span>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="sm:text-right font-mono text-xs text-ink-muted shrink-0 tabular-nums">
                        <div>{{ \Carbon\Carbon::parse($event->event_timestamp)->format('d M Y') }}</div>
                        <div>{{ \Carbon\Carbon::parse($event->event_timestamp)->format('H:i T') }}</div>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</x-ui.card>

{{-- Consignment Packing List --}}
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
