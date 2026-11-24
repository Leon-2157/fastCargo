@extends('layouts.dashboard')

@section('title', 'Country Empty-Hub Fallback Queue')

@section('content')
<div class="space-y-5 min-w-0">
  <x-layout.page-header
    title="{{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }} Empty-Hub Fallback Queue"
    subtitle="Shipments originating at active hubs without an on-duty PJH officer, routed to your Country Desk."
    :badge="$fallbackBookings->total() . ' Assigned'"
    badge-tone="amber"
  >
    <x-slot:actions>
      <x-ui.button :href="route('operator.country.dashboard')" variant="secondary" size="sm" icon="dashboard">
        Country Overview
      </x-ui.button>
      <x-ui.button :href="route('operator.country.bookings.index')" variant="primary" size="sm" icon="box">
        Paid Bookings
      </x-ui.button>
    </x-slot:actions>
  </x-layout.page-header>

  @if($uncoveredHubs->isNotEmpty())
    <x-ui.alert
      type="warning"
      :dismissible="false"
      title="Active {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }} Hubs Currently Without On-Duty PJH ({{ $uncoveredHubs->count() }})"
    >
      <span class="font-mono text-xs">
        {{ $uncoveredHubs->map(fn ($h) => "{$h->id} ({$h->city})")->implode(', ') }}
      </span>
    </x-ui.alert>
  @endif

  @if ($errors->any())
    <x-ui.alert type="danger">{{ $errors->first() }}</x-ui.alert>
  @endif
  @if ($rerouteBooking)
    <x-operations.smart-reroute :booking="$rerouteBooking" :preview="route('operator.country.fallback.index')"
      :apply="route('operator.country.fallback.reroute', $rerouteBooking)" :recommendations="$recommendations" fallback />
  @endif

  <x-ui.card title="Assigned Fallback Shipments" icon="clipboard" padding="p-4 sm:p-5">
    @if($fallbackBookings->isEmpty())
      <x-ui.empty-state
        icon="clipboard"
        title="No fallback shipments assigned"
        description="No fallback shipments assigned to your Country Desk."
      />
    @else
      <x-ui.table :card-mobile="true">
        <x-slot:head>
          <tr>
            <th>Tracking &amp; Shipper</th>
            <th>Corridor</th>
            <th>Status &amp; Channel</th>
            <th class="text-right">Fallback Action</th>
          </tr>
        </x-slot:head>

        @foreach($fallbackBookings as $booking)
          @php
            $origId = $booking->route?->originPort?->id ?? $booking->origin_hub_id ?? '-';
            $destId = $booking->route?->destinationPort?->id ?? $booking->destination_hub_id ?? '-';
          @endphp
          <tr>
            <td class="min-w-0">
              <a
                href="{{ route('operator.country.bookings.show', $booking->id) }}"
                class="inline-flex min-h-[44px] sm:min-h-0 items-center font-mono text-sm font-bold text-cyan-glow hover:underline tabular-nums"
              >
                {{ $booking->tracking_number }}
              </a>
              <div class="text-xs text-ink-muted">
                {{ $booking->shipper?->name ?? 'Shipper' }} &middot; {{ $booking->service_tier ?? 'STANDARD' }}
              </div>
            </td>
            <td class="font-mono text-xs font-semibold text-ink-primary whitespace-nowrap">
              {{ $origId }} &rarr; {{ $destId }}
            </td>
            <td>
              <div class="flex flex-wrap items-center gap-1.5">
                <x-ui.badge status="paid" size="xs">PAID_SETTLED</x-ui.badge>
                <x-ui.badge :status="$booking->cargo_status" size="xs" dot>{{ $booking->cargo_status }}</x-ui.badge>
                @if($booking->customs_channel)
                  <x-ui.badge tone="slate" size="xs">{{ $booking->customs_channel }}</x-ui.badge>
                @endif
              </div>
            </td>
            <td class="text-right">
              <x-ui.button :href="route('operator.country.fallback.index', ['reroute_booking' => $booking->id])" variant="secondary" size="sm">Alternate Routes</x-ui.button>
              @if($booking->cargo_status === 'DRAFT')
                <form method="POST" action="{{ route('operator.country.fallback.approve', $booking->id) }}" class="inline-flex flex-col sm:flex-row items-stretch sm:items-center gap-2 w-full sm:w-auto">
                  @csrf
                  <label for="channel-{{ $booking->id }}" class="sr-only">Customs channel</label>
                  <select id="channel-{{ $booking->id }}" name="customs_channel" class="fc-select min-h-[44px] text-xs w-full sm:w-auto">
                    <option value="GREEN_CHANNEL">GREEN</option>
                    <option value="YELLOW_CHANNEL">YELLOW</option>
                    <option value="RED_CHANNEL">RED</option>
                  </select>
                  <x-ui.button type="submit" variant="emerald" size="sm" icon="check">
                    Approve
                  </x-ui.button>
                </form>
              @elseif(!in_array($booking->cargo_status, ['DELIVERED', 'CANCELLED'], true))
                <form method="POST" action="{{ route('operator.country.fallback.event', $booking->id) }}" class="inline-flex flex-col sm:flex-row items-stretch sm:items-center gap-2 w-full sm:w-auto">
                  @csrf
                  <label for="status-{{ $booking->id }}" class="sr-only">Milestone status</label>
                  <select id="status-{{ $booking->id }}" name="current_status" class="fc-select min-h-[44px] text-xs w-full sm:w-auto">
                    <option value="GATE_IN">GATE_IN</option>
                    <option value="CUSTOMS_CLEARED">CUSTOMS_CLEARED</option>
                    <option value="SAILING">SAILING</option>
                    <option value="ARRIVED">ARRIVED</option>
                    <option value="OUT_FOR_DELIVERY">OUT_FOR_DELIVERY</option>
                  </select>
                  <label for="event-{{ $booking->id }}" class="sr-only">Event description</label>
                  <input
                    id="event-{{ $booking->id }}"
                    type="text"
                    name="event_name"
                    class="fc-input min-h-[44px] text-xs w-full sm:w-48"
                    value="National Desk Milestone Update"
                    required
                  >
                  <x-ui.button type="submit" variant="primary" size="sm" icon="send">
                    Log Milestone
                  </x-ui.button>
                </form>
              @else
                <span class="text-xs text-ink-muted">Completed</span>
              @endif
            </td>
          </tr>
        @endforeach

        @if($fallbackBookings->hasPages())
          <x-slot:pagination>
            {{ $fallbackBookings->links() }}
          </x-slot:pagination>
        @endif
      </x-ui.table>
    @endif
  </x-ui.card>

  <x-ui.card title="Assigned Fallback Leg Operations ({{ $fallbackLegs->count() }})" icon="route" padding="p-4 sm:p-5">
    @if($fallbackLegs->isEmpty())
      <x-ui.empty-state
        icon="route"
        title="No active fallback leg operations"
        description="No active fallback leg operations assigned."
      />
    @else
      <x-ui.table :card-mobile="true">
        <x-slot:head>
          <tr>
            <th>Waybill &amp; Leg</th>
            <th>Segment</th>
            <th>Status</th>
            <th class="text-right">Action</th>
          </tr>
        </x-slot:head>

        @foreach($fallbackLegs as $leg)
          @php
            $isPaid = $leg->cargoBooking?->invoices?->contains('payment_status', 'PAID_SETTLED') ?? false;
          @endphp
          <tr>
            <td class="min-w-0">
              @if($leg->cargoBooking)
                <a
                  href="{{ route('operator.country.bookings.show', $leg->cargo_booking_id) }}"
                  class="inline-flex min-h-[44px] sm:min-h-0 items-center font-mono text-sm font-bold text-cyan-glow hover:underline tabular-nums"
                >
                  {{ $leg->cargoBooking->tracking_number }}
                </a>
              @else
                <span class="font-mono font-bold text-ink-muted">-</span>
              @endif
              <div class="text-xs text-ink-muted">
                Leg #{{ $leg->sequence_order }} &middot; {{ $leg->leg_type }} ({{ $leg->transport_mode }})
              </div>
            </td>
            <td class="font-mono text-xs text-ink-primary whitespace-nowrap">
              {{ $leg->from_hub_id ?? 'PIN' }} &rarr; {{ $leg->to_hub_id ?? 'PIN' }}
            </td>
            <td>
              <div class="flex flex-wrap items-center gap-1.5">
                <x-ui.badge :tone="$isPaid ? 'emerald' : 'slate'" size="xs">
                  {{ $isPaid ? 'PAID_SETTLED' : 'UNPAID' }}
                </x-ui.badge>
                <x-ui.badge :status="$leg->status" size="xs" dot>{{ $leg->status }}</x-ui.badge>
              </div>
            </td>
            <td class="text-right">
              @if(in_array($leg->status, ['PENDING', 'ASSIGNED'], true) && $isPaid)
                <form method="POST" action="{{ route('operator.country.fallback.legs.dispatch', $leg->id) }}" class="inline-block">
                  @csrf
                  <x-ui.button type="submit" variant="primary" size="sm" icon="send">Dispatch</x-ui.button>
                </form>
              @elseif(in_array($leg->status, ['IN_TRANSIT', 'ARRIVED_HUB'], true))
                <form method="POST" action="{{ route('operator.country.fallback.legs.handover', $leg->id) }}" class="inline-block">
                  @csrf
                  <x-ui.button type="submit" variant="emerald" size="sm" icon="check">Confirm Handover</x-ui.button>
                </form>
              @else
                <span class="text-xs text-ink-muted">{{ $isPaid ? $leg->status : 'Awaiting Payment' }}</span>
              @endif
            </td>
          </tr>
        @endforeach
      </x-ui.table>
    @endif
  </x-ui.card>
</div>
@endsection
