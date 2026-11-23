@props(['estimate'])

@if ($estimate)
    <x-ui.card title="Estimated Import Duty & Tax" class="fc-spacex-frame">
        <p class="text-sm text-ink-secondary">Informational / Non-Binding · {{ $estimate['country'] }} · Customs value Rp {{ number_format($estimate['customs_value_idr'], 2, ',', '.') }}</p>
        <dl class="mt-4 grid gap-3 sm:grid-cols-2">
            @foreach (['normal' => 'Standard duty', 'atiga' => 'ATIGA Form D'] as $key => $label)
                @if ($scenario = $estimate[$key])
                    <div class="rounded-lg border border-border-subtle p-3">
                        <dt class="text-sm text-cyan-glow">{{ $label }} ({{ $scenario['duty_rate'] }}%)</dt>
                        <dd class="font-mono text-lg">Rp {{ number_format($scenario['total'], 2, ',', '.') }}</dd>
                        <dd class="text-xs text-ink-secondary">Duty Rp {{ number_format($scenario['duty'], 2, ',', '.') }} · Tax Rp {{ number_format($scenario['tax'], 2, ',', '.') }}</dd>
                    </div>
                @endif
            @endforeach
        </dl>
        @if ($estimate['atiga'])
            <p class="mt-3 text-xs text-ink-secondary">Preferential rates require eligible origin and a valid Form D.</p>
        @endif
    </x-ui.card>
@endif
