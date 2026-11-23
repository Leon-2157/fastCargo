@props(['booking'])

@php($storage = app(\App\Modules\Shared\Services\HubDemurrageCalculator::class)->forBooking($booking))
@if ($storage && $storage['overdue_days'])
    <x-ui.badge tone="amber">Overdue +{{ $storage['overdue_days'] }} Days &mdash; Est. Demurrage Rp {{ number_format($storage['amount_idr'], 0, ',', '.') }}</x-ui.badge>
@elseif ($storage)
    <x-ui.badge tone="cyan">Day {{ $storage['day'] }}/{{ $storage['free_days'] }} Free Storage</x-ui.badge>
@endif
