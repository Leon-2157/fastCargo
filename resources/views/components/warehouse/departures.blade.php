@props(['departures'])
@inject('directory', 'App\Modules\Shared\Services\CountryDirectoryService')

<x-ui.card title="Upcoming Departures & Cut-Off" :telemetry-code="null" class="pointer-events-auto">
    <ul class="grid gap-3 sm:grid-cols-2">
        @forelse ($departures as ['manifest' => $voyage, 'load' => $load])
            <li class="rounded-lg border border-border-subtle bg-surface-0/70 p-3">
                <p class="font-semibold text-ink-primary">{{ $directory->formatHubLabel($voyage->originPort) }} → {{ $directory->formatHubLabel($voyage->destinationPort) }} · {{ $voyage->voyage_number }}</p>
                <dl class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1 text-xs text-ink-secondary">
                    <dt>Cut-off</dt><dd>{{ $voyage->cut_off_at?->format('d M, H:i') ?? 'Unscheduled' }}</dd>
                    <dt>ETD</dt><dd>{{ ($voyage->scheduled_etd ?? $voyage->departure_eta)->format('d M, H:i') }}</dd>
                    <dt>ETA</dt><dd>{{ ($voyage->scheduled_eta ?? $voyage->arrival_eta)?->format('d M, H:i') ?? '—' }}</dd>
                    <dt>Remaining capacity</dt><dd>{{ number_format(max(0, $voyage->max_weight_kg - $load['kg']), 1) }} kg / {{ number_format(max(0, $voyage->max_volume_cbm - $load['cbm']), 2) }} cbm</dd>
                </dl>
            </li>
        @empty
            <li class="text-sm text-ink-secondary">No upcoming departures for this selection.</li>
        @endforelse
    </ul>
</x-ui.card>
