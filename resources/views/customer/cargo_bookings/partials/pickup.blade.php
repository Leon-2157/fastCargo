@php
    $pickupState = $booking->pickupState();
    $bookedAt = $booking->trackingEvents->first()?->event_timestamp;
@endphp
@if ($pickupState)
    <x-ui.card :title="__('pickup.title')" icon="box" padding="p-4">
        <dl class="mb-3 flex flex-wrap gap-x-6 gap-y-2 text-sm">
            @if ($booking->created_at)
                <div>
                    <dt class="text-ink-muted">{{ __('pickup.created') }}</dt>
                    <dd>{{ $tz->format($booking->created_at, $customerViewer) }}</dd>
                </div>
            @endif
            @if ($bookedAt)
                <div>
                    <dt class="text-ink-muted">{{ __('pickup.booked') }}</dt>
                    <dd>{{ $tz->format($bookedAt, $customerViewer) }}</dd>
                </div>
            @endif
        </dl>

        @if ($pickupState === 'PICKED_UP')
            <p>{{ __('pickup.picked_up_at', ['time' => app(\App\Modules\Shared\Services\UserTimezoneService::class)->format($booking->actual_pickup_at)]) }}</p>
        @elseif ($pickupState === 'READY_FOR_PICKUP')
            <p class="font-semibold">{{ __('pickup.ready') }}</p>
            <p>{{ __('pickup.ready_at', ['time' => app(\App\Modules\Shared\Services\UserTimezoneService::class)->format($booking->ready_for_pickup_at)]) }}</p>
        @else
            <p class="font-semibold">{{ __('pickup.preparation') }}</p>
            @if ($booking->packing_rejection_reason)
                <x-ui.alert type="warning" :dismissible="false">
                    <strong>{{ __('pickup.rejected') }}</strong>
                    <p class="break-words">{{ $booking->packing_rejection_reason }}</p>
                </x-ui.alert>
            @endif
            <p class="mb-3">{{ __('pickup.customer_help') }}</p>
            <form method="POST" action="{{ route('customer.bookings.ready-for-pickup', $booking->id) }}">
                @csrf
                <input type="hidden" name="pickup_cycle" value="{{ (int) $booking->pickup_cycle }}">
                <x-ui.button type="submit" variant="primary">{{ __('pickup.mark_ready') }}</x-ui.button>
            </form>
        @endif
    </x-ui.card>
@endif
