@extends('layouts.dashboard')

@section('title', __('dashboard.title'))
@section('hide-footer', '1')
@section('align-dashboard-content', '1')
@section('cockpit-viewport', 'lg:h-dvh lg:overflow-hidden')

@section('content')
    <div data-customer-cockpit class="grid min-w-0 min-h-0 flex-1 grid-cols-1 gap-4 lg:h-[calc(100dvh-5.5rem)] lg:grid-cols-2 lg:grid-rows-2 lg:overflow-hidden">
        <x-cockpit-map :minimal="true" map-id="customerCockpitMap" :title="__('dashboard.map')"
            :payload="$mapPayload" :refresh-url="route('customer.dashboard.map', [], false)"
            height-class="h-full! min-h-[20rem]! lg:min-h-0!" />
        @include('customer.dashboard.partials.kpi-and-traffic')
        @include('customer.dashboard.partials.consignment-deck')
        @include('customer.dashboard.partials.ops-and-feed')
    </div>
@endsection
