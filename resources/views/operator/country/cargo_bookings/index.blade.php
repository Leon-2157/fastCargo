@extends('layouts.dashboard')

@section('title', 'Paid Country Shipments')

@section('content')
@php
  $activeStatus = request('status');
  $isAllActive = !$activeStatus || $activeStatus === 'ALL';
@endphp

<div class="space-y-5 min-w-0">
  <x-layout.page-header
    title="Paid Shipments Involving {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }}"
    subtitle="Only paid & settled consignments appear here. Unpaid checkouts are automatically excluded."
    :badge="$bookings->total() . ' Settled'"
    badge-tone="cyan"
  >
    <x-slot:actions>
      <x-ui.button :href="route('operator.country.dashboard')" variant="secondary" size="sm" icon="dashboard">
        Country Overview
      </x-ui.button>
      <x-ui.button :href="route('operator.country.fallback.index')" variant="primary" size="sm" icon="clipboard">
        Fallback Queue
      </x-ui.button>
    </x-slot:actions>
  </x-layout.page-header>

  <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 min-w-0">
    <x-ui.kpi
      label="Total Paid"
      :value="$stats['all']"
      icon="box"
      tone="cyan"
      :href="route('operator.country.bookings.index')"
      class="{{ $isAllActive ? 'ring-1 ring-cyan-glow/60 border-cyan-glow/50 bg-surface-2/85' : '' }}"
    />
    <x-ui.kpi
      label="Ready / Booked"
      :value="$stats['booked']"
      icon="clipboard"
      tone="indigo"
      :href="route('operator.country.bookings.index', ['status' => 'BOOKED'])"
      class="{{ $activeStatus === 'BOOKED' ? 'ring-1 ring-indigo-glow/60 border-indigo-glow/50 bg-surface-2/85' : '' }}"
    />
    <x-ui.kpi
      label="In Transit"
      :value="$stats['in_transit']"
      icon="ship"
      tone="amber"
      :href="route('operator.country.bookings.index', ['status' => 'IN_TRANSIT'])"
      class="{{ $activeStatus === 'IN_TRANSIT' ? 'ring-1 ring-amber-glow/60 border-amber-glow/50 bg-surface-2/85' : '' }}"
    />
    <x-ui.kpi
      label="Delivered"
      :value="$stats['delivered']"
      icon="check"
      tone="emerald"
      :href="route('operator.country.bookings.index', ['status' => 'DELIVERED'])"
      class="{{ $activeStatus === 'DELIVERED' ? 'ring-1 ring-emerald-glow/60 border-emerald-glow/50 bg-surface-2/85' : '' }}"
    />
  </div>

  <x-ui.card title="Settled Multi-Leg Consignments ({{ $bookings->total() }})" icon="route" padding="p-4 sm:p-5">
    <x-slot:actions>
      <form method="GET" action="{{ route('operator.country.bookings.index') }}" class="flex items-center gap-2 w-full sm:max-w-xs">
        @if($activeStatus && $activeStatus !== 'ALL')
          <input type="hidden" name="status" value="{{ $activeStatus }}">
        @endif
        <label for="countryBookingSearch" class="sr-only">Search waybill number</label>
        <input
          id="countryBookingSearch"
          type="text"
          name="search"
          value="{{ request('search') }}"
          class="fc-input min-h-[44px] font-mono text-xs"
          placeholder="Search waybill #..."
        >
        <x-ui.button type="submit" variant="secondary" size="sm" icon="search" aria-label="Search bookings" />
      </form>
    </x-slot:actions>

    @if($bookings->isEmpty())
      <x-ui.empty-state
        icon="box"
        title="No paid shipments found"
        description="No paid shipments found for {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }} matching the active filter."
      />
    @else
      <x-ui.table :card-mobile="true">
        <x-slot:head>
          <tr>
            <th>Waybill &amp; Shipper</th>
            <th>Corridor &amp; Legs</th>
            <th>Payment &amp; Cargo Status</th>
            <th class="text-right">Action</th>
          </tr>
        </x-slot:head>

        @foreach($bookings as $booking)
          @php
            $originId = $booking->originHub?->id ?? $booking->route?->originPort?->id ?? '-';
            $destId = $booking->destinationHub?->id ?? $booking->route?->destinationPort?->id ?? '-';
            $readyActions = $actionableCounts[$booking->id] ?? 0;
            $countryInvStatus = $booking->invoices->first()?->payment_status ?? 'PAID_SETTLED';
            $countryInvTone = match ($countryInvStatus) {
              'PAID_SETTLED' => 'emerald',
              'REFUNDED' => 'cyan',
              'PARTIALLY_REFUNDED' => 'indigo',
              'CANCELLED' => 'crimson',
              default => 'amber',
            };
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
                {{ $booking->shipper?->name ?? 'Shipper' }} &middot; {{ $booking->service_tier ?: 'REGULAR' }}
              </div>
            </td>
            <td class="min-w-0">
              <div class="flex flex-wrap items-center gap-1.5 font-mono text-xs font-semibold text-ink-primary">
                <span>{{ $originId }}</span>
                <span class="text-cyan-glow">&rarr;</span>
                <span>{{ $destId }}</span>
              </div>
              <div class="font-mono tabular-nums text-xs text-ink-muted">
                {{ $booking->shipmentLegs->count() }} legs &middot; {{ number_format((float) $booking->total_weight_kg, 1) }} kg
              </div>
            </td>
            <td>
              <div class="flex flex-wrap items-center gap-1.5">
                <x-ui.badge :tone="$countryInvTone" size="xs">{{ $countryInvStatus }}</x-ui.badge>
                <x-ui.badge :status="$booking->cargo_status" size="xs" dot>{{ $booking->cargo_status }}</x-ui.badge>
                @if($readyActions > 0)
                  <x-ui.badge tone="amber" size="xs">{{ $readyActions }} {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }} Leg Action</x-ui.badge>
                @endif
              </div>
            </td>
            <td class="text-right">
              <x-ui.button :href="route('operator.country.bookings.show', $booking->id)" variant="primary" size="sm" icon="route">
                Manage &amp; Dispatch
              </x-ui.button>
            </td>
          </tr>
        @endforeach

        @if($bookings->hasPages())
          <x-slot:pagination>
            {{ $bookings->links() }}
          </x-slot:pagination>
        @endif
      </x-ui.table>
    @endif
  </x-ui.card>
</div>
@endsection
