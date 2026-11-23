@props(['trackingNumber'])

@php
    $trackingUrl = rtrim((string) config('app.portal_urls.landing'), '/').route('tracking.public', $trackingNumber, false);
    $shareMessage = 'Track shipment '.$trackingNumber.' · '.$trackingUrl;
@endphp

<details class="fc-glass-panel w-fit rounded-lg px-4 py-2">
    <summary class="cursor-pointer text-sm font-semibold text-cyan-glow">Share Tracking</summary>
    <div class="mt-2 flex flex-wrap gap-2">
        <x-ui.button type="button" size="sm" variant="secondary" data-fc-copy data-copy-value="{{ $trackingUrl }}" data-copied-text="URL copied">Copy URL</x-ui.button>
        <x-ui.button :href="'https://wa.me/?text='.rawurlencode($shareMessage)" size="sm" variant="secondary" target="_blank" rel="noopener noreferrer">WhatsApp</x-ui.button>
        <x-ui.button :href="'mailto:?subject='.rawurlencode('FastCargo '.$trackingNumber).'&body='.rawurlencode($shareMessage)" size="sm" variant="secondary">Email</x-ui.button>
    </div>
</details>
