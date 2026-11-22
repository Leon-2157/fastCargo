<x-ui.card :title="$title" :icon="$icon" class="h-full flex flex-col justify-between">
  <x-slot:actions>
    <x-ui.badge tone="slate" size="xs" class="font-mono tabular-nums">{{ $badge }}</x-ui.badge>
  </x-slot:actions>

  <div class="space-y-4">
    <p class="text-xs text-ink-secondary leading-relaxed">{{ $description }}</p>

    <form action="{{ route('admin.reports.export', ['category' => $category]) }}" method="GET" class="space-y-4">
      <div>
        <div class="fc-label">Quick Presets</div>
        <div class="grid grid-cols-2 sm:grid-cols-{{ count($presets) }} gap-2" role="group" aria-label="{{ $title }} quick presets">
          @foreach($presets as $presetKey => $presetLabel)
            <x-ui.button type="submit" name="preset" value="{{ $presetKey }}" variant="secondary" size="sm" class="w-full">
              {{ $presetLabel }}
            </x-ui.button>
          @endforeach
        </div>
      </div>

      @if(!empty($withDates))
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <x-ui.input
            :id="$category . 'StartDate'"
            type="date"
            name="start_date"
            label="Start Date"
          />
          <x-ui.input
            :id="$category . 'EndDate'"
            type="date"
            name="end_date"
            label="End Date"
          />
        </div>
      @endif

      @if($filterType === 'select')
        <x-ui.select
          :id="$filterId"
          name="status"
          :label="$filterLabel"
          :options="$filterOptions"
        />
      @else
        <x-ui.input
          :id="$filterId"
          name="status"
          :label="$filterLabel"
          :placeholder="$filterPlaceholder ?? ''"
        />
      @endif

      <x-ui.button type="submit" :variant="$buttonVariant" size="md" class="w-full">
        {{ $buttonLabel }}
      </x-ui.button>
    </form>
  </div>
</x-ui.card>
