@php
    $customsLegs = $booking->shipmentLegs->filter(fn ($leg) =>
        ($leg->from_hub_id === $profile?->assigned_hub_id || $leg->to_hub_id === $profile?->assigned_hub_id)
        && !in_array($leg->status, ['COMPLETED', 'CANCELLED', 'FAILED'], true)
    );
@endphp

@if ($customsLegs->isNotEmpty())
    <x-ui.card title="Customs Clearance" class="fc-spacex-frame">
        @foreach ($customsLegs as $leg)
            <form method="POST" action="{{ route('operator.legs.customs.update', $leg) }}" class="grid gap-3 border-b border-border-subtle py-4 last:border-0">
                @csrf
                @method('PUT')
                <p class="text-sm text-ink-primary">{{ $leg->from_hub_id }} → {{ $leg->to_hub_id }} · {{ str_replace('_', ' ', $leg->customs_status) }}</p>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="grid gap-1 text-sm">Customs reference
                        <input name="customs_reference" maxlength="100" class="fc-input" value="{{ old('customs_reference', $leg->customs_reference) }}">
                    </label>
                    <label class="grid gap-1 text-sm">Customs notes
                        <textarea name="customs_notes" maxlength="3000" class="fc-input">{{ old('customs_notes', $leg->customs_notes) }}</textarea>
                    </label>
                </div>
                <div class="flex flex-wrap gap-2">
                    <x-ui.button type="submit" name="customs_status" value="CUSTOMS_HOLD" variant="danger">Flag Customs Hold</x-ui.button>
                    <x-ui.button type="submit" name="customs_status" value="GREEN_CLEARED">Mark Customs Cleared</x-ui.button>
                </div>
            </form>
        @endforeach
        @error('customs_notes')<p class="text-sm text-crimson-glow">{{ $message }}</p>@enderror
        @error('customs_status')<p class="text-sm text-crimson-glow">{{ $message }}</p>@enderror
    </x-ui.card>
@endif
