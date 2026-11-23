<x-ui.card title="Capacity" :telemetry-code="null">
    <div class="space-y-3">
        @foreach (['kg' => ['Weight', $manifest->max_weight_kg], 'cbm' => ['Volume', $manifest->max_volume_cbm]] as $unit => [$label, $limit])
            @php($percent = $limit > 0 ? round($manifestLoad[$unit] / $limit * 100) : 0)
            <div>
                <p class="mb-1 flex flex-wrap justify-between gap-1 text-xs text-ink-secondary">
                    <span>{{ $label }}</span>
                    <span class="font-mono">{{ number_format($manifestLoad[$unit], 2) }} / {{ number_format($limit, 2) }} {{ $unit }} ({{ $percent }}%)</span>
                </p>
                <div role="meter" aria-label="{{ $label }} capacity" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ min(100, $percent) }}" class="grid grid-cols-10 gap-1">
                    @for ($segment = 0; $segment < 10; $segment++)
                        <span class="h-2 rounded-sm {{ $percent > $segment * 10 ? ($percent >= 100 ? 'bg-amber-glow' : 'bg-cyan-glow') : 'bg-surface-2' }}"></span>
                    @endfor
                </div>
            </div>
        @endforeach
        <p class="text-xs text-ink-secondary">{{ str_replace('_', ' ', $manifest->segregation_type) }}</p>
    </div>
</x-ui.card>
