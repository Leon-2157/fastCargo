@php
    $countryCode = strtoupper(trim((string) ($profile?->country_code ?? '')));
    $isPaidSettled = $booking->invoices->contains(
        'payment_status',
        \App\Modules\Shared\Models\AdmInvoice::STATUS_PAID_SETTLED
    );
    $isTerminalBooking = in_array($booking->cargo_status, ['DELIVERED', 'CANCELLED', 'FAILED'], true);
    $customsLegs = ($isPaidSettled && ! $isTerminalBooking && $countryCode !== '' && $profile?->isCountryOperator())
        ? $booking->shipmentLegs->filter(function ($leg) use ($countryCode): bool {
            if (in_array($leg->status, ['COMPLETED', 'CANCELLED', 'FAILED'], true)) {
                return false;
            }

            $fromCountry = strtoupper((string) ($leg->fromHub?->country_code ?? ''));
            $toCountry = strtoupper((string) ($leg->toHub?->country_code ?? ''));

            return $fromCountry === $countryCode || $toCountry === $countryCode;
        })
        : collect();
    $matchedLegErrors = old('leg_id');
@endphp

@if ($customsLegs->isNotEmpty())
    <x-ui.card :title="__('Customs Clearance')" icon="shield" padding="p-4 sm:p-5">
        <div class="divide-y divide-white/[0.08]">
            @foreach ($customsLegs as $leg)
                @php
                    $isThisLeg = $matchedLegErrors === (string) $leg->id;
                    $refValue = $isThisLeg ? old('customs_reference', $leg->customs_reference) : $leg->customs_reference;
                    $notesValue = $isThisLeg ? old('customs_notes', $leg->customs_notes) : $leg->customs_notes;
                    $legCustomsStatus = $leg->customs_status ?: 'PENDING';
                @endphp
                <form method="POST" action="{{ route('operator.legs.customs.update', $leg) }}" class="space-y-3 py-4 first:pt-0 last:pb-0">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="leg_id" value="{{ $leg->id }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="font-mono text-xs font-semibold text-[#F3F4F6] tabular-nums">
                            #{{ $leg->sequence_order }} &middot; {{ $leg->from_hub_id ?? __('Origin') }} &rarr; {{ $leg->to_hub_id ?? __('Destination') }}
                        </p>
                        <x-ui.badge :status="$legCustomsStatus" size="xs" />
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <label class="grid gap-1.5 text-xs font-medium text-[#A1A7B3]">
                            <span>{{ __('Customs reference') }}</span>
                            <input name="customs_reference" maxlength="100" class="fc-input min-h-[44px]" value="{{ $refValue }}">
                        </label>
                        <label class="grid gap-1.5 text-xs font-medium text-[#A1A7B3]">
                            <span>{{ __('Customs notes') }}</span>
                            <textarea name="customs_notes" maxlength="3000" rows="2" class="fc-textarea min-h-[44px]">{{ $notesValue }}</textarea>
                        </label>
                    </div>
                    @if ($isThisLeg)
                        @error('customs_notes')<p class="text-xs text-[#F87171]">{{ $message }}</p>@enderror
                        @error('customs_status')<p class="text-xs text-[#F87171]">{{ $message }}</p>@enderror
                        @error('customs_reference')<p class="text-xs text-[#F87171]">{{ $message }}</p>@enderror
                    @endif
                    <div class="flex flex-col sm:flex-row flex-wrap gap-2 pt-1">
                        <x-ui.button type="submit" name="customs_status" value="CUSTOMS_HOLD" variant="danger" size="sm" class="flex-1 min-h-[44px]">
                            {{ __('Flag Customs Hold') }}
                        </x-ui.button>
                        <x-ui.button type="submit" name="customs_status" :value="$legCustomsStatus === 'CUSTOMS_HOLD' ? 'RELEASED' : 'GREEN_CLEARED'" variant="primary" size="sm" class="flex-1 min-h-[44px]">
                            {{ $legCustomsStatus === 'CUSTOMS_HOLD' ? __('Release Customs Hold') : __('Mark Customs Cleared') }}
                        </x-ui.button>
                    </div>
                </form>
            @endforeach
        </div>
        @if (! $matchedLegErrors)
            @error('customs_notes')<p class="mt-2 text-xs text-[#F87171]">{{ $message }}</p>@enderror
            @error('customs_status')<p class="mt-2 text-xs text-[#F87171]">{{ $message }}</p>@enderror
        @endif
    </x-ui.card>
@endif
