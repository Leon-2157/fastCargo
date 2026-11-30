@if ($booking->total_distance_km !== null)
  <p class="text-sm text-ink-primary">{{ __('booking.total_distance', ['km' => number_format((float) $booking->total_distance_km, 2)]) }}</p>
@endif
@if($booking->shipmentLegs->isNotEmpty())
  <x-ui.card icon="route" :title="__('tracking.multi_leg_title')" :subtitle="__('tracking.multi_leg_subtitle')" :telemetryCode="__('TRAJECTORY // LEGS')">
    <div class="relative grid grid-cols-1 gap-3.5 md:grid-cols-2 lg:grid-cols-3">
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
          $legStatus = strtoupper((string) $leg->status);
          $isCompleted = $legStatus === 'COMPLETED';
          $isTransit = $legStatus === 'IN_TRANSIT';
        @endphp
        <article class="fc-surface-elevated fc-spacex-frame p-3.5 space-y-3 {{ $isTransit ? 'border-cyan-glow/55 shadow-glow-cyan' : ($isCompleted ? 'border-emerald-glow/40' : '') }}">
          <span class="fc-corner-tl" aria-hidden="true"></span>
          <span class="fc-corner-tr" aria-hidden="true"></span>
          <span class="fc-corner-bl" aria-hidden="true"></span>
          <span class="fc-corner-br" aria-hidden="true"></span>

          <div class="flex items-start justify-between gap-2">
            <span class="font-mono text-xs font-semibold text-ink-primary flex items-center gap-2">
              <span class="relative flex h-2.5 w-2.5 shrink-0 items-center justify-center" aria-hidden="true">
                @if($isTransit)
                  <span class="fc-beacon absolute inset-0 rounded-full bg-cyan-glow"></span>
                  <span class="relative h-2 w-2 rounded-full bg-cyan-glow"></span>
                @elseif($isCompleted)
                  <span class="h-2 w-2 rounded-full bg-emerald-glow shadow-[0_0_8px_#10B981]"></span>
                @else
                  <span class="h-2 w-2 rounded-full bg-ink-muted/45"></span>
                @endif
              </span>
              <span>#{{ $leg->sequence_order }} {{ __(ucwords(strtolower(str_replace('_', ' ', (string) $leg->leg_type)))) }}</span>
            </span>
            <x-ui.badge :status="$leg->status" size="xs" data-leg-status-id="{{ $leg->id }}">
              {{ __(str_replace('_', ' ', (string) $leg->status)) }}
            </x-ui.badge>
          </div>

          <div class="relative flex items-center justify-between gap-2 pt-1" aria-hidden="true">
            <span class="h-1.5 w-1.5 rounded-full {{ $isCompleted || $isTransit ? 'bg-emerald-glow' : 'bg-ink-muted/40' }}"></span>
            <span class="h-[2px] flex-1 {{ $isCompleted ? 'bg-emerald-glow/75' : ($isTransit ? 'bg-gradient-to-r from-emerald-glow via-cyan-glow to-cyan-glow/30' : 'bg-border-subtle') }}"></span>
            <span class="h-1.5 w-1.5 rounded-full {{ $isCompleted ? 'bg-emerald-glow' : ($isTransit ? 'bg-cyan-glow' : 'bg-ink-muted/40') }}"></span>
          </div>

          <div class="flex items-center justify-between gap-2 border-t border-border-subtle pt-2">
            <span class="font-mono text-xs text-ink-secondary break-words min-w-0">
              {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->formatHubLabel($leg->fromHub) ?: __('Pickup') }} &rarr; {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->formatHubLabel($leg->toHub) ?: __('Delivery') }}{{ $leg->distance_km === null ? '' : ' · '.number_format((float) $leg->distance_km, 2).' km' }}
            </span>
            <x-ui.badge :tone="$modeTone" size="xs">
              <x-icon :name="$modeIcon" :size="12" />
              <span>{{ __($mode) }}</span>
            </x-ui.badge>
          </div>
        </article>
      @endforeach
    </div>
  </x-ui.card>
@endif
