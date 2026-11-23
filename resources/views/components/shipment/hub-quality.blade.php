@props(['scorecard'])

<x-ui.card title="Hub Quality Scorecard" :telemetry-code="null">
    <x-ui.table dense card-mobile>
        <x-slot:head><tr><th>Hub</th><th>Average rating</th><th>On-time SLA</th><th>Incident ratio</th></tr></x-slot:head>
        @forelse ($scorecard as $hub)
            <tr>
                <td data-label="Hub">{{ $hub->id }} · {{ $hub->name }}</td>
                <td data-label="Average rating">{{ $hub->ratings ? number_format($hub->score, 1).'/5 ('.$hub->ratings.')' : '—' }}</td>
                <td data-label="On-time SLA">{{ $hub->tracked ? number_format(100 * $hub->on_time / $hub->tracked, 1).'%' : '—' }}</td>
                <td data-label="Incident ratio">{{ $hub->deliveries ? number_format(100 * $hub->incidents / $hub->deliveries, 1).'%' : '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="4" class="text-sm text-ink-secondary">No hub activity to report.</td></tr>
        @endforelse
    </x-ui.table>
</x-ui.card>
