@php
    $reports = $completedLegReports ?? collect();
    $targetRoute = $detailRouteName ?? 'operator.bookings.show';
@endphp

<x-ui.card
    :title="'Automated Leg Completion Reports (' . $reports->count() . ')'"
    subtitle="Auto-logged each time a multi-leg segment completes its live transit."
    icon="clipboard"
    padding="p-0"
    class="bg-surface-1/85 backdrop-blur-xl"
>
    <x-ui.table dense card-mobile>
        <x-slot:head>
            <tr>
                <th>Waybill &amp; Leg</th>
                <th>Segment &amp; Mode</th>
                <th>Assigned Operator</th>
                <th>Completed At</th>
            </tr>
        </x-slot:head>

        @forelse ($reports as $reportLeg)
            @php
                $booking = $reportLeg->cargoBooking;
                $opName = $reportLeg->assignedOperator?->user?->name ?? 'Country Fallback';
                $opIsHub = $reportLeg->assignedOperator?->isHubOperator() ?? false;
            @endphp
            <tr>
                <td class="min-w-0">
                    @if ($booking)
                        <a
                            href="{{ route($targetRoute, $booking->id) }}"
                            class="inline-flex min-h-[44px] items-center font-mono font-semibold text-cyan-glow hover:underline tabular-nums focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow rounded"
                        >
                            {{ $booking->tracking_number }}
                        </a>
                    @else
                        <span class="font-mono font-semibold text-ink-muted">-</span>
                    @endif
                    <div class="text-xs text-ink-muted tabular-nums">
                        Leg #{{ $reportLeg->sequence_order }} &middot; {{ str_replace('_', ' ', $reportLeg->leg_type) }}
                    </div>
                </td>

                <td class="min-w-0">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="font-mono text-xs font-semibold text-ink-primary">
                            {{ $reportLeg->from_hub_id ?? 'PIN' }} &rarr; {{ $reportLeg->to_hub_id ?? 'PIN' }}
                        </span>
                        <x-ui.badge tone="cyan" size="xs">{{ $reportLeg->transport_mode }}</x-ui.badge>
                    </div>
                </td>

                <td class="min-w-0">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="text-xs font-semibold text-ink-primary">{{ $opName }}</span>
                        <x-ui.badge :tone="$opIsHub ? 'emerald' : 'amber'" size="xs">
                            {{ $opIsHub ? 'PJH Hub' : 'Country Desk' }}
                        </x-ui.badge>
                    </div>
                </td>

                <td class="font-mono text-xs text-ink-muted tabular-nums whitespace-nowrap">
                    {{ $reportLeg->handed_over_at?->format('d M Y H:i:s') ?? '-' }}
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="4" class="py-6">
                    <x-ui.empty-state
                        icon="clipboard"
                        title="No completed route reports yet"
                        description="Leg handover completions will appear here automatically."
                    />
                </td>
            </tr>
        @endforelse
    </x-ui.table>
</x-ui.card>
