@extends('layouts.dashboard')

@section('title', __('Shipment report'))

@section('content')
  <div class="w-full min-w-0 space-y-4">
    <x-ui.card :title="__('Shipment report')">
      <p class="mb-3 text-sm text-ink-muted">{{ __('eta_check.kpi_basis') }}</p>
      <dl class="grid grid-cols-2 gap-4 sm:grid-cols-4 xl:grid-cols-7" data-shipment-kpis>
        @foreach ($kpis as $label => $value)
          <div><dt class="text-xs text-ink-muted">{{ __($label) }}</dt><dd class="text-lg font-semibold tabular-nums">{{ $value }}</dd></div>
        @endforeach
      </dl>
      <div class="mt-4 grid gap-4 border-t border-current/10 pt-4 sm:grid-cols-2">
        <div>
          <h2 class="text-sm font-semibold">{{ __('By status') }}</h2>
          @foreach ($byStatus as $status => $count)
            <div class="flex justify-between gap-3 text-sm"><span>{{ __(str_replace('_', ' ', $status)) }}</span><span>{{ $count }}</span></div>
          @endforeach
        </div>
        <div>
          <h2 class="text-sm font-semibold">{{ __('By carrier') }}</h2>
          @foreach ($byCarrier as $carrier)
            <div class="flex justify-between gap-3 text-sm"><span>{{ $carrier->name ?? __('Unassigned') }}</span><span>{{ $carrier->total }}</span></div>
          @endforeach
        </div>
      </div>
    </x-ui.card>

    <x-ui.card :title="__('Shipments')">
      <form method="GET" class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach (['tracking_number' => __('Tracking number'), 'status' => __('Status'), 'date_from' => __('From date'), 'date_to' => __('Through date')] as $field => $label)
          <label class="grid gap-1 text-sm">
            {{ $label }}
            <input class="rounded-lg border border-slate-400/30 bg-transparent p-2" name="{{ $field }}"
              type="{{ str_starts_with($field, 'date_') ? 'date' : 'text' }}" value="{{ request($field) }}">
          </label>
        @endforeach
        @foreach (['carrier_id' => [__('Carrier'), $carriers], 'origin' => [__('Origin'), $ports], 'destination' => [__('Destination'), $ports], 'delayed' => [__('Delay'), [1 => __('Delayed'), 0 => __('On time')]], 'sort' => [__('Sort'), ['newest' => __('Newest'), 'oldest' => __('Oldest'), 'tracking_number' => __('Tracking number'), 'eta' => __('Arrival estimate')]]] as $field => [$label, $options])
          <label class="grid gap-1 text-sm">
            {{ $label }}
            <select class="rounded-lg border border-slate-400/30 bg-slate-900 p-2 text-slate-100" name="{{ $field }}">
              <option value="">{{ $field === 'sort' ? __('Newest') : __('All') }}</option>
              @foreach ($options as $key => $option)
                <option value="{{ $key }}" @selected((string) request($field) === (string) $key)>{{ $option }}</option>
              @endforeach
            </select>
          </label>
        @endforeach
        <div><x-ui.button type="submit">{{ __('Apply filters') }}</x-ui.button></div>
      </form>
      @if ($errors->any())
        <p role="alert" class="mb-3 text-sm text-red-400">{{ $errors->first() }}</p>
      @endif
      <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
          <thead><tr>
            @foreach (['Tracking number', 'Status', 'Carrier', 'Origin', 'Destination', 'Arrival estimate'] as $label)
              <th scope="col" class="p-2">{{ __($label) }}</th>
            @endforeach
          </tr></thead>
          <tbody>
            @forelse ($bookings as $booking)
              <tr class="border-t border-current/10">
                <td class="p-2"><a class="underline" href="{{ route('admin.shipments.show', $booking->id) }}">{{ $booking->tracking_number }}</a></td>
                <td class="p-2">{{ __(str_replace('_', ' ', $booking->cargo_status)) }}</td>
                <td class="p-2">{{ $carriers->get($booking->carrier_id) ?? __('Unassigned') }}</td>
                <td class="p-2">{{ $booking->originHub?->id ?? $booking->route?->origin_port_id }}</td>
                <td class="p-2">{{ $booking->destinationHub?->id ?? $booking->route?->destination_port_id }}</td>
                <td class="p-2">{{ $booking->current_eta_at?->format('d M Y H:i T') ?? __('Awaiting ETA confirmation') }}</td>
              </tr>
            @empty
              <tr><td colspan="6" class="p-3">{{ __('No shipments match these filters.') }}</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
      <div class="mt-3">{{ $bookings->links() }}</div>
    </x-ui.card>
  </div>
@endsection
