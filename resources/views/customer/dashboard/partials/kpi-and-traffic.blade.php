@php
    $kpis = $dashboard['kpis'];
    $split = $dashboard['traffic']['tier_split'];
    $delta = $kpis['monthly_spend']['delta_pct'];
    $spendContext = $delta !== null
        ? __('dashboard.vs_last_month', ['delta' => ($delta > 0 ? '+' : '').$delta.'%'])
        : __('dashboard.paid', ['count' => $kpis['monthly_spend']['paid_count']]);
    $unpaidContext = $kpis['unpaid']['overdue_count'] > 0
        ? __('dashboard.overdue', ['count' => $kpis['unpaid']['overdue_count']])
        : __('dashboard.pending', ['count' => $kpis['unpaid']['invoice_count']]);
    $cards = [
        'active' => [$kpis['active']['count'], __('dashboard.transit', ['count' => $kpis['active']['in_transit_count']])],
        'monthly_spend' => [$kpis['monthly_spend']['formatted'], $spendContext],
        'unpaid' => [$kpis['unpaid']['formatted'], $unpaidContext],
        'on_hold' => [$kpis['on_hold']['count'], __($kpis['on_hold']['count'] ? 'dashboard.flagged' : 'dashboard.clear')],
    ];
@endphp
<section class="flex min-h-0 min-w-0 flex-col gap-3 lg:overflow-y-auto" aria-label="{{ __('dashboard.traffic') }}">
    <div class="grid shrink-0 grid-cols-2 gap-2.5 xl:grid-cols-4">
        @foreach ($cards as $key => [$value, $context])
            <a href="{{ $kpis[$key]['href'] }}" class="fc-glass-panel flex min-w-0 flex-col justify-between gap-1 p-2.5 transition hover:border-cyan-glow/50">
                <span class="text-xs font-medium text-ink-secondary">{{ __('dashboard.'.$key) }}</span>
                <strong class="text-base leading-tight font-semibold tabular-nums [overflow-wrap:anywhere]">{{ $value }}</strong>
                <span @class(['text-xs', 'text-ink-muted' => ! in_array($key, ['on_hold', 'unpaid'], true) || ($key === 'unpaid' && ! $kpis['unpaid']['overdue_count']), 'text-amber-300' => ($key === 'on_hold' && $value) || ($key === 'unpaid' && $kpis['unpaid']['overdue_count'] > 0), 'text-emerald-300' => $key === 'on_hold' && !$value])>{{ $context }}</span>
            </a>
        @endforeach
    </div>
    <div class="fc-glass-panel flex min-h-36 min-w-0 flex-1 flex-col gap-1 px-3 py-2">
        <div class="flex flex-wrap items-center justify-between gap-x-2">
            <h2 class="font-display text-sm font-semibold">{{ __('dashboard.traffic') }}</h2>
            <div class="flex flex-wrap items-center gap-x-2">
                <div role="group" aria-label="{{ __('dashboard.traffic') }}">
                    @foreach (['volume', 'spend'] as $metric)
                        <button class="fc-dashboard-choice" type="button" data-metric="{{ $metric }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ __('dashboard.'.$metric) }}</button>
                    @endforeach
                </div>
                <div role="group" aria-label="{{ __('dashboard.range') }}">
                    @foreach (['7d', '30d', '6m'] as $range)
                        <button class="fc-dashboard-choice" type="button" data-range="{{ $range }}" aria-pressed="{{ $loop->last ? 'true' : 'false' }}">{{ __('dashboard.'.$range) }}</button>
                    @endforeach
                </div>
            </div>
        </div>
        <div class="relative flex min-h-16 flex-1">
            <svg viewBox="0 0 560 170" class="h-full min-h-16 w-full" role="group" aria-label="{{ __('dashboard.traffic') }}" data-traffic-chart></svg>
            <output data-chart-tip class="pointer-events-none absolute top-0 right-2 rounded bg-surface-0 px-2 text-xs tabular-nums" hidden></output>
        </div>
        <div class="flex justify-between gap-2 text-xs tabular-nums text-ink-secondary">
            <span>Express · {{ $split['express_count'] }} ({{ $split['express_pct'] }}%)</span>
            <span>Regular · {{ $split['regular_count'] }} ({{ $split['regular_pct'] }}%)</span>
        </div>
        <div class="h-1.5 shrink-0 overflow-hidden rounded-full {{ $split['total'] ? 'bg-cyan-400' : 'bg-surface-3' }}">
            <div class="h-full bg-indigo-400" style="width: {{ $split['express_pct'] }}%"></div>
        </div>
        <script type="application/json" data-traffic-series>@json($dashboard['traffic']['ranges'])</script>
    </div>
</section>
