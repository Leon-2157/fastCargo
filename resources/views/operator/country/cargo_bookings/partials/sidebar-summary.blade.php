<x-ui.card title="Consignment Summary" icon="box">
  <dl class="space-y-3 text-xs">
    <div class="fc-surface-elevated p-3 flex items-center justify-between gap-2">
      <dt class="text-ink-muted">Shipper</dt>
      <dd class="font-semibold text-ink-primary text-right">{{ $booking->shipper?->name ?? 'Customer' }}</dd>
    </div>
    <div class="fc-surface-elevated p-3 flex items-center justify-between gap-2">
      <dt class="text-ink-muted">Tier &amp; Cargo</dt>
      <dd class="font-semibold text-ink-primary text-right">{{ $booking->service_tier }} &bull; {{ $booking->cargo_type }}</dd>
    </div>
    <div class="fc-surface-elevated p-3 flex items-center justify-between gap-2">
      <dt class="text-ink-muted">Load</dt>
      <dd class="font-mono tabular-nums font-semibold text-cyan-glow text-right">
        {{ number_format((float) $booking->total_weight_kg, 2) }} kg / {{ number_format((float) $booking->total_volume_cbm, 4) }} cbm
      </dd>
    </div>
    <div class="fc-surface-elevated p-3 space-y-1">
      <dt class="text-ink-muted">Pickup Address</dt>
      <dd class="text-ink-secondary break-words">{{ $booking->origin_address ?: ($originHub?->name ?? '-') }}</dd>
    </div>
    <div class="fc-surface-elevated p-3 space-y-1">
      <dt class="text-ink-muted">Delivery Address</dt>
      <dd class="text-ink-secondary break-words">{{ $booking->destination_address ?: ($destHub?->name ?? '-') }}</dd>
    </div>
  </dl>
</x-ui.card>

<x-ui.card title="Milestone Timeline" icon="clipboard" padding="p-4">
  <div class="max-h-[360px] overflow-y-auto space-y-3 pr-1">
    @forelse($booking->trackingEvents as $ev)
      <div class="rounded-xl border border-border-subtle bg-surface-2/60 p-3 space-y-1.5">
        <div class="flex items-center justify-between gap-2">
          <x-ui.badge :status="$ev->current_status" size="xs">{{ $ev->current_status }}</x-ui.badge>
          <span class="font-mono text-[11px] tabular-nums text-ink-muted">
            {{ \Carbon\Carbon::parse($ev->event_timestamp)->format('d M, H:i') }}
          </span>
        </div>
        <div class="text-xs font-semibold text-ink-primary">{{ $ev->event_name }}</div>
      </div>
    @empty
      <x-ui.empty-state
        icon="clipboard"
        title="No events logged yet"
        description="No tracking events logged yet for this consignment."
      />
    @endforelse
  </div>
</x-ui.card>
