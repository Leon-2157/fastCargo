@props(['booking'])

@if ($booking->delivery_slot_preference)
    <x-ui.card title="Recipient Delivery Preference" :telemetry-code="null">
        <p class="text-sm text-cyan-glow">{{ \App\Modules\Shared\Services\DeliveryPreferenceService::OPTIONS[$booking->delivery_slot_preference] ?? $booking->delivery_slot_preference }}</p>
        @if ($booking->delivery_slot_notes)
            <p class="mt-2 break-words text-sm text-ink-secondary">{{ $booking->delivery_slot_notes }}</p>
        @endif
    </x-ui.card>
@endif
