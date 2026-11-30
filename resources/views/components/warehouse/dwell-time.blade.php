@props(['booking'])

@if (! in_array($booking->cargo_status, [\App\Modules\Shared\Models\OpsCargoBooking::STATUS_DELIVERED, \App\Modules\Shared\Models\OpsCargoBooking::STATUS_CANCELLED], true))
    @php($storage = app(\App\Modules\Shared\Services\HubDemurrageCalculator::class)->forBooking($booking))
    @if ($storage && $storage['overdue_days'])
        <x-ui.badge tone="amber">{{ __('Overdue +:days Days - Est. Demurrage Rp :amount', ['days' => $storage['overdue_days'], 'amount' => number_format($storage['amount_idr'], 0, ',', '.')]) }}</x-ui.badge>
    @elseif ($storage)
        <x-ui.badge tone="cyan">{{ __('Day :day/:free Free Storage', ['day' => $storage['day'], 'free' => $storage['free_days']]) }}</x-ui.badge>
    @endif
@endif
