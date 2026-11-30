@php
    $summary = $dashboard['mode_sla'];
    $colors = ['SEA' => '#1D4ED8', 'AIR' => '#4338CA', 'TRUCK' => '#047857'];
    $offset = 0;
    $slaPct = $summary['sla']['on_time_pct'];
    $actionContainers = ['crimson' => 'border-rose-200 bg-rose-50/60', 'amber' => 'border-amber-200 bg-amber-50/60', 'cyan' => 'border-blue-200 bg-blue-50/60'];
    $actionBadges = ['crimson' => 'border-rose-200 bg-rose-50 text-rose-700', 'amber' => 'border-amber-200 bg-amber-50 text-amber-800', 'cyan' => 'border-blue-200 bg-blue-50 text-blue-700'];
    $actionButtons = ['crimson' => 'border-transparent bg-[#BE123C] text-white hover:bg-[#9F1239]', 'amber' => 'border-transparent bg-[#B45309] text-white hover:bg-[#92400E]', 'cyan' => 'border-transparent bg-[#1D4ED8] text-white hover:bg-[#1E40AF]'];
@endphp
<div class="grid h-full min-h-0 min-w-0 grid-cols-1 gap-3 overflow-hidden sm:grid-cols-2">
    <div class="flex min-h-0 min-w-0 flex-col gap-3">
        <section class="fc-glass-panel flex min-h-0 flex-1 flex-col justify-between gap-2.5 overflow-y-auto px-4 py-3" aria-labelledby="mode-title">
            <h2 id="mode-title" class="font-display text-base font-bold text-ink-primary">{{ __('dashboard.mode_sla') }}</h2>

            <div class="flex items-center gap-4 my-auto">
                <div class="relative size-24 shrink-0">
                    <svg viewBox="0 0 100 100" class="size-full -rotate-90" aria-hidden="true">
                        <circle cx="50" cy="50" r="38" fill="none" stroke="#E2E8F0" stroke-width="11"/>
                        @foreach ($summary['modes'] as $mode => $values)
                            @if ($values['pct'] > 0)
                                <circle cx="50" cy="50" r="38" fill="none" pathLength="100" stroke="{{ $colors[$mode] }}" stroke-width="11"
                                    stroke-dasharray="{{ $values['pct'] }} {{ 100 - $values['pct'] }}" stroke-dashoffset="{{ -$offset }}"/>
                                @php($offset += $values['pct'])
                            @endif
                        @endforeach
                    </svg>
                    <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center">
                        <span class="font-display text-xl font-bold leading-none text-ink-primary tabular-nums">{{ $summary['total_valid'] }}</span>
                        <span class="mt-0.5 text-[10px] font-semibold uppercase tracking-wider text-ink-muted">{{ __('dashboard.total') }}</span>
                    </div>
                </div>

                <ul class="min-w-0 flex-1 space-y-2">
                    @foreach ($summary['modes'] as $mode => $values)
                        <li class="space-y-1">
                            <div class="flex items-center justify-between gap-2 text-[13px]">
                                <span class="flex items-center gap-1.5 font-medium text-ink-primary">
                                    <span class="size-2.5 rounded-full" style="background: {{ $colors[$mode] }}"></span>
                                    {{ __('dashboard.'.strtolower($mode)) }}
                                </span>
                                <span class="font-semibold text-ink-secondary tabular-nums">{{ $values['count'] }} · {{ $values['pct'] }}%</span>
                            </div>
                            <div class="h-1.5 w-full overflow-hidden rounded-full bg-slate-200">
                                <div class="h-full rounded-full" style="width: {{ $values['pct'] }}%; background: {{ $colors[$mode] }}"></div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>

            <div class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                <div class="min-w-0">
                    <p class="text-[13px] font-semibold text-ink-primary">{{ __('dashboard.on_time') }}</p>
                    <p class="text-xs text-ink-muted truncate">
                        @if ($summary['sla']['delivered_count'])
                            {{ __('dashboard.on_time_ratio', ['on_time' => $summary['sla']['on_time_count'], 'total' => $summary['sla']['delivered_count']]) }}
                        @else
                            {{ __('dashboard.no_history') }}
                        @endif
                    </p>
                </div>
                <strong @class([
                    'font-display text-lg font-bold tabular-nums shrink-0 rounded-lg border px-2.5 py-0.5',
                    'border-emerald-200 bg-emerald-50 text-emerald-700' => $slaPct !== null && $slaPct >= 85,
                    'border-amber-200 bg-amber-50 text-amber-800' => $slaPct !== null && $slaPct < 85,
                    'border-slate-200 bg-slate-100 text-slate-600' => $slaPct === null,
                ])>{{ $slaPct === null ? '-' : $slaPct.'%' }}</strong>
            </div>
        </section>

        <section class="fc-glass-panel flex min-h-0 flex-1 flex-col gap-2.5 overflow-y-auto px-4 py-3" aria-labelledby="actions-title">
            <div class="flex items-center justify-between gap-2">
                <h2 id="actions-title" class="font-display text-base font-bold text-ink-primary">{{ __('dashboard.actions') }}</h2>
                @if (count($dashboard['next_actions']) > 0)
                    <span class="rounded-md border border-amber-200 bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-800 tabular-nums">{{ count($dashboard['next_actions']) }}</span>
                @endif
            </div>

            <div class="flex flex-1 flex-col justify-between gap-2">
                @forelse ($dashboard['next_actions'] as $action)
                    <div class="rounded-xl border {{ $actionContainers[$action['tone']] ?? $actionContainers['cyan'] }} flex items-center justify-between gap-3 px-3 py-2.5">
                        <div class="min-w-0 space-y-0.5">
                            <div class="flex items-center gap-1.5">
                                <span class="rounded border px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wider {{ $actionBadges[$action['tone']] ?? $actionBadges['cyan'] }}">{{ $action['badge'] ?? __(str_replace('_', ' ', (string) $action['kind'])) }}</span>
                                <strong class="truncate font-mono text-[13px] font-bold text-ink-primary">{{ $action['title'] }}</strong>
                            </div>
                            <p class="truncate text-xs font-medium text-ink-secondary">{{ $action['subtitle'] }}</p>
                        </div>
                        <a class="inline-flex min-h-9 shrink-0 items-center justify-center rounded-lg border px-3 text-xs font-semibold shadow-xs transition {{ $actionButtons[$action['tone']] ?? $actionButtons['cyan'] }}" href="{{ $action['cta_url'] }}">{{ $action['cta_label'] }}</a>
                    </div>
                @empty
                    <p class="my-auto flex items-center gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-3 text-sm font-medium text-emerald-800">
                        <x-icon name="check" :size="18" class="text-emerald-700" />
                        <span>{{ __('dashboard.all_clear') }}</span>
                    </p>
                @endforelse

                @if (count($dashboard['next_actions']) === 1)
                    <p class="flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-medium text-slate-600">
                        <x-icon name="check" :size="14" class="text-emerald-700" />
                        <span>{{ __('dashboard.no_other_actions') }}</span>
                    </p>
                @endif
            </div>
        </section>
    </div>

    <section class="fc-glass-panel flex min-h-0 min-w-0 flex-col overflow-hidden px-4 py-3" aria-labelledby="activity-title">
        <header class="mb-2 flex flex-wrap items-center justify-between gap-2">
            <h2 id="activity-title" class="font-display text-base font-bold text-ink-primary">{{ __('dashboard.activity') }}</h2>
            @if ($dashboard['unread_notification_count'])
                <form data-read-feed method="post" action="{{ route('customer.notifications.read-all') }}">
                    @csrf
                    <button type="submit" class="fc-dashboard-link">{{ __('dashboard.mark_read') }}</button>
                </form>
                <p hidden data-read-error role="alert" class="w-full text-xs font-medium text-rose-700">{{ __('dashboard.read_error') }}</p>
            @endif
        </header>

        <ul class="min-h-0 flex-1 divide-y divide-border-subtle overflow-y-auto pr-1 pb-14">
            @forelse ($dashboard['activity_feed'] as $event)
                @php($isNote = $event['source'] === 'notification')
                <li>
                    <a href="{{ $event['href'] }}" class="flex min-h-11 items-start gap-2.5 rounded-lg px-1.5 py-2.5 transition hover:bg-slate-50">
                        <span @class([
                            'mt-0.5 inline-flex size-8 shrink-0 items-center justify-center rounded-lg border',
                            'border-blue-200 bg-blue-50 text-blue-700' => $isNote,
                            'border-indigo-200 bg-indigo-50 text-indigo-700' => ! $isNote,
                        ])>
                            <x-icon :name="$isNote ? 'bell' : 'route'" :size="15" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-start justify-between gap-2">
                                <strong class="text-[13px] font-semibold leading-snug text-ink-primary">
                                    @if ($event['unread'])
                                        <span data-unread-dot class="mr-1 inline-block size-2 rounded-full bg-blue-600 align-middle"><span class="sr-only">{{ __('dashboard.unread') }}</span></span>
                                    @endif
                                    {{ $event['title'] }}
                                </strong>
                                <time datetime="{{ $event['occurred_at_iso'] }}" class="shrink-0 text-[11px] font-medium text-ink-muted tabular-nums">{{ $event['occurred_at_human'] }}</time>
                            </div>
                            <span class="mt-0.5 block break-words text-xs text-ink-secondary">{{ $event['subtitle'] }}</span>
                        </div>
                    </a>
                </li>
            @empty
                <li class="py-4 text-sm text-ink-muted">{{ __('dashboard.no_activity') }}</li>
            @endforelse
        </ul>
    </section>
</div>
