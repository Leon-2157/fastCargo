<div class="space-y-4">
    <x-ui.card title="Customs review" padding="p-4">
        <p class="text-sm text-ink-secondary">{{ $previewPayload['hubLabels'][$originPortId] ?? $originPortId }} &rarr; {{ $previewPayload['hubLabels'][$destinationPortId] ?? $destinationPortId }} &middot; HS {{ $hsCode }}</p>
        @foreach ($customsScreening as $finding)
            <p class="mt-2 text-sm text-amber-glow">{{ $finding->reason }}</p>
        @endforeach
        @if ($hasDangerousGoods || $cargoType === 'REEFER_PERISHABLE')
            <p class="mt-2 text-sm text-ink-primary">Upload the required {{ $hasDangerousGoods ? 'MSDS' : 'quarantine certificate' }} from the shipment detail.</p>
        @endif
    </x-ui.card>
    <x-ui.card title="Recipient contact" :telemetry-code="null">
        <p class="mb-3 text-sm text-ink-secondary">We use your account contact for any field you leave blank.</p>
        <div class="grid gap-3 sm:grid-cols-2">
            <x-ui.input type="email" wire:model="recipientEmail" name="recipientEmail" label="Recipient email" :error="$errors->first('recipientEmail')" />
            <x-ui.input type="tel" wire:model="recipientPhone" name="recipientPhone" label="Recipient WhatsApp number" :error="$errors->first('recipientPhone')" />
        </div>
    </x-ui.card>
    <x-customs.landed-cost :estimate="$landedCost" />
    @error('hsCode')<p class="text-sm text-crimson-glow">{{ $message }}</p>@enderror
    <div class="flex flex-wrap justify-between gap-3">
        <x-ui.button type="button" variant="secondary" wire:click="editCustomsReview">Edit cargo</x-ui.button>
        <x-ui.button type="button" wire:click="openPaymentReview" wire:loading.attr="disabled" wire:target="openPaymentReview">
            Review payment
        </x-ui.button>
    </div>
</div>
