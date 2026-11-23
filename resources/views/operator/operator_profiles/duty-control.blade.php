@if ($profile?->is_on_duty && $profile?->assigned_hub_id)
    <x-ui.button type="button" variant="secondary" size="sm" data-bs-toggle="modal" data-bs-target="#hubShiftHandoverModal">Go Off Duty</x-ui.button>
    <x-ui.modal id="hubShiftHandoverModal" title="Shift Handover" :subtitle="$profile->assigned_hub_id">
        <form method="POST" action="{{ route('operator.profile.duty') }}" class="grid gap-4">
            @csrf
            <input type="hidden" name="duty_target" value="off">
            <dl class="grid grid-cols-3 gap-2 text-sm">
                @foreach (['pending_legs_count' => 'Pending legs', 'open_manifests_count' => 'Open manifests', 'customs_hold_count' => 'Customs holds'] as $key => $label)
                    <div class="rounded-lg border border-border-subtle px-2 py-3">
                        <dt class="text-xs text-ink-secondary">{{ $label }}</dt>
                        <dd class="mt-1 font-mono text-cyan-glow">{{ $dutyMetrics[$key] }}</dd>
                    </div>
                @endforeach
            </dl>
            <label class="grid gap-1 text-sm">Handover notes
                <textarea name="handover_notes" class="fc-input" maxlength="3000" rows="4"></textarea>
            </label>
            <x-ui.button type="submit" variant="danger">Confirm Off Duty</x-ui.button>
        </form>
    </x-ui.modal>
@else
    <form method="POST" action="{{ route('operator.profile.duty') }}">
        @csrf
        <input type="hidden" name="duty_target" value="{{ $profile?->is_on_duty ? 'off' : 'on' }}">
        <x-ui.button type="submit" variant="secondary" size="sm">{{ $profile?->is_on_duty ? 'Go Off Duty' : 'Go On Duty' }}</x-ui.button>
    </form>
@endif
