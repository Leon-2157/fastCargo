@extends('layouts.auth')

@section('title', __('Connection Interrupted - FastCargo'))

@section('content')
<div class="fc-glass-panel rounded-xl p-6 sm:p-8 text-center space-y-5">
  <div class="mx-auto inline-flex h-14 w-14 items-center justify-center rounded-2xl border border-amber-glow/40 bg-amber-glow/15 text-amber-glow shadow-hud">
    <x-icon name="radar" :size="28" />
  </div>

  <div class="space-y-2">
    <p class="fc-micro-label text-amber-glow">{{ __('TELEMETRY LINK // OFFLINE') }}</p>
    <h1 class="font-display text-2xl font-bold tracking-tight text-ink-primary">
      {{ __('Telemetry Connection Unavailable') }}
    </h1>
    <p class="text-sm text-ink-secondary leading-relaxed">
      {{ __('Your device is currently offline. Reconnect to a cellular or Wi-Fi network to synchronize live shipment telemetry, waybill updates, and QRIS settlements.') }}
    </p>
  </div>

  <div class="flex flex-col sm:flex-row items-center justify-center gap-3 pt-2">
    <x-ui.button type="button" variant="primary" size="md" onclick="window.location.reload()" class="w-full sm:w-auto">
      {{ __('Retry Connection') }}
    </x-ui.button>
    <x-ui.button href="/" variant="secondary" size="md" class="w-full sm:w-auto">
      {{ __('Return Home') }}
    </x-ui.button>
  </div>
</div>
@endsection

