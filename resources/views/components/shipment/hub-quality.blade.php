@props(['scorecard' => null])

@php
    $scorecard = $scorecard ?? collect();
@endphp

<x-ui.card :title="__('Hub Quality Scorecard')" icon="shield" padding="p-0" :telemetry-code="null" {{ $attributes }}>
    <x-ui.table dense card-mobile class="[&_.fc-table-wrap]:border-0 [&_.fc-table-wrap]:rounded-none">
        <x-slot:head>
            <tr>
                <th>{{ __('Hub') }}</th>
                <th>{{ __('Average rating') }}</th>
                <th>{{ __('On-time SLA') }}</th>
                <th>{{ __('Incident ratio') }}</th>
            </tr>
        </x-slot:head>
        @forelse ($scorecard as $hub)
            @php
                $slaPct = $hub->tracked ? (100 * $hub->on_time / $hub->tracked) : null;
                $incPct = $hub->deliveries ? (100 * $hub->incidents / $hub->deliveries) : null;
                $slaColor = $slaPct === null ? 'text-ink-muted' : ($slaPct >= 90 ? 'text-emerald-glow font-semibold' : ($slaPct >= 75 ? 'text-amber-glow font-semibold' : 'text-crimson-glow font-semibold'));
                $incColor = $incPct === null ? 'text-ink-muted' : ($incPct <= 0 ? 'text-emerald-glow font-semibold' : ($incPct <= 5 ? 'text-amber-glow font-semibold' : 'text-crimson-glow font-semibold'));
            @endphp
            <tr>
                <td data-label="{{ __('Hub') }}" class="min-w-0">
                    <span class="font-mono font-semibold text-cyan-glow">{{ $hub->id }}</span>
                    <span class="text-ink-muted mx-1">&middot;</span>
                    <span class="font-medium text-ink-primary">{{ $hub->name }}</span>
                </td>
                <td data-label="{{ __('Average rating') }}" class="font-mono tabular-nums text-ink-primary">
                    {{ $hub->ratings ? number_format($hub->score, 1) . '/5 (' . $hub->ratings . ')' : '-' }}
                </td>
                <td data-label="{{ __('On-time SLA') }}" class="font-mono tabular-nums {{ $slaColor }}">
                    {{ $slaPct !== null ? number_format($slaPct, 1) . '%' : '-' }}
                </td>
                <td data-label="{{ __('Incident ratio') }}" class="font-mono tabular-nums {{ $incColor }}">
                    {{ $incPct !== null ? number_format($incPct, 1) . '%' : '-' }}
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="4" class="py-6 text-center text-sm text-ink-secondary">
                    {{ __('No hub activity to report.') }}
                </td>
            </tr>
        @endforelse
    </x-ui.table>
</x-ui.card>
