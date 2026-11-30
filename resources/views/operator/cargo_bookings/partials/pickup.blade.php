@php($pickupState = $booking->pickupState())
@if ($pickupState && app(\App\Modules\Shared\Services\ShipmentPickup::class)->canInspect($booking, auth('operator')->user()))
    <x-ui.card :title="__('pickup.title')" icon="box" padding="p-4">
        @if ($pickupState === 'PICKED_UP')
            <p>{{ __('pickup.picked_up_at', ['time' => app(\App\Modules\Shared\Services\UserTimezoneService::class)->format($booking->actual_pickup_at)]) }}</p>
        @elseif ($pickupState === 'READY_FOR_PICKUP')
            <p class="font-semibold">{{ __('pickup.ready') }}</p>
            @if ($isPaidShipment && ! $hubOperationalHalted)
                <div class="mt-3 flex flex-col gap-3">
                    <form method="POST" action="{{ route('operator.bookings.pickup', $booking->id) }}">
                        @csrf
                        <input type="hidden" name="pickup_cycle" value="{{ $booking->pickup_cycle }}">
                        <input type="hidden" name="outcome" value="accepted">
                        <x-ui.button class="min-h-[44px]" type="submit" variant="primary">{{ __('pickup.accept') }}</x-ui.button>
                    </form>

                    <form class="space-y-2" method="POST" action="{{ route('operator.bookings.pickup', $booking->id) }}">
                        @csrf
                        <input type="hidden" name="pickup_cycle" value="{{ $booking->pickup_cycle }}">
                        <input type="hidden" name="outcome" value="rejected">
                        <label class="block" for="packing-rejection-reason">{{ __('pickup.reason') }}</label>
                        <textarea class="fc-input w-full" id="packing-rejection-reason" name="reason" maxlength="500" required>{{ old('reason') }}</textarea>
                        <x-ui.button class="min-h-[44px]" type="submit" variant="danger">{{ __('pickup.reject') }}</x-ui.button>
                    </form>
                </div>
            @else
                <p>{{ __('pickup.processing_blocked') }}</p>
            @endif
        @else
            <p class="font-semibold">{{ __('pickup.preparation') }}</p>
            @if ($booking->packing_rejection_reason)
                <p class="break-words">{{ $booking->packing_rejection_reason }}</p>
            @endif
        @endif
    </x-ui.card>
@endif
