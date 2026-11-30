@props(['trackingNumber'])

@php
    $trackingUrl = rtrim((string) config('app.portal_urls.landing'), '/').route('tracking.public', $trackingNumber, false);
    $shareMessage = __('Track shipment :tracking · :url', ['tracking' => $trackingNumber, 'url' => $trackingUrl]);
@endphp

<details class="fc-glass-panel w-full rounded-xl px-4 py-2.5">
    <summary class="flex cursor-pointer items-center justify-between text-xs font-semibold text-cyan-glow">
        <span>{{ __('Share Tracking') }}</span>
        <span class="font-mono text-[11px] text-ink-muted">{{ $trackingNumber }}</span>
    </summary>
    <div class="mt-2.5 flex flex-wrap gap-2">
        <x-ui.button type="button" size="sm" variant="secondary" data-fc-copy data-copy-value="{{ $trackingUrl }}" data-copied-text="{{ __('URL copied') }}">{{ __('Copy URL') }}</x-ui.button>
        <x-ui.button :href="'https://wa.me/?text='.rawurlencode($shareMessage)" size="sm" variant="secondary" target="_blank" rel="noopener noreferrer">WhatsApp</x-ui.button>
        <x-ui.button :href="'mailto:?subject='.rawurlencode('FastCargo '.$trackingNumber).'&body='.rawurlencode($shareMessage)" size="sm" variant="secondary">{{ __('Email') }}</x-ui.button>
    </div>
</details>
