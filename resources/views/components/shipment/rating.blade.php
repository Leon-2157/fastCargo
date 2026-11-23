@props(['booking'])

@if ($booking->cargo_status === 'DELIVERED')
    <x-ui.card title="Rate this shipment" :telemetry-code="null">
        <form method="POST" action="{{ route('customer.bookings.rating', $booking) }}" class="grid gap-3">
            @csrf
            <fieldset>
                <legend class="text-sm text-ink-secondary">Shipment rating</legend>
                <div class="flex flex-wrap gap-1">
                    @foreach (range(1, 5) as $star)
                        <label class="flex min-h-[44px] items-center gap-1 rounded-lg border border-border-subtle px-3 text-cyan-glow">
                            <input type="radio" name="rating" value="{{ $star }}" required @checked((int) old('rating', $booking->rating?->rating) === $star)>
                            <span aria-hidden="true">{{ $star }} ★</span>
                            <span class="sr-only">{{ $star }} out of 5 stars</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <label class="grid gap-1 text-sm">Comments
                <textarea class="fc-input" name="comment" maxlength="2000">{{ old('comment', $booking->rating?->comment) }}</textarea>
            </label>
            @error('rating')<p class="text-sm text-crimson-glow">{{ $message }}</p>@enderror
            <div><x-ui.button type="submit">Save rating</x-ui.button></div>
        </form>
    </x-ui.card>
@endif
