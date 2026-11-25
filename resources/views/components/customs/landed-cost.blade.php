@props(['estimate'])

@if ($estimate)
    @php
        $fx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
        $activeCurrency = $fx->activeCurrency();
    @endphp
    <x-ui.card title="Estimated Import Duty &amp; Tax" padding="p-4">
        <p class="text-xs text-ink-secondary">Informational / Non-Binding &middot; {{ $estimate['country'] }} &middot; Customs value {{ $fx->convertFromIdr((float) $estimate['customs_value_idr'], $activeCurrency)['formatted'] }}</p>
        <dl class="mt-3 grid gap-3 sm:grid-cols-2">
            @foreach (['normal' => 'Standard duty', 'atiga' => 'ATIGA Form D'] as $key => $label)
                @if ($scenario = $estimate[$key])
                    <div class="fc-surface-elevated p-3">
                        <dt class="text-xs font-semibold text-cyan-glow">{{ $label }} ({{ $scenario['duty_rate'] }}%)</dt>
                        <dd class="mt-0.5 font-mono text-base font-bold text-ink-primary tabular-nums">{{ $fx->convertFromIdr((float) $scenario['total'], $activeCurrency)['formatted'] }}</dd>
                        <dd class="text-xs text-ink-secondary tabular-nums">Duty {{ $fx->convertFromIdr((float) $scenario['duty'], $activeCurrency)['formatted'] }} &middot; Tax {{ $fx->convertFromIdr((float) $scenario['tax'], $activeCurrency)['formatted'] }}</dd>
                    </div>
                @endif
            @endforeach
        </dl>
        @if ($estimate['atiga'])
            <p class="mt-2.5 text-xs text-ink-muted">Preferential rates require eligible origin and a valid Form D.</p>
        @endif
    </x-ui.card>
@endif
