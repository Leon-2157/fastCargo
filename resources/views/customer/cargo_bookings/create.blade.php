@extends('layouts.dashboard')

@section('title', 'New Cargo Consignment')

@section('content')
<div class="space-y-5 min-w-0">
    <x-layout.page-header
        title="New Cross-Border Consignment"
        subtitle="Pin pickup and delivery locations on the 3D ASEAN globe, classify cargo, and settle escrow via QRIS."
        badge="3D Globe Planner"
        badge-tone="cyan"
    >
        <x-slot:breadcrumbs>
            <a href="{{ route('customer.bookings.index') }}" class="inline-flex min-h-[44px] sm:min-h-0 items-center hover:text-cyan-glow transition">My Cargo Bookings</a>
            <span aria-hidden="true">/</span>
            <span class="text-ink-primary">New Consignment</span>
        </x-slot:breadcrumbs>

        <x-slot:actions>
            <x-ui.button :href="route('customer.bookings.index')" variant="secondary" size="sm">
                <i class="fas fa-arrow-left text-xs" aria-hidden="true"></i>
                <span>Back to My Bookings</span>
            </x-ui.button>
        </x-slot:actions>
    </x-layout.page-header>

    @livewire('booking-wizard')
</div>
@endsection
