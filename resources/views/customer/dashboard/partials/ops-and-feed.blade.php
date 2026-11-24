@php
    $summary = $dashboard['mode_sla'];
    $colors = ['SEA' => '#38bdf8', 'AIR' => '#a5b4fc', 'TRUCK' => '#34d399'];
    $offset = 0;
@endphp
<div class="grid h-full min-h-0 min-w-0 grid-cols-1 gap-3 overflow-hidden sm:grid-cols-2">
    <div class="flex min-h-0 min-w-0 flex-col gap-3">
        <section class="fc-glass-panel flex min-h-0 flex-1 flex-col justify-start gap-2 overflow-y-auto p-3" aria-labelledby="mode-title">
            <h2 id="mode-title" class="font-display text-sm font-semibold">{{ __('dashboard.mode_sla') }}</h2>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <svg viewBox="0 0 50 50" class="h-12 w-12 shrink-0 -rotate-90" aria-hidden="true">
                    <circle cx="25" cy="25" r="20" fill="none" stroke="#334155" stroke-width="6"/>
                    @foreach ($summary['modes'] as $mode => $values)
                        <circle cx="25" cy="25" r="20" fill="none" pathLength="100" stroke="{{ $colors[$mode] }}" stroke-width="6"
                            stroke-dasharray="{{ $values['pct'] }} {{ 100 - $values['pct'] }}" stroke-dashoffset="{{ -$offset }}"/>
                        @php($offset += $values['pct'])
                    @endforeach
                </svg>
                <ul class="text-xs text-ink-secondary">
                    @foreach ($summary['modes'] as $mode => $values)
                        <li class="flex items-center gap-1"><span class="size-2 rounded-full" style="background: {{ $colors[$mode] }}"></span>
                            {{ __('dashboard.'.strtolower($mode)) }} <span class="ml-auto pl-1 tabular-nums">{{ $values['pct'] }}%</span></li>
                    @endforeach
                </ul>
            </div>
            <p class="text-xs">{{ __('dashboard.on_time') }} <strong>{{ $summary['sla']['on_time_pct'] === null ? '—' : $summary['sla']['on_time_pct'].'%' }}</strong></p>
            @if (!$summary['sla']['delivered_count']) <p class="text-xs text-ink-muted">{{ __('dashboard.no_history') }}</p> @endif
        </section>
        <section class="fc-glass-panel min-h-0 flex-1 overflow-y-auto p-3" aria-labelledby="actions-title">
            <h2 id="actions-title" class="font-display text-sm font-semibold">{{ __('dashboard.actions') }}</h2>
            @forelse ($dashboard['next_actions'] as $action)
                <div class="flex flex-wrap items-center justify-between gap-x-2 border-b border-border-subtle last:border-0">
                    <span class="min-w-0 text-xs"><strong class="block break-all">{{ $action['title'] }}</strong><span class="text-ink-muted">{{ $action['subtitle'] }}</span></span>
                    <a class="fc-dashboard-link" href="{{ $action['cta_url'] }}">{{ $action['cta_label'] }}</a>
                </div>
            @empty
                <p class="mt-3 flex items-start gap-2 text-xs text-ink-secondary"><x-icon name="check" :size="16" class="text-emerald-300" />{{ __('dashboard.all_clear') }}</p>
            @endforelse
        </section>
    </div>
    <section class="fc-glass-panel flex min-h-0 min-w-0 flex-col overflow-hidden p-3" aria-labelledby="activity-title">
        <header class="flex flex-wrap items-center justify-between gap-x-2">
            <h2 id="activity-title" class="font-display text-sm font-semibold">{{ __('dashboard.activity') }}</h2>
            @if ($dashboard['unread_notification_count'])
                <form data-read-feed method="post" action="{{ route('customer.notifications.read-all') }}">
                    @csrf
                    <button type="submit" class="fc-dashboard-link">{{ __('dashboard.mark_read') }}</button>
                </form>
                <p hidden data-read-error role="alert" class="text-xs text-amber-300">{{ __('dashboard.read_error') }}</p>
            @endif
        </header>
        <ul class="mt-1 min-h-0 flex-1 divide-y divide-border-subtle overflow-y-auto">
            @forelse ($dashboard['activity_feed'] as $event)
                <li><a href="{{ $event['href'] }}" class="block min-h-11 py-2 text-xs hover:text-cyan-300">
                    @if ($event['unread'])
                        <span data-unread-dot class="inline-block size-2 rounded-full bg-cyan-400"><span class="sr-only">{{ __('dashboard.unread') }}</span></span>
                    @endif
                    <strong>{{ $event['title'] }}</strong>
                    <span class="block break-words text-ink-secondary">{{ $event['subtitle'] }}</span>
                    <time datetime="{{ $event['occurred_at_iso'] }}" class="text-ink-muted">{{ $event['occurred_at_human'] }}</time>
                </a></li>
            @empty
                <li class="py-3 text-xs text-ink-muted">{{ __('dashboard.no_activity') }}</li>
            @endforelse
        </ul>
    </section>
</div>
