@props(['booking'])

@php
    $tz = app(\App\Modules\Shared\Services\UserTimezoneService::class);
    $customerViewer = auth('customer')->user();
@endphp

@if ($booking->cargo_status === 'DELIVERED')
    <x-ui.card :title="__('Rate this shipment')" :telemetry-code="null">
        @if ($booking->rating)
            <div class="space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="inline-flex items-center gap-2">
                        <span class="font-mono text-base font-bold text-amber-600 tabular-nums" aria-label="{{ __(':star out of 5 stars', ['star' => $booking->rating->rating]) }}">
                            {{ str_repeat('★', (int) $booking->rating->rating) }}{{ str_repeat('☆', max(0, 5 - (int) $booking->rating->rating)) }}
                        </span>
                        <span class="font-mono text-xs font-semibold text-ink-primary tabular-nums">{{ $booking->rating->rating }}/5</span>
                    </div>
                    <x-ui.badge tone="emerald" size="xs" dot>{{ __('Rating Submitted') }}</x-ui.badge>
                </div>
                @if ($booking->rating->comment)
                    <p class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm text-ink-secondary break-words">{{ $booking->rating->comment }}</p>
                @endif
                <p class="text-xs text-ink-muted">
                    {{ __('Thank you! Your delivery rating was recorded on :date.', ['date' => $tz->format($booking->rating->updated_at ?? $booking->rating->created_at, $customerViewer, 'd M Y, H:i')]) }}
                </p>
            </div>
        @else
            <form
                method="POST"
                action="{{ route('customer.bookings.rating', $booking) }}"
                class="grid gap-3"
                onsubmit="const btn = this.querySelector('button[type=submit]'); if (btn) { if (btn.disabled) return false; btn.disabled = true; btn.setAttribute('aria-disabled', 'true'); }"
            >
                @csrf
                <fieldset>
                    <legend class="text-sm text-ink-secondary">{{ __('Shipment rating') }}</legend>
                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                        @foreach (range(1, 5) as $star)
                            <label class="flex min-h-[44px] cursor-pointer items-center gap-1.5 rounded-lg border border-border-subtle px-3 text-cyan-glow transition hover:border-cyan-glow">
                                <input type="radio" name="rating" value="{{ $star }}" required @checked((int) old('rating') === $star)>
                                <span aria-hidden="true">{{ $star }} ★</span>
                                <span class="sr-only">{{ __(':star out of 5 stars', ['star' => $star]) }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                @error('rating')<p class="text-sm text-crimson-glow">{{ $message }}</p>@enderror
                <label class="grid gap-1 text-sm">{{ __('Comments') }}
                    <textarea class="fc-input @error('comment') is-invalid @enderror" name="comment" maxlength="2000" rows="3">{{ old('comment') }}</textarea>
                </label>
                @error('comment')<p class="text-sm text-crimson-glow">{{ $message }}</p>@enderror
                <div><x-ui.button type="submit">{{ __('Save rating') }}</x-ui.button></div>
            </form>
        @endif
    </x-ui.card>
@endif
