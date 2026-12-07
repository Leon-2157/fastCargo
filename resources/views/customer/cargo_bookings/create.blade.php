@extends('layouts.dashboard')

@section('title', __('New Cargo Consignment'))
@section('align-dashboard-content', '1')
@section('cockpit-viewport', 'lg:h-dvh lg:overflow-hidden')

@section('content')
<div class="flex min-h-0 flex-1 flex-col gap-3 min-w-0">
    <div class="shrink-0">
        <x-layout.page-header :title="__('New Cross-Border Consignment')">
            <x-slot:breadcrumbs>
                <a href="{{ route('customer.bookings.index') }}" class="inline-flex min-h-[36px] sm:min-h-0 items-center font-medium text-[#1D4ED8] hover:underline">{{ __('nav.my_bookings') }}</a>
                <span aria-hidden="true" class="text-slate-400">/</span>
                <span aria-current="page" class="font-medium text-slate-900">{{ __('New Consignment') }}</span>
            </x-slot:breadcrumbs>
        </x-layout.page-header>
    </div>

    <div class="flex min-h-0 flex-1 flex-col min-w-0">
        @livewire('booking-wizard')
    </div>
</div>
@endsection
