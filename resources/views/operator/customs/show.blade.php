@extends('layouts.dashboard', ['role' => 'operator'])

@section('title', __('Document review').' · '.$booking->tracking_number)

@section('content')
    <div class="space-y-4">
        <x-ui.button :href="route('operator.bookings.customs.index')" variant="secondary">{{ __('Pre-payment document review') }}</x-ui.button>
        <x-customs.documents :booking="$booking" operator />
    </div>
@endsection
