<x-ui.card icon="radar" title="Live Milestone Progression">
  <x-slot:actions>
    <span class="font-mono text-xs text-ink-muted">Timezone: Asia/Jakarta (WIB)</span>
  </x-slot:actions>

  @if($booking->trackingEvents->isNotEmpty())
    <ol class="relative border-l border-cyan-glow/30 ml-3 pl-6 space-y-5" role="list">
      @foreach($booking->trackingEvents as $index => $ev)
        @php
          $isLatest = ($index === 0);
        @endphp
        <li class="relative">
          <span
            aria-hidden="true"
            class="absolute -left-[33px] top-1 inline-flex h-4 w-4 items-center justify-center rounded-full border {{ $isLatest ? 'border-cyan-glow bg-cyan-deep shadow-glow-cyan' : 'border-cyan-glow/50 bg-surface-0' }}"
          >
            @if($isLatest)
              <span class="h-1.5 w-1.5 rounded-full bg-white"></span>
            @endif
          </span>

          <div class="rounded-xl border p-4 transition {{ $isLatest ? 'border-cyan-glow/45 bg-cyan-glow/10' : 'border-border-subtle bg-surface-2/60' }}">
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
