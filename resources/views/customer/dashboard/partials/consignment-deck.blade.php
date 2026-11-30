<section class="fc-glass-panel flex h-full min-h-0 min-w-0 flex-col overflow-hidden p-4" aria-labelledby="deck-title">
    <header class="mb-2.5 flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2">
            <h2 id="deck-title" class="font-display text-base font-bold text-ink-primary">{{ __('dashboard.deck') }}</h2>
            <span class="rounded-md border border-slate-200 bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-700 tabular-nums">{{ count($dashboard['consignments']) }}</span>
        </div>
        <a class="fc-dashboard-link" href="{{ route('customer.bookings.index') }}">{{ __('dashboard.view_all') }}</a>
    </header>

    @if ($dashboard['consignments'])
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <div class="inline-flex rounded-lg border border-slate-200 bg-slate-100 p-0.5" role="group" aria-label="{{ __('dashboard.tier') }}">
                @foreach (['all' => __('dashboard.all'), 'EXPRESS' => __('Express'), 'REGULAR' => __('Regular')] as $key => $label)
                    <button type="button" class="fc-dashboard-choice" data-tier="{{ $key }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </div>
            <input type="search" data-deck-search class="fc-input min-h-9 min-w-0 flex-1 basis-40 py-1.5 text-sm" aria-label="{{ __('dashboard.search') }}" placeholder="{{ __('dashboard.search') }}">
        </div>

        <ul class="min-h-0 flex-1 space-y-2.5 overflow-y-auto pr-1">
            @foreach ($dashboard['consignments'] as $row)
                <li data-waybill="{{ $row['id'] }}" data-service="{{ $row['service_tier'] }}" data-search="{{ $row['search_haystack'] }}"
                    class="relative flex min-w-0 items-center gap-3 rounded-xl border border-slate-200 bg-slate-50/80 px-3.5 py-2.5 transition hover:border-blue-300 hover:bg-blue-50/50">
                    <div class="min-w-0 flex-1 space-y-1.5">
                        <div class="flex flex-wrap items-center gap-2">
                            @if ($row['trackable'])
                                <button type="button" data-cockpit-focus-map="customerCockpitMap" data-cockpit-item-id="{{ $row['id'] }}"
                                    data-cockpit-layer="all" aria-pressed="false" aria-label="{{ __('dashboard.focus') }} · {{ $row['tracking_number'] }}"
                                    class="font-mono text-sm font-bold text-ink-primary break-all after:absolute after:inset-0 after:rounded-xl">{{ $row['tracking_number'] }}</button>
                            @else
                                <span class="font-mono text-sm font-bold text-ink-primary break-all">{{ $row['tracking_number'] }}</span>
                            @endif
                            <x-ui.badge :tone="$row['service_tier'] === 'EXPRESS' ? 'indigo' : 'cyan'" size="xs">{{ __($row['service_tier']) }}</x-ui.badge>
                            <x-ui.badge :tone="$row['status_tone']" size="xs">{{ __(str_replace('_', ' ', (string) $row['cargo_status'])) }}</x-ui.badge>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                            <div class="flex min-w-0 flex-1 items-center gap-2 text-[13px] text-ink-primary">
                                <x-icon :name="['SEA' => 'ship', 'AIR' => 'plane', 'TRUCK' => 'truck'][$row['transport_mode']]" :size="15" class="text-blue-700" />
                                <span data-live-location class="font-medium truncate">{{ $row['realtime_location'] }}</span>
                                @if (!empty($row['corridor']))
                                    <span class="hidden xl:inline text-xs text-ink-muted truncate">· {{ $row['corridor'] }}</span>
                                @endif
                            </div>

                            <div class="flex shrink-0 items-center gap-2">
                                <span class="h-2 w-24 overflow-hidden rounded-full bg-slate-200" aria-hidden="true">
                                    <span data-progress-bar class="block h-full rounded-full {{ ['emerald' => 'bg-emerald-600', 'amber' => 'bg-amber-600', 'cyan' => 'bg-blue-600', 'indigo' => 'bg-indigo-600', 'crimson' => 'bg-rose-600'][$row['status_tone']] ?? 'bg-blue-600' }}" style="width: {{ $row['progress_pct'] }}%"></span>
                                </span>
                                <span data-live-progress class="w-9 text-right text-[13px] font-semibold text-ink-primary tabular-nums">{{ $row['progress_pct'] }}%</span>
                            </div>
                        </div>
                    </div>

                    <a href="{{ $row['detail_url'] }}" class="fc-dashboard-pill-btn relative z-10" aria-label="{{ __('dashboard.detail') }} · {{ $row['tracking_number'] }}">{{ __('dashboard.detail') }}</a>
                </li>
            @endforeach
        </ul>

        <div hidden data-no-matches class="my-auto py-4 text-center text-sm text-ink-secondary">
            <p role="status">{{ __('dashboard.no_matches') }}</p>
            <button type="button" class="fc-dashboard-pill-btn mt-2" data-reset>{{ __('dashboard.reset') }}</button>
        </div>
    @else
        <div class="my-auto py-4 text-center text-sm text-ink-secondary">
            <p>{{ __('dashboard.no_bookings') }}</p>
            <a class="fc-dashboard-pill-btn mt-2" href="{{ route('customer.bookings.create') }}">{{ __('dashboard.create') }}</a>
        </div>
    @endif
</section>
