@extends('layouts.dashboard')

@section('title', __('eta_check.edit'))

@section('content')
    <div class="w-full min-w-0 space-y-4">
        <x-ui.button :href="route('operator.dashboard', ['eta_page' => 1])" variant="secondary" size="sm">
            {{ __('eta_check.title') }}
        </x-ui.button>

        <x-ui.card :title="__('eta_check.edit').' '.$booking->tracking_number" icon="clock">
            @if ($scheduledArrival)
                <p class="mb-4 text-sm">{{ __('eta_check.scheduled_arrival') }} {{ $scheduledArrival }}</p>
            @endif
            <form method="POST" action="{{ route('operator.bookings.eta.update', $booking->id) }}" class="w-full max-w-xl space-y-4">
                @csrf
                @method('PATCH')

                <div class="space-y-1">
                    <label for="arrival-estimate" class="block text-sm font-semibold">{{ __('eta_check.arrival') }} ({{ $timezone }})</label>
                    <input id="arrival-estimate" name="eta" type="datetime-local" step="1"
                        value="{{ old('eta', $localEta) }}" class="fc-input min-h-[44px] w-full"
                        aria-describedby="eta-help{{ $errors->has('eta') ? ' eta-error' : '' }}" @if($errors->has('eta')) aria-invalid="true" @endif>
                    <p id="eta-help" class="text-sm text-ink-muted">{{ __('eta_check.clear_help') }}</p>
                    @error('eta') <p id="eta-error" role="alert" class="text-sm text-red-400">{{ $message }}</p> @enderror
                </div>

                <div class="space-y-1">
                    <label for="eta-revision-reason" class="block text-sm font-semibold">{{ __('eta_check.reason') }}</label>
                    <textarea id="eta-revision-reason" name="reason" class="fc-input w-full" maxlength="500" rows="3" required
                        @if($errors->has('reason')) aria-invalid="true" aria-describedby="eta-reason-error" @endif>{{ old('reason') }}</textarea>
                    @error('reason') <p id="eta-reason-error" role="alert" class="text-sm text-red-400">{{ $message }}</p> @enderror
                </div>

                <x-ui.button type="submit" variant="primary" class="min-h-[44px]">{{ __('Save') }}</x-ui.button>
            </form>
        </x-ui.card>
    </div>
@endsection
