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
            'accent' => 'border-t-cyan-400/80',
            'badge' => 'bg-cyan-400/15 text-cyan-300 border-cyan-400/30',
        ],
        'monthly_spend' => [
            'value' => $kpis['monthly_spend']['formatted'],
            'context' => $spendContext,
            'icon' => 'check',
            'accent' => 'border-t-emerald-400/80',
            'badge' => 'bg-emerald-400/15 text-emerald-300 border-emerald-400/30',
        ],
        'unpaid' => [
            'value' => $kpis['unpaid']['formatted'],
            'context' => $unpaidContext,
            'icon' => 'file',
            'accent' => 'border-t-amber-400/80',
            'badge' => 'bg-amber-400/15 text-amber-300 border-amber-400/30',
        ],
        'on_hold' => [
            'value' => $kpis['on_hold']['count'],
            'context' => __($holdActive ? 'dashboard.flagged' : 'dashboard.clear'),
            'icon' => $holdActive ? 'alert' : 'shield',
            'accent' => $holdActive ? 'border-t-rose-400/85' : 'border-t-emerald-400/70',
            'badge' => $holdActive ? 'bg-rose-400/15 text-rose-300 border-rose-400/35' : 'bg-emerald-400/15 text-emerald-300 border-emerald-400/30',
        ],
    ];
    $initialTotal = $dashboard['traffic']['totals']['6m']['volume_label'] ?? '';
@endphp
<section class="flex min-h-0 min-w-0 flex-col gap-3" aria-label="{{ __('dashboard.traffic') }}">
    <div class="grid shrink-0 grid-cols-2 gap-2.5 xl:grid-cols-4">
        @foreach ($cards as $key => $card)
            <a href="{{ $kpis[$key]['href'] }}"
                class="fc-glass-panel border-t-2 {{ $card['accent'] }} flex min-w-0 flex-col justify-between gap-2 px-3 py-2.5 transition hover:border-cyan-glow/55 hover:bg-surface-2/80">
                <div class="flex items-center justify-between gap-2">
                    <span class="truncate text-xs font-semibold text-ink-secondary">{{ __('dashboard.'.$key) }}</span>
                    <span class="inline-flex size-7 shrink-0 items-center justify-center rounded-lg border {{ $card['badge'] }}">
                        <x-icon :name="$card['icon']" :size="15" />
                    </span>
                </div>
                <strong class="font-display text-lg xl:text-xl leading-tight font-bold tracking-tight text-ink-primary tabular-nums [overflow-wrap:anywhere]">{{ $card['value'] }}</strong>
                <span @class([
                    'text-xs font-medium truncate',
                    'text-ink-muted' => ! in_array($key, ['on_hold', 'unpaid'], true) || ($key === 'unpaid' && ! $kpis['unpaid']['overdue_count']),
                    'text-amber-300' => ($key === 'on_hold' && $holdActive) || ($key === 'unpaid' && $kpis['unpaid']['overdue_count'] > 0),
                    'text-emerald-300' => $key === 'on_hold' && ! $holdActive,
                ])>{{ $card['context'] }}</span>
            </a>
        @endforeach
    </div>

    <div class="fc-glass-panel flex min-h-40 min-w-0 flex-1 flex-col gap-2 px-4 py-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-baseline gap-2.5 min-w-0">
                <h2 class="font-display text-base font-bold text-ink-primary">{{ __('dashboard.traffic') }}</h2>
                <span data-traffic-total class="rounded-md border border-cyan-glow/25 bg-cyan-glow/10 px-2 py-0.5 text-xs font-semibold text-cyan-200 tabular-nums">{{ $initialTotal }}</span>
            </div>
            <div class="flex flex-wrap items-center gap-1.5">
                <div class="inline-flex rounded-lg border border-border-subtle bg-surface-0/70 p-0.5" role="group" aria-label="{{ __('dashboard.traffic') }}">
                    @foreach (['volume', 'spend'] as $metric)
                        <button class="fc-dashboard-choice" type="button" data-metric="{{ $metric }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ __('dashboard.'.$metric) }}</button>
                    @endforeach
                </div>
                <div class="inline-flex rounded-lg border border-border-subtle bg-surface-0/70 p-0.5" role="group" aria-label="{{ __('dashboard.range') }}">
                    @foreach (['7d', '30d', '6m'] as $range)
                        <button class="fc-dashboard-choice" type="button" data-range="{{ $range }}" aria-pressed="{{ $loop->last ? 'true' : 'false' }}">{{ __('dashboard.'.$range) }}</button>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="relative flex min-h-36 flex-1 items-stretch">
            <svg viewBox="0 0 560 175" class="h-full min-h-36 w-full overflow-visible" role="group" aria-label="{{ __('dashboard.traffic') }}" data-traffic-chart></svg>
            <output data-chart-tip class="fc-chart-tip" hidden></output>
        </div>

        <div class="space-y-1.5 pt-0.5">
            <div class="flex justify-between gap-2 text-xs font-semibold tabular-nums text-ink-secondary">
                <span class="flex items-center gap-1.5"><span class="size-2 rounded-full bg-indigo-400"></span>Express · {{ $split['express_count'] }} ({{ $split['express_pct'] }}%)</span>
                <span class="flex items-center gap-1.5"><span class="size-2 rounded-full bg-cyan-400"></span>Regular · {{ $split['regular_count'] }} ({{ $split['regular_pct'] }}%)</span>
            </div>
            <div class="h-2 shrink-0 overflow-hidden rounded-full {{ $split['total'] ? 'bg-cyan-400/90' : 'bg-surface-3' }}">
                <div class="h-full bg-indigo-400" style="width: {{ $split['express_pct'] }}%"></div>
            </div>
        </div>
        <script type="application/json" data-traffic-series>@json(['ranges' => $dashboard['traffic']['ranges'], 'totals' => $dashboard['traffic']['totals'] ?? []])</script>
    </div>
</section>
