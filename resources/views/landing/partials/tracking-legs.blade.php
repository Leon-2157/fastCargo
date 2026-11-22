@if($booking->shipmentLegs->isNotEmpty())
  <x-ui.card icon="route" title="Multi-Leg Hub Routing Chain" subtitle="Hub-Masked Public View">
    <div class="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-3">
      @foreach($booking->shipmentLegs as $leg)
        @php
          $mode = strtoupper((string) ($leg->transport_mode ?? 'SEA'));
          $modeIcon = match ($mode) {
              'AIR' => 'plane',
              'TRUCK', 'ROAD' => 'truck',
              default => 'ship',
          };
          $modeTone = match ($mode) {
              'AIR' => 'indigo',
              'TRUCK', 'ROAD' => 'amber',
              default => 'cyan',
          };
        @endphp
        <article class="fc-surface-elevated p-3.5 space-y-2.5">
          <div class="flex items-start justify-between gap-2">
            <span class="font-mono text-xs font-semibold text-ink-primary">
              #{{ $leg->sequence_order }} {{ $leg->leg_type }}
            </span>
            <x-ui.badge :status="$leg->status" size="xs" data-leg-status-id="{{ $leg->id }}">
              {{ $leg->status }}
            </x-ui.badge>
          </div>

          <div class="flex items-center justify-between gap-2 border-t border-border-subtle pt-2">
            <span class="font-mono text-xs text-ink-secondary break-words min-w-0">
              {{ $leg->from_hub_id }} &rarr; {{ $leg->to_hub_id }}
            </span>
            <x-ui.badge :tone="$modeTone" size="xs">
              <x-icon :name="$modeIcon" :size="12" />
              <span>{{ $mode }}</span>
            </x-ui.badge>
          </div>
        </article>
      @endforeach
    </div>
  </x-ui.card>
@endif
