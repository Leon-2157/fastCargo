<div class="space-y-4">
    <x-ui.card :title="__('Customs review')" padding="p-4">
        <p class="text-sm text-slate-600">{{ $previewPayload['hubLabels'][$originPortId] ?? $originPortId }} &rarr; {{ $previewPayload['hubLabels'][$destinationPortId] ?? $destinationPortId }} &middot; HS {{ $hsCode }}</p>
        @foreach ($customsScreening as $finding)
            <p class="mt-2 text-sm font-medium text-amber-800">{{ $finding->reason }}</p>
        @endforeach
        @if ($hasDangerousGoods || $cargoType === 'REEFER_PERISHABLE')
            <p class="mt-2 text-sm text-slate-800">{{ $hasDangerousGoods ? __('Upload the required MSDS from the shipment detail.') : __('Upload the required quarantine certificate from the shipment detail.') }}</p>
        @endif
    </x-ui.card>
    <x-ui.card :title="__('Recipient contact')" :telemetry-code="null">
        <p class="mb-3 text-sm text-slate-600">{{ __('We use your account contact for any field you leave blank.') }}</p>
        <div class="grid gap-3 sm:grid-cols-2">
            <x-ui.input type="email" wire:model="recipientEmail" name="recipientEmail" autocomplete="section-recipient shipping email" :label="__('Recipient email')" :error="$errors->first('recipientEmail')" />
            <x-ui.input type="tel" wire:model="recipientPhone" name="recipientPhone" autocomplete="section-recipient shipping tel" :label="__('Recipient WhatsApp number')" :error="$errors->first('recipientPhone')" />
        </div>
    </x-ui.card>
    <x-customs.landed-cost :estimate="$landedCost" />
    @error('hsCode')<p class="text-sm font-medium text-rose-700">{{ $message }}</p>@enderror
    <div class="flex flex-wrap items-center justify-between gap-3 pt-3 pr-14 sm:pr-16 border-t border-slate-200">
        <x-ui.button type="button" variant="secondary" wire:click="editCustomsReview">{{ __('Edit cargo') }}</x-ui.button>
        <x-ui.button type="button" wire:click="openPaymentReview" wire:loading.attr="disabled" wire:target="openPaymentReview">
            {{ __('Review payment') }}
        </x-ui.button>
    </div>
</div>
