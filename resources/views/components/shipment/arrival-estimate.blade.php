@php
  $arrival = \App\Modules\Shared\Services\ShipmentEta::summary($booking);
  $zone = app(\App\Modules\Shared\Services\UserTimezoneService::class)->resolve(auth($role ?? 'customer')->user());
  $formatEta = fn ($time) => $time?->tz($zone)->format('d M Y, H:i T');
  $minutes = (int) ceil(($arrival['delay_seconds'] ?? 0) / 60);
@endphp
<x-ui.card :heading-level="2" :title="__('Arrival estimate')" class="shrink-0" padding="p-3.5">
  <dl class="grid gap-3 text-sm sm:grid-cols-3" data-arrival-estimate>
    <div>@include('components.shipment.departure')</div>
    <div>
      <dt class="text-xs text-ink-muted">{{ __('Original arrival') }}</dt>
      <dd class="font-semibold">{{ $formatEta($arrival['original_eta_at']) ?? __('Unavailable') }}</dd>
    </div>
    <div>
      <dt class="text-xs text-ink-muted">{{ __('Latest arrival estimate') }}</dt>
      <dd class="font-semibold">{{ $formatEta($arrival['current_eta_at']) ?? __('Awaiting ETA confirmation') }}</dd>
    </div>
    @if ($booking->epod?->confirmed_at)
      <div>
        <dt class="text-xs text-ink-muted">{{ __('Actual arrival') }}</dt>
        <dd class="font-semibold">{{ $formatEta($booking->epod->confirmed_at) }}</dd>
      </div>
    @endif
    <div>
      <dt class="text-xs text-ink-muted">{{ __('Delay') }}</dt>
      <dd class="font-semibold">
        @if ($arrival['delayed'] === null)
          {{ __('Unknown') }}
        @elseif ($arrival['delayed'])
          {{ __(':hours h :minutes min', ['hours' => intdiv($minutes, 60), 'minutes' => $minutes % 60]) }}
          <span class="ml-1 text-xs">{{ __($arrival['delay_severity']) }}</span>
        @else
          {{ __('On time') }}
        @endif
      </dd>
    </div>
  </dl>
  @if ($arrival['eta_reason'])
    <p class="mt-2 text-xs text-ink-muted">{{ __($arrival['eta_reason']) }}</p>
  @endif
</x-ui.card>
