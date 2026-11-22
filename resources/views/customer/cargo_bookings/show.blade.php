@extends('layouts.dashboard')

@section('title', 'Booking ' . $booking->tracking_number)

@section('content')
<div class="space-y-5 min-w-0">
    <x-layout.page-header
        :title="'Consignment ' . $booking->tracking_number"
        :subtitle="'Registered on ' . $booking->created_at->format('l, d F Y - H:i T')"
        :badge="str_replace('_', ' ', $booking->cargo_status)"
        :badge-tone="$booking->cargo_status === 'DELIVERED' ? 'emerald' : ($booking->cargo_status === 'CANCELLED' ? 'crimson' : 'cyan')"
    >
        <x-slot:breadcrumbs>
            <a href="{{ route('customer.bookings.index') }}" class="inline-flex min-h-[44px] sm:min-h-0 items-center hover:text-cyan-glow transition">My Cargo Bookings</a>
            <span aria-hidden="true">/</span>
            <span class="font-mono text-ink-primary">{{ $booking->tracking_number }}</span>
        </x-slot:breadcrumbs>

        <x-slot:actions>
            @if ($booking->invoices->isNotEmpty())
                <x-ui.button :href="route('customer.invoices.show', $booking->invoices->first()->id)" variant="secondary" size="sm" icon="file">
                    View Invoice
                </x-ui.button>
            @endif
            <x-ui.button :href="route('customer.tracking.show', $booking->id)" variant="primary" size="sm" icon="route">
                Track Shipment
            </x-ui.button>
            <x-ui.button :href="config('app.portal_urls.landing') . '/track/' . $booking->tracking_number" target="_blank" rel="noopener noreferrer" variant="secondary" size="sm">
                <i class="fas fa-external-link-alt text-xs" aria-hidden="true"></i>
                <span>Public Tracking Link</span>
            </x-ui.button>
        </x-slot:actions>
    </x-layout.page-header>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
        <div class="lg:col-span-8 space-y-5 min-w-0">
            @include('customer.cargo_bookings.partials.route-and-legs')
            @include('customer.cargo_bookings.partials.milestones-and-packing')
        </div>

        <div class="lg:col-span-4 space-y-5 min-w-0">
            @include('customer.cargo_bookings.partials.sidebar-passport')
        </div>
    </div>
</div>
@endsection
