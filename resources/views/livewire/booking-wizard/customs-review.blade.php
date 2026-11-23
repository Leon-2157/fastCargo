<div class="space-y-4">
    <x-ui.card title="Customs review" :telemetry-code="null">
        <p class="text-sm text-ink-secondary">{{ $originPortId }} → {{ $destinationPortId }} · HS {{ $hsCode }}</p>
        @foreach ($customsScreening as $finding)
            <p class="mt-2 text-sm text-amber-glow">{{ $finding->reason }}</p>
        @endforeach
        @if ($hasDangerousGoods || $cargoType === 'REEFER_PERISHABLE')
            <p class="mt-2 text-sm text-ink-primary">Upload the required {{ $hasDangerousGoods ? 'MSDS' : 'quarantine certificate' }} from the shipment detail.</p>
        @endif
    </x-ui.card>
    <x-customs.landed-cost :estimate="$landedCost" />
    @error('hsCode')<p class="text-sm text-crimson-glow">{{ $message }}</p>@enderror
    <div class="flex flex-wrap justify-between gap-3">
        <x-ui.button type="button" variant="secondary" wire:click="editCustomsReview">Edit cargo</x-ui.button>
        <x-ui.button type="button" wire:click="proceedToPayment" wire:loading.attr="disabled" wire:target="proceedToPayment">
            {{ __('booking.proceed_payment') }}
        </x-ui.button>
    </div>
</div>
