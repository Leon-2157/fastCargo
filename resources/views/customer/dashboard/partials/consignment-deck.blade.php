<section class="fc-glass-panel flex h-full min-h-0 min-w-0 flex-col overflow-hidden p-3" aria-labelledby="deck-title">
    <header class="flex flex-wrap items-center justify-between gap-x-2">
        <h2 id="deck-title" class="font-display text-base font-semibold">{{ __('dashboard.deck') }}</h2>
        <a class="fc-dashboard-link" href="{{ route('customer.bookings.index') }}">{{ __('dashboard.view_all') }}</a>
    </header>
    @if ($dashboard['consignments'])
        <div class="mb-2 flex flex-wrap items-center justify-between gap-1.5">
            <div role="group" aria-label="{{ __('dashboard.tier') }}">
                @foreach (['all' => __('dashboard.all'), 'EXPRESS' => 'Express', 'REGULAR' => 'Regular'] as $key => $label)
                    <button type="button" class="fc-dashboard-choice" data-tier="{{ $key }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </div>
            <input type="search" data-deck-search class="fc-input min-h-11 min-w-0 flex-1 basis-32 text-xs" aria-label="{{ __('dashboard.search') }}" placeholder="{{ __('dashboard.search') }}">
        </div>
        <ul class="min-h-0 flex-1 space-y-2 overflow-y-auto pr-1">
            @foreach ($dashboard['consignments'] as $row)
                <li data-waybill="{{ $row['id'] }}" data-service="{{ $row['service_tier'] }}" data-search="{{ $row['search_haystack'] }}"
                    class="relative flex min-w-0 items-center gap-2 rounded-lg border border-border-subtle bg-surface-2 px-2.5 py-2">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            @if ($row['trackable'])
                                <button type="button" data-cockpit-focus-map="customerCockpitMap" data-cockpit-item-id="{{ $row['id'] }}"
                                    data-cockpit-layer="all" aria-pressed="false" aria-label="{{ __('dashboard.focus') }} · {{ $row['tracking_number'] }}"
                                    class="font-mono text-xs font-semibold break-all after:absolute after:inset-0 after:rounded-lg">{{ $row['tracking_number'] }}</button>
                            @else
                                <span class="font-mono text-xs font-semibold break-all">{{ $row['tracking_number'] }}</span>
                            @endif
                            <x-ui.badge :tone="$row['service_tier'] === 'EXPRESS' ? 'indigo' : 'cyan'" size="xs">{{ $row['service_tier'] }}</x-ui.badge>
                            <x-ui.badge :tone="$row['status_tone']" size="xs">{{ str_replace('_', ' ', $row['cargo_status']) }}</x-ui.badge>
                        </div>
                        <div class="mt-1.5 flex flex-wrap items-center gap-x-2 text-xs text-ink-secondary">
                            <span class="flex min-w-0 flex-1 basis-32 items-center gap-1">
                                <x-icon :name="['SEA' => 'ship', 'AIR' => 'plane', 'TRUCK' => 'truck'][$row['transport_mode']]" :size="14" />
                                <span data-live-location>{{ $row['realtime_location'] }}</span>
                            </span>
                            <span class="h-1.5 w-12 overflow-hidden rounded bg-surface-3" aria-hidden="true">
                                <span data-progress-bar class="block h-full {{ ['emerald' => 'bg-emerald-400', 'amber' => 'bg-amber-400', 'cyan' => 'bg-cyan-400'][$row['status_tone']] }}" style="width: {{ $row['progress_pct'] }}%"></span>
                            </span>
                            <span data-live-progress class="tabular-nums">{{ $row['progress_pct'] }}%</span>
                        </div>
                    </div>
                    <a href="{{ $row['detail_url'] }}" class="fc-dashboard-link relative z-10" aria-label="{{ __('dashboard.detail') }} · {{ $row['tracking_number'] }}">{{ __('dashboard.detail') }}</a>
                </li>
            @endforeach
        </ul>
        <div hidden data-no-matches class="py-3 text-center text-sm">
            <p role="status">{{ __('dashboard.no_matches') }}</p>
            <button type="button" class="fc-dashboard-link" data-reset>{{ __('dashboard.reset') }}</button>
        </div>
    @else
        <div class="my-auto py-4 text-center text-sm text-ink-secondary">
            <p>{{ __('dashboard.no_bookings') }}</p>
            <a class="fc-dashboard-link" href="{{ route('customer.bookings.create') }}">{{ __('dashboard.create') }}</a>
        </div>
    @endif
</section>
