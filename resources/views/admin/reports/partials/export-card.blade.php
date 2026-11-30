@php
  $iconBadgeTone = match ($buttonVariant ?? 'primary') {
    'emerald' => 'bg-emerald-400/15 border-emerald-400/30 text-emerald-300',
    'secondary' => 'bg-indigo-400/15 border-indigo-400/30 text-indigo-300',
    'amber' => 'bg-amber-400/15 border-amber-400/30 text-amber-300',
    'danger' => 'bg-rose-400/15 border-rose-400/30 text-rose-300',
    default => 'bg-sky-400/15 border-sky-400/30 text-sky-300',
  };
@endphp

<article class="adm-panel p-4 flex flex-col justify-between gap-3 min-w-0 h-full">
  <div class="space-y-2 min-w-0">
    <div class="flex items-start justify-between gap-2.5 min-w-0">
      <div class="flex items-center gap-2.5 min-w-0">
        <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border {{ $iconBadgeTone }}">
          <x-icon :name="$icon" :size="16" />
        </span>
        <h2 class="font-display text-sm font-semibold text-slate-50 leading-snug m-0 min-w-0">{{ $title }}</h2>
      </div>
      <x-ui.badge tone="slate" size="xs" class="font-mono tabular-nums shrink-0">{{ $badge }}</x-ui.badge>
    </div>

    <p class="text-xs text-slate-400 leading-relaxed">{{ $description }}</p>
  </div>

  <form action="{{ route('admin.reports.export', ['category' => $category]) }}" method="GET" class="flex flex-col gap-2.5 flex-1 justify-end min-w-0">
    <div class="min-w-0">
      <div class="fc-micro-label mb-1.5">{{ __('Quick Presets') }}</div>
      <div class="grid grid-cols-2 gap-1.5" role="group" aria-label="{{ __(':title quick presets', ['title' => $title]) }}">
        @foreach($presets as $presetKey => $presetLabel)
          <x-ui.button
            type="submit"
            name="preset"
            value="{{ $presetKey }}"
            variant="secondary"
            size="sm"
            class="w-full px-2.5 sm:min-h-[36px] text-xs"
            onclick="const f = this.form; if (f) { f.querySelectorAll('input[type=date]').forEach((el) => { el.value = ''; }); }"
          >
            {{ $presetLabel }}
          </x-ui.button>
        @endforeach
      </div>
    </div>

    @if(!empty($withDates))
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 min-w-0">
        <x-ui.input
          :id="$category . 'StartDate'"
          type="date"
          name="start_date"
          :label="__('Start Date')"
          class="sm:min-h-[38px] text-xs"
        />
        <x-ui.input
          :id="$category . 'EndDate'"
          type="date"
          name="end_date"
          :label="__('End Date')"
          class="sm:min-h-[38px] text-xs"
        />
      </div>
    @endif

    @if($filterType === 'select')
      <x-ui.select
        :id="$filterId"
        name="status"
        :label="$filterLabel"
        :options="$filterOptions"
        class="sm:min-h-[38px] text-xs"
      />
    @else
      <x-ui.input
        :id="$filterId"
        name="status"
        :label="$filterLabel"
        :placeholder="$filterPlaceholder ?? ''"
        :list="$filterList ?? null"
        class="sm:min-h-[38px] text-xs"
      />
    @endif

    <x-ui.button type="submit" :variant="$buttonVariant" size="sm" class="w-full sm:min-h-[38px] mt-0.5">
      {{ $buttonLabel }}
    </x-ui.button>
  </form>
</article>
