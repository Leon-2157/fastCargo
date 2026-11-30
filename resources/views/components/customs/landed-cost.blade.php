@props(['estimate'])

@if ($estimate)
    @php
        $fx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
        $activeCurrency = $fx->activeCurrency();
    @endphp
    <x-ui.card :title="__('Estimated Import Duty & Tax')" padding="p-4">
        <p class="text-xs text-ink-secondary">{{ __('Informational / Non-Binding') }} &middot; {{ $estimate['country'] }} &middot; {{ __('Customs value') }} {{ $fx->convertFromIdr((float) $estimate['customs_value_idr'], $activeCurrency)['formatted'] }}</p>
        <dl class="mt-3 grid gap-3 sm:grid-cols-2">
            @foreach (['normal' => __('Standard duty'), 'atiga' => __('ATIGA Form D')] as $key => $label)
                @if ($scenario = $estimate[$key])
                    <div class="fc-surface-elevated p-3">
                        <dt class="text-xs font-semibold text-cyan-glow">{{ $label }} ({{ $scenario['duty_rate'] }}%)</dt>
                        <dd class="mt-0.5 font-mono text-base font-bold text-ink-primary tabular-nums">{{ $fx->convertFromIdr((float) $scenario['total'], $activeCurrency)['formatted'] }}</dd>
                        <dd class="text-xs text-ink-secondary tabular-nums">{{ __('Duty') }} {{ $fx->convertFromIdr((float) $scenario['duty'], $activeCurrency)['formatted'] }} &middot; {{ __('Tax') }} {{ $fx->convertFromIdr((float) $scenario['tax'], $activeCurrency)['formatted'] }}</dd>
                    </div>
                @endif
            @endforeach
        </dl>
        @if ($estimate['atiga'])
            <p class="mt-2.5 text-xs text-ink-muted">{{ __('Preferential rates require eligible origin and a valid Form D.') }}</p>
        @endif
    </x-ui.card>
@endif
