@php
  $modes = $fleetSummary['modes'] ?? ['SEA' => 0, 'AIR' => 0, 'TRUCK' => 0];
  $statuses = $fleetSummary['statuses'] ?? ['in_transit' => 0, 'booked' => 0, 'on_hold' => 0];
  $modeCards = [
    'SEA' => ['label' => __('dashboard.sea'), 'icon' => 'ship', 'tone' => 'border-cyan-400/35 bg-cyan-400/10 text-cyan-200'],
    'AIR' => ['label' => __('dashboard.air'), 'icon' => 'plane', 'tone' => 'border-indigo-400/35 bg-indigo-400/10 text-indigo-200'],
    'TRUCK' => ['label' => __('dashboard.truck'), 'icon' => 'truck', 'tone' => 'border-amber-400/35 bg-amber-400/10 text-amber-200'],
  ];
@endphp

<section class="fc-glass-panel fc-spacex-frame flex h-full min-h-0 flex-col rounded-xl px-4 py-3 overflow-hidden" aria-label="{{ __('tracking.fleet_overview') }}">
  <span class="fc-corner-tl" aria-hidden="true"></span>
  <span class="fc-corner-tr" aria-hidden="true"></span>
  <span class="fc-corner-bl" aria-hidden="true"></span>
  <span class="fc-corner-br" aria-hidden="true"></span>

  <div data-strip-overview class="grid min-h-0 flex-1 grid-cols-1 gap-3 lg:grid-cols-12">
    <div class="flex min-h-0 flex-col justify-between gap-2 lg:col-span-4 lg:border-r lg:border-border-subtle lg:pr-4">
      <div class="flex items-center justify-between gap-2">
        <h2 class="font-display text-sm font-bold text-ink-primary">{{ __('tracking.fleet_overview') }}</h2>
        <span class="text-[11px] font-medium text-ink-muted">{{ __('tracking.click_to_focus') }}</span>
      </div>

      <div class="grid grid-cols-3 gap-2">
        @foreach ($modeCards as $modeKey => $meta)
          <button
            type="button"
            data-tracking-mode-filter="{{ $modeKey }}"
            aria-pressed="false"
            class="fc-surface-elevated flex flex-col justify-between gap-1 px-2.5 py-2 text-left transition hover:border-cyan-glow/50 aria-pressed:border-cyan-glow aria-pressed:bg-cyan-glow/12 cursor-pointer"
          >
            <span class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-ink-secondary">
              <span class="inline-flex size-5 items-center justify-center rounded border {{ $meta['tone'] }}">
                <x-icon :name="$meta['icon']" :size="12" />
              </span>
              {{ $meta['label'] }}
            </span>
            <strong class="font-display text-lg font-bold leading-none text-ink-primary tabular-nums">{{ $modes[$modeKey] ?? 0 }}</strong>
          </button>
        @endforeach
      </div>

      <div class="flex flex-wrap items-center gap-2 text-xs font-semibold tabular-nums">
        <span class="rounded-md border border-cyan-400/30 bg-cyan-400/10 px-2 py-0.5 text-cyan-200">{{ __('tracking.in_transit') }} · {{ $statuses['in_transit'] }}</span>
        <span class="rounded-md border border-border-subtle bg-surface-2/80 px-2 py-0.5 text-ink-secondary">{{ __('tracking.booked') }} · {{ $statuses['booked'] }}</span>
        <span class="rounded-md border {{ $statuses['on_hold'] > 0 ? 'border-amber-400/35 bg-amber-400/12 text-amber-200' : 'border-emerald-400/30 bg-emerald-400/10 text-emerald-200' }} px-2 py-0.5">{{ __('tracking.on_hold') }} · {{ $statuses['on_hold'] }}</span>
      </div>
    </div>

    <div class="flex min-h-0 flex-col gap-2 lg:col-span-8">
      <div class="flex items-center justify-between gap-2">
        <h2 class="font-display text-sm font-bold text-ink-primary">{{ __('tracking.recent_milestones') }}</h2>
        <span class="text-[11px] font-mono text-ink-muted tabular-nums">{{ count($recentMilestones) }}</span>
      </div>

      @if (count($recentMilestones) > 0)
        <div class="grid min-h-0 flex-1 grid-cols-1 gap-2 overflow-y-auto sm:grid-cols-2 xl:grid-cols-4">
          @foreach ($recentMilestones as $ms)
            <button
              type="button"
              data-milestone-focus="{{ $ms['booking_id'] }}"
              class="fc-surface-elevated flex flex-col justify-between gap-1.5 px-3 py-2 text-left transition hover:border-cyan-glow/55 hover:bg-surface-2/80 cursor-pointer"
            >
              <div class="flex items-center justify-between gap-2">
                <span class="truncate font-mono text-xs font-bold text-cyan-300 tabular-nums">{{ $ms['tracking_number'] }}</span>
                <time class="shrink-0 text-[11px] text-ink-muted tabular-nums">{{ $ms['time_human'] }}</time>
              </div>
              <p class="line-clamp-2 text-xs font-medium leading-snug text-ink-primary">{{ $ms['event_name'] }}</p>
            </button>
          @endforeach
        </div>
      @else
        <p class="my-auto text-xs text-ink-muted">{{ __('tracking.no_milestones') }}</p>
      @endif
    </div>
  </div>

  <div data-strip-focus hidden class="hidden flex min-h-0 flex-1 flex-col justify-between gap-2.5">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <div class="flex flex-wrap items-center gap-2 min-w-0">
        <strong data-focus-waybill class="font-mono text-sm font-bold text-cyan-glow tabular-nums"></strong>
        <span data-focus-status class="rounded border border-cyan-400/35 bg-cyan-400/12 px-2 py-0.5 font-mono text-[11px] font-semibold text-cyan-200"></span>
        <span data-focus-route class="truncate text-xs font-semibold text-ink-primary"></span>
        <span data-focus-progress class="rounded-md border border-border-subtle bg-surface-2 px-2 py-0.5 font-mono text-xs font-bold text-ink-primary tabular-nums"></span>
        <div data-focus-meta class="flex flex-wrap items-center gap-1.5"></div>
      </div>

      <div class="flex shrink-0 items-center gap-2">
        <button type="button" data-strip-show-all class="fc-dashboard-choice border border-border-subtle bg-surface-2/80">{{ __('tracking.show_all') }}</button>
        <a data-focus-detail-link href="#" class="fc-dashboard-pill-btn min-h-8 px-3 text-xs">{{ __('tracking.open_details') }}</a>
      </div>
    </div>

    <div data-focus-legs class="flex min-h-0 flex-1 items-center gap-2 overflow-x-auto pb-1"></div>
  </div>
</section>
