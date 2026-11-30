@props(['booking', 'editable' => false])

@php
    $tz = app(\App\Modules\Shared\Services\UserTimezoneService::class);
    $viewer = auth('customer')->user() ?? auth('operator')->user() ?? auth('admin')->user();
    $slots = \App\Modules\Shared\Services\DeliveryPreferenceService::OPTIONS;
    $isPaid = $booking->invoices->contains('payment_status', \App\Modules\Shared\Models\AdmInvoice::STATUS_PAID_SETTLED);
    $canSelect = $editable
        && $isPaid
        && ! $booking->isExecutionHalted()
        && $booking->cargo_status !== 'OUT_FOR_DELIVERY';
@endphp

@if ($canSelect || $booking->delivery_slot_preference)
    <x-ui.card :title="__('Recipient Delivery Preference')" icon="truck" :telemetry-code="null">
        @if ($booking->delivery_slot_preference)
            <x-slot:actions>
                <x-ui.badge tone="emerald" size="xs" dot>
                    {{ __($slots[$booking->delivery_slot_preference] ?? $booking->delivery_slot_preference) }}
                </x-ui.badge>
            </x-slot:actions>
        @endif

        @if ($canSelect)
            <form method="POST" action="{{ route('customer.bookings.delivery-preference.update', $booking) }}" class="grid gap-3 sm:grid-cols-12 items-end">
                @csrf
                @method('PUT')
                <div class="sm:col-span-5">
                    <x-ui.select name="delivery_slot_preference" :label="__('Preferred delivery slot')" :error="$errors->first('delivery_slot_preference')" required>
                        <option value="">{{ __('Choose a slot') }}</option>
                        @foreach ($slots as $value => $label)
                            <option value="{{ $value }}" @selected(old('delivery_slot_preference', $booking->delivery_slot_preference) === $value)>{{ __($label) }}</option>
                        @endforeach
                    </x-ui.select>
                </div>
                <div class="sm:col-span-5">
                    <x-ui.input name="delivery_slot_notes" :label="__('Delivery notes')" maxlength="255" :value="old('delivery_slot_notes', $booking->delivery_slot_notes)" :error="$errors->first('delivery_slot_notes')" :placeholder="__('Optional gate, floor, or contact instructions')" />
                </div>
                <div class="sm:col-span-2">
                    <x-ui.button type="submit" size="sm" class="w-full min-h-[44px]">{{ __('Save preference') }}</x-ui.button>
                </div>
            </form>
            @if ($booking->delivery_slot_confirmed_at)
                <p class="mt-2 text-xs text-ink-muted">
                    {{ __('Confirmed at :date', ['date' => $tz->format($booking->delivery_slot_confirmed_at, $viewer, 'd M Y, H:i')]) }}
                </p>
            @endif
        @else
            <p class="text-sm font-semibold text-cyan-glow">{{ __($slots[$booking->delivery_slot_preference] ?? $booking->delivery_slot_preference) }}</p>
            @if ($booking->delivery_slot_notes)
                <p class="mt-2 break-words text-sm text-ink-secondary">{{ $booking->delivery_slot_notes }}</p>
            @endif
            @if ($booking->delivery_slot_confirmed_at)
                <p class="mt-1.5 text-xs text-ink-muted">{{ __('Confirmed at :date', ['date' => $tz->format($booking->delivery_slot_confirmed_at, $viewer, 'd M Y, H:i')]) }}</p>
            @endif
        @endif
    </x-ui.card>
@endif
