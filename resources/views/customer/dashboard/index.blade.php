@extends('layouts.dashboard')

@section('title', 'Customer Cargo Cockpit')
@section('hide-footer', '1')
@section('align-dashboard-content', '1')

@section('content')
  <div class="grid min-w-0 flex-1 grid-cols-1 grid-rows-[18rem_repeat(3,8rem)] gap-4 sm:grid-cols-2 sm:grid-rows-[repeat(2,minmax(18rem,1fr))]">
    <x-cockpit-map
      :minimal="true"
      map-id="customerCockpitMap"
      title="My Consignment Corridor Map"
      :payload="$mapPayload"
      :refresh-url="route('customer.dashboard.map', [], false)"
      height-class="h-full! min-h-0!"
    />

    <div class="fc-glass-panel min-w-0"></div>
    <div class="fc-glass-panel min-w-0"></div>
    <div class="fc-glass-panel min-w-0"></div>
  </div>
@endsection
