@if ($booking->total_distance_km !== null)
  <p class="text-sm text-ink-primary">{{ __('booking.total_distance', ['km' => number_format((float) $booking->total_distance_km, 2)]) }}</p>
@endif
<x-ui.card title="Multi-Leg Execution Chain" icon="route" padding="p-4 sm:p-5">
  <x-slot:actions>
    <x-ui.badge tone="slate" size="xs">{{ $booking->shipmentLegs->count() }} Legs</x-ui.badge>
  </x-slot:actions>

  <x-ui.table :dense="true" :card-mobile="true">
    <x-slot:head>
      <tr>
        <th>#</th>
        <th>Leg &amp; Mode</th>
        <th>Hub Segment</th>
        <th>{{ __('booking.distance_label') }}</th>
        <th>Status</th>
        <th class="text-right">{{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }} Operation</th>
      </tr>
    </x-slot:head>

    @foreach($booking->shipmentLegs as $leg)
      <tr>
        <td class="font-mono font-bold text-ink-primary tabular-nums">{{ $leg->sequence_order }}</td>
        <td>
          <div class="text-xs font-semibold text-ink-primary">{{ $leg->leg_type }}</div>
          <x-ui.badge tone="slate" size="xs" class="mt-1 font-mono">{{ $leg->transport_mode }}</x-ui.badge>
        </td>
        <td class="font-mono text-xs text-ink-primary whitespace-nowrap">
          {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->formatHubLabel($leg->fromHub) ?: 'Pickup' }} &rarr; {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->formatHubLabel($leg->toHub) ?: 'Delivery' }}
        </td>
        <td class="tabular-nums">{{ $leg->distance_km === null ? '—' : number_format((float) $leg->distance_km, 2).' km' }}</td>
        <td>
          <x-ui.badge :status="$leg->status" size="xs" data-leg-status-id="{{ $leg->id }}">
            {{ $leg->status }}
          </x-ui.badge>
        </td>
        <td class="text-right">
          @if($canDispatchMap[$leg->id] ?? false)
            <form method="POST" action="{{ route('operator.country.bookings.legs.dispatch', $leg->id) }}" class="inline-block">
              @csrf
              <x-ui.button type="submit" variant="primary" size="sm" icon="send">
                Dispatch Leg
              </x-ui.button>
            </form>
          @elseif($canHandoverMap[$leg->id] ?? false)
            <form method="POST" action="{{ route('operator.country.bookings.legs.handover', $leg->id) }}" class="inline-block">
              @csrf
              <x-ui.button type="submit" variant="emerald" size="sm" icon="check">
                Confirm Handover
              </x-ui.button>
            </form>
          @elseif($leg->status === 'FAILED')
            <x-ui.badge tone="crimson" size="xs">Exception Halted</x-ui.badge>
          @elseif($leg->status === 'CANCELLED')
            <span class="text-xs text-ink-muted">Cancelled</span>
          @elseif($priorPendingMap[$leg->id] ?? false)
            <span class="text-xs text-ink-muted">Awaiting prior leg</span>
          @elseif($leg->status === 'COMPLETED')
            <span class="text-xs font-semibold text-[#6EE7B7]">Completed</span>
          @else
            <span class="text-xs text-ink-muted">Handled by {{ $leg->fromHub?->country_code ?? 'Partner' }} Desk</span>
          @endif
        </td>
      </tr>
    @endforeach
  </x-ui.table>
</x-ui.card>
