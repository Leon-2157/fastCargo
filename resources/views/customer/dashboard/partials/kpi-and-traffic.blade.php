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
    $holdActive = $kpis['on_hold']['count'] > 0;
    $cards = [
        'active' => [
            'value' => $kpis['active']['count'],
            'context' => __('dashboard.transit', ['count' => $kpis['active']['in_transit_count']]),
            'icon' => 'ship',
            'badge' => 'bg-blue-50 text-blue-700 border-blue-200',
        ],
        'monthly_spend' => [
            'value' => $kpis['monthly_spend']['formatted'],
            'context' => $spendContext,
            'icon' => 'check',
            'badge' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        ],
        'unpaid' => [
            'value' => $kpis['unpaid']['formatted'],
            'context' => $unpaidContext,
            'icon' => 'file',
            'badge' => 'bg-amber-50 text-amber-800 border-amber-200',
        ],
        'on_hold' => [
            'value' => $kpis['on_hold']['count'],
            'context' => __($holdActive ? 'dashboard.flagged' : 'dashboard.clear'),
            'icon' => $holdActive ? 'alert' : 'shield',
            'badge' => $holdActive ? 'bg-rose-50 text-rose-700 border-rose-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200',
        ],
    ];
    $initialTotal = $dashboard['traffic']['totals']['6m']['volume_label'] ?? '';
@endphp
<section class="flex h-full min-h-0 min-w-0 flex-col gap-2.5 overflow-hidden" aria-label="{{ __('dashboard.traffic') }}">
    <div class="grid shrink-0 grid-cols-2 gap-2.5 xl:grid-cols-4">
        @foreach ($cards as $key => $card)
            <a href="{{ $kpis[$key]['href'] }}"
                class="fc-glass-panel flex min-w-0 flex-col justify-between gap-1.5 px-3 py-2.5 transition hover:border-blue-300 hover:shadow-sm">
                <div class="flex items-center justify-between gap-1.5">
                    <span class="text-[11px] xl:text-xs font-semibold leading-tight text-ink-secondary">{{ __('dashboard.'.$key) }}</span>
                    <span class="inline-flex size-6 shrink-0 items-center justify-center rounded-lg border {{ $card['badge'] }}">
                        <x-icon :name="$card['icon']" :size="14" />
                    </span>
                </div>
                <strong class="font-display text-lg xl:text-xl leading-tight font-bold tracking-tight text-ink-primary tabular-nums [overflow-wrap:anywhere]">{{ $card['value'] }}</strong>
                <span @class([
                    'text-xs font-medium truncate',
                    'text-ink-muted' => ! in_array($key, ['on_hold', 'unpaid'], true) || ($key === 'unpaid' && ! $kpis['unpaid']['overdue_count']),
                    'text-rose-700' => $key === 'on_hold' && $holdActive,
                    'text-amber-800' => $key === 'unpaid' && $kpis['unpaid']['overdue_count'] > 0,
                    'text-emerald-700' => $key === 'on_hold' && ! $holdActive,
                ])>{{ $card['context'] }}</span>
            </a>
        @endforeach
    </div>

    <div class="fc-glass-panel flex min-h-40 lg:min-h-0 min-w-0 flex-1 flex-col gap-2 overflow-hidden px-4 py-3">
        <div class="flex shrink-0 flex-wrap items-center justify-between gap-2">
            <div class="flex items-baseline gap-2.5 min-w-0">
                <h2 class="font-display text-base font-bold text-ink-primary">{{ __('dashboard.traffic') }}</h2>
                <span data-traffic-total class="rounded-md border border-blue-200 bg-blue-50 px-2 py-0.5 text-xs font-semibold text-blue-700 tabular-nums">{{ $initialTotal }}</span>
            </div>
            <div class="flex flex-wrap items-center gap-1.5">
                <div class="inline-flex rounded-lg border border-slate-200 bg-slate-100 p-0.5" role="group" aria-label="{{ __('dashboard.traffic') }}">
                    @foreach (['volume', 'spend'] as $metric)
                        <button class="fc-dashboard-choice" type="button" data-metric="{{ $metric }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ __('dashboard.'.$metric) }}</button>
                    @endforeach
                </div>
                <div class="inline-flex rounded-lg border border-slate-200 bg-slate-100 p-0.5" role="group" aria-label="{{ __('dashboard.range') }}">
                    @foreach (['7d', '30d', '6m'] as $range)
                        <button class="fc-dashboard-choice" type="button" data-range="{{ $range }}" aria-pressed="{{ $loop->last ? 'true' : 'false' }}">{{ __('dashboard.'.$range) }}</button>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="relative flex min-h-36 lg:min-h-0 flex-1 items-stretch overflow-hidden">
            <svg viewBox="0 0 560 175" class="h-full min-h-36 lg:min-h-0 w-full overflow-visible" role="group" aria-label="{{ __('dashboard.traffic') }}" data-traffic-chart></svg>
            <output data-chart-tip class="fc-chart-tip" hidden></output>
        </div>

        <div class="shrink-0 space-y-1.5 pt-0.5">
            <div class="flex justify-between gap-2 text-xs font-semibold tabular-nums text-ink-secondary">
                <span class="flex items-center gap-1.5"><span class="size-2 rounded-full bg-indigo-600"></span>{{ __('Express') }} · {{ $split['express_count'] }} ({{ $split['express_pct'] }}%)</span>
                <span class="flex items-center gap-1.5"><span class="size-2 rounded-full bg-blue-600"></span>{{ __('Regular') }} · {{ $split['regular_count'] }} ({{ $split['regular_pct'] }}%)</span>
            </div>
            <div class="h-2 shrink-0 overflow-hidden rounded-full {{ $split['total'] ? 'bg-blue-600' : 'bg-slate-200' }}">
                <div class="h-full bg-indigo-600" style="width: {{ $split['express_pct'] }}%"></div>
            </div>
        </div>
        <script type="application/json" data-traffic-series>@json(['ranges' => $dashboard['traffic']['ranges'], 'totals' => $dashboard['traffic']['totals'] ?? []])</script>
    </div>
</section>
