@extends('layouts.dashboard', ['role' => 'operator'])

@section('title', __('Pre-payment document review'))

@section('content')
    <x-ui.card :title="__('Pre-payment document review')">
        <p class="mb-4 text-sm text-ink-secondary">{{ __('Review submitted documents here. Unpaid consignments cannot be processed in operations.') }}</p>
        <form method="GET" action="{{ route('operator.bookings.customs.index') }}" class="mb-4 flex flex-wrap items-end gap-2">
            <label class="grid gap-1 text-sm">{{ __('Tracking Number') }}
                <input type="search" name="search" value="{{ request('search') }}" class="fc-input" maxlength="100">
            </label>
            <x-ui.button type="submit">{{ __('Search') }}</x-ui.button>
        </form>
        <ul class="divide-y divide-border-subtle">
            @forelse ($bookings as $booking)
                <li class="py-3">
                    <a class="font-mono text-cyan-glow underline" href="{{ route('operator.bookings.customs.show', $booking) }}">{{ $booking->tracking_number }}</a>
                </li>
            @empty
                <li class="py-3 text-sm text-ink-secondary">{{ __('No unpaid consignments with submitted documents found.') }}</li>
            @endforelse
        </ul>
        {{ $bookings->links() }}
    </x-ui.card>
@endsection
