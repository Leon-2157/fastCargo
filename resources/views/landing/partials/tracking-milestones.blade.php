<x-ui.card icon="radar" title="Flight Trajectory Timeline" telemetryCode="TELEMETRY // MILESTONES">
  <x-slot:actions>
    <span class="fc-micro-label text-ink-muted">TZ // ASIA/JAKARTA (WIB)</span>
  </x-slot:actions>

  @if($booking->trackingEvents->isNotEmpty())
    <ol class="relative ml-3 pl-7 space-y-5 before:content-[''] before:absolute before:left-0 before:top-2 before:bottom-2 before:w-[2px] before:bg-gradient-to-b before:from-cyan-glow before:via-emerald-glow/65 before:to-border-subtle" role="list">
      @foreach($booking->trackingEvents as $index => $ev)
        @php
          $isLatest = ($index === 0);
          $statusNorm = strtoupper((string) $ev->current_status);
          $isCompleted = !$isLatest && in_array($statusNorm, ['DELIVERED', 'COMPLETED', 'CLEARED', 'ARRIVED_HUB', 'PAID'], true);
        @endphp
        <li class="relative">
          <span
            aria-hidden="true"
            class="absolute -left-[37px] top-2 inline-flex h-5 w-5 items-center justify-center rounded-full border {{ $isLatest ? 'border-cyan-glow bg-surface-0 shadow-glow-cyan' : ($isCompleted ? 'border-emerald-glow bg-emerald-glow/20' : 'border-border-subtle bg-surface-0/80') }}"
          >
            @if($isLatest)
              <span class="fc-beacon absolute inset-0 rounded-full bg-cyan-glow/75"></span>
              <span class="relative h-2 w-2 rounded-full bg-cyan-glow"></span>
            @elseif($isCompleted)
              <span class="h-2 w-2 rounded-full bg-emerald-glow"></span>
            @else
              <span class="h-1.5 w-1.5 rounded-full bg-ink-muted/50"></span>
            @endif
          </span>

          <div class="fc-surface-elevated fc-spacex-frame p-4 transition {{ $isLatest ? 'border-cyan-glow/55 shadow-glow-cyan' : ($isCompleted ? 'border-emerald-glow/30' : 'opacity-85') }}">
            <span class="fc-corner-tl" aria-hidden="true"></span>
            <span class="fc-corner-tr" aria-hidden="true"></span>
            <span class="fc-corner-bl" aria-hidden="true"></span>
            <span class="fc-corner-br" aria-hidden="true"></span>

            <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
              <div class="space-y-1.5 min-w-0">
                <h3 class="font-display text-sm sm:text-base font-semibold text-ink-primary">
                  {{ $ev->event_name }}
                </h3>
                <x-ui.badge :status="$ev->current_status" size="xs" :dot="$isLatest" :pulse="$isLatest">
                  {{ str_replace('_', ' ', $ev->current_status) }}
                </x-ui.badge>
              </div>
              <time class="font-mono text-xs text-ink-muted tabular-nums shrink-0">
                {{ $ev->event_timestamp ? \Carbon\Carbon::parse($ev->event_timestamp)->format('d M Y, H:i') : '' }} WIB
              </time>
            </div>

            <div class="mt-3 flex items-center gap-2 border-t border-border-subtle pt-2.5 text-xs text-ink-secondary">
              <x-icon name="map" :size="14" class="text-cyan-glow shrink-0" />
              <span>
                Hub Checkpoint: {{ $pubOriginHub?->city ?? 'ASEAN Hub' }} &rarr; {{ $pubDestHub?->city ?? 'Destination Hub' }} (Residential GPS Masked)
              </span>
            </div>
          </div>
        </li>
      @endforeach
    </ol>
  @else
    <x-ui.empty-state
      icon="clipboard"
      title="Booking Confirmed"
      description="Cargo booking logged. Awaiting container terminal gate-in and customs clearance."
    />
  @endif
</x-ui.card>
