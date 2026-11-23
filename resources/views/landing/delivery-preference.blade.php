@extends('layouts.landing')

@section('title', 'Delivery Preference')

@section('content')
    <div class="mx-auto max-w-xl px-4 py-16">
        <x-ui.card title="Delivery Preference" :subtitle="$booking->tracking_number" :telemetry-code="null">
            @if (session('success'))
                <x-ui.alert type="success" :dismissible="false">{{ session('success') }}</x-ui.alert>
            @endif
            <form method="POST" action="{{ request()->getRequestUri() }}" class="mt-3 grid gap-4">
                @csrf
                <x-ui.select name="delivery_slot_preference" label="Preferred delivery slot" :error="$errors->first('delivery_slot_preference')" required>
                    <option value="">Choose a slot</option>
                    @foreach ($slots as $value => $label)
                        <option value="{{ $value }}" @selected(old('delivery_slot_preference', $booking->delivery_slot_preference) === $value)>{{ $label }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.input name="delivery_slot_notes" label="Delivery notes" maxlength="255" :value="old('delivery_slot_notes', $booking->delivery_slot_notes)" :error="$errors->first('delivery_slot_notes')" />
                <x-ui.button type="submit">Save preference</x-ui.button>
            </form>
        </x-ui.card>
    </div>
@endsection
