<x-ui.card title="Escalation Ticket Details" icon="alert">
  <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-4">
    <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
      <div class="text-[11px] font-semibold uppercase tracking-wider text-ink-muted">Incident Category</div>
      <div class="mt-1 font-semibold text-[#FDA4AF]">{{ str_replace('_', ' ', $incident->incident_type) }}</div>
    </div>

    <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
      <div class="text-[11px] font-semibold uppercase tracking-wider text-ink-muted">Requested Emergency Cost</div>
      <div class="mt-1 font-mono font-semibold text-ink-primary tabular-nums">
        @if($incident->requested_amount > 0)
          IDR {{ number_format($incident->requested_amount, 0, ',', '.') }}
        @else
          No Financial Disbursement
        @endif
      </div>
    </div>
  </div>

  <dl class="space-y-3 text-xs">
    <div class="flex items-center justify-between gap-2 border-b border-border-subtle pb-2">
      <dt class="text-ink-muted">Ticket Reference</dt>
      <dd class="font-mono font-bold text-cyan-glow">{{ $incident->incident_ticket_no }}</dd>
    </div>

    <div class="flex items-start justify-between gap-2 border-b border-border-subtle pb-2">
      <dt class="text-ink-muted">Reporting Officer</dt>
      <dd class="text-right">
        <div class="font-semibold text-ink-primary">{{ $incident->reporter?->user?->name ?? 'Terminal Field Officer' }}</div>
        <div class="text-ink-muted">{{ $incident->reporter?->user?->email ?? '—' }}</div>
      </dd>
    </div>

    <div class="flex items-center justify-between gap-2 border-b border-border-subtle pb-2">
      <dt class="text-ink-muted">SLA Response Target</dt>
      <dd class="font-mono text-ink-primary tabular-nums">{{ $incident->sla_response_minutes ?? 60 }} Minutes</dd>
    </div>

    <div class="flex items-center justify-between gap-2 border-b border-border-subtle pb-2">
      <dt class="text-ink-muted">BAP / Evidence Ref</dt>
      <dd>
        @if($incident->bap_document_path)
          <code class="font-mono text-cyan-glow">{{ $incident->bap_document_path }}</code>
        @else
          <span class="text-ink-muted">Digital field log attached in notes</span>
        @endif
      </dd>
    </div>

    <div class="flex items-center justify-between gap-2">
      <dt class="text-ink-muted">Escalated At</dt>
      <dd class="font-mono text-ink-secondary tabular-nums">{{ $incident->created_at?->format('d M Y, H:i T') ?? '—' }}</dd>
    </div>
  </dl>
</x-ui.card>

<x-ui.card title="Affected Consignment Waybill" icon="box">
  @if($incident->cargoBooking)
    <dl class="space-y-3 text-xs">
      <div class="flex items-center justify-between gap-2 border-b border-border-subtle pb-2">
        <dt class="text-ink-muted">Waybill Resi</dt>
        <dd class="font-mono font-bold text-cyan-glow">{{ $incident->cargoBooking->tracking_number }}</dd>
      </div>

      <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
        <dt class="text-ink-muted">Maritime Corridor</dt>
        <dd class="mt-1 font-semibold text-ink-primary">
          {{ $incident->cargoBooking->route?->originPort?->name ?? $incident->cargoBooking->originHub?->name ?? $incident->cargoBooking->origin_hub_id ?? 'Origin' }}
          <span class="text-cyan-glow mx-1">&rarr;</span>
          {{ $incident->cargoBooking->route?->destinationPort?->name ?? $incident->cargoBooking->destinationHub?->name ?? $incident->cargoBooking->destination_hub_id ?? 'Destination' }}
        </dd>
      </div>

      <div class="flex items-center justify-between gap-2 border-b border-border-subtle pb-2">
        <dt class="text-ink-muted">Cargo Status</dt>
        <dd>
          <x-ui.badge :status="$incident->cargoBooking->cargo_status" size="xs">{{ $incident->cargoBooking->cargo_status }}</x-ui.badge>
        </dd>
      </div>

      <div class="flex items-center justify-between gap-2">
        <dt class="text-ink-muted">Shipper Account</dt>
        <dd class="font-medium text-ink-primary">{{ $incident->cargoBooking->shipper?->name ?? '—' }}</dd>
      </div>
    </dl>
  @else
    <p class="text-xs text-ink-muted">No specific cargo booking linked to this escalation ticket.</p>
  @endif
</x-ui.card>
