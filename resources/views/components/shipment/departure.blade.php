@php
    $departure = $booking->departureSummary();
    $viewerZone = app(\App\Modules\Shared\Services\UserTimezoneService::class)->resolve(auth($role ?? 'customer')->user());
    $scheduleLabel = match (true) {
        $departure['local_only'] => __('Local delivery within one hub'),
        isset($departure['actual_departure_at']), in_array($booking->cargo_status, ['DELIVERED', 'FAILED', 'CANCELLED'], true) => __('Unavailable'),
        default => __('Schedule not available'),
    };
@endphp
<dt class="text-xs text-ink-muted">{{ __('Scheduled departure from origin hub') }}</dt>
<dd>{{ $departure['expected_departure_at']?->copy()->tz($viewerZone)->format('d M Y, H:i T') ?? $scheduleLabel }}</dd>
@if ($departure['actual_departure_at'])
    <dt class="text-xs text-ink-muted">{{ __('Actual departure from origin hub') }}</dt>
    <dd>{{ $departure['actual_departure_at']->copy()->tz($viewerZone)->format('d M Y, H:i T') }}</dd>
@endif
