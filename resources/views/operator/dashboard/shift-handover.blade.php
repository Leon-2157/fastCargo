@if ($lastHandover)
    <x-ui.card title="Previous Shift Handover" :subtitle="$lastHandover->shift_ended_at->format('d M Y, H:i')" :telemetry-code="null" class="pointer-events-auto">
        <p class="text-sm text-ink-secondary">
            {{ $lastHandover->pending_legs_count }} pending legs · {{ $lastHandover->open_manifests_count }} open manifests · {{ $lastHandover->customs_hold_count }} customs holds
        </p>
        @if ($lastHandover->handover_notes)
            <p class="mt-2 whitespace-pre-line break-words text-sm text-ink-primary">{{ $lastHandover->handover_notes }}</p>
        @endif
    </x-ui.card>
@endif
