<x-ui.card title="Financial Summary" icon="file">
  <div class="rounded-xl border border-border-hairline bg-surface-0/80 p-4 text-center mb-4">
    <div class="text-xs font-semibold uppercase tracking-wider text-ink-muted">Total Invoice Amount</div>
    <div class="mt-1 font-mono text-2xl font-bold text-cyan-glow tabular-nums">
      {{ $invoice->currency ?? 'IDR' }} {{ number_format($invoice->total_invoice_amount, 0, ',', '.') }}
    </div>
  </div>

  <dl class="space-y-3 text-xs">
    <div class="flex items-center justify-between gap-2 border-b border-border-subtle pb-2">
      <dt class="text-ink-muted">Invoice Number</dt>
      <dd class="font-mono font-bold text-cyan-glow">{{ $invoice->invoice_number }}</dd>
    </div>

    <div class="flex items-center justify-between gap-2 border-b border-border-subtle pb-2">
      <dt class="text-ink-muted">Payment Status</dt>
      <dd>
        <x-ui.badge :tone="$statusBadge['tone']" size="xs">{{ $invoice->payment_status }}</x-ui.badge>
      </dd>
    </div>

    <div class="flex items-center justify-between gap-2 border-b border-border-subtle pb-2">
      <dt class="text-ink-muted">Issue Date</dt>
      <dd class="font-mono text-ink-secondary tabular-nums">{{ $invoice->created_at?->format('d M Y, H:i T') ?? '—' }}</dd>
    </div>

    <div class="flex items-center justify-between gap-2 border-b border-border-subtle pb-2">
      <dt class="text-ink-muted">Due Date</dt>
      <dd class="font-mono font-semibold text-ink-primary tabular-nums">
        {{ $invoice->due_date ? \Carbon\Carbon::parse($invoice->due_date)->format('d M Y') : '—' }}
      </dd>
    </div>

    <div class="flex items-center justify-between gap-2">
      <dt class="text-ink-muted">Settled Timestamp</dt>
      <dd class="font-mono text-ink-secondary tabular-nums">
        {{ $invoice->paid_at ? \Carbon\Carbon::parse($invoice->paid_at)->format('d M Y, H:i T') : 'Pending Settlement' }}
      </dd>
    </div>

    @if($invoice->refunded_at || $invoice->refund_transaction_ref)
      <div class="pt-3 border-t border-border-subtle space-y-2">
        <div class="flex items-center justify-between gap-2">
          <dt class="text-ink-muted">Refunded Amount</dt>
          <dd class="font-mono font-bold text-[#7DD3FC] tabular-nums">
            IDR {{ number_format((float) ($invoice->refunded_amount ?? 0), 0, ',', '.') }}
          </dd>
        </div>
        <div class="flex items-center justify-between gap-2">
          <dt class="text-ink-muted">Refund Reference</dt>
          <dd class="font-mono text-cyan-glow">{{ $invoice->refund_transaction_ref ?? '—' }}</dd>
        </div>
        <div class="flex items-center justify-between gap-2">
          <dt class="text-ink-muted">Refunded Timestamp</dt>
          <dd class="font-mono text-ink-secondary tabular-nums">
            {{ $invoice->refunded_at ? \Carbon\Carbon::parse($invoice->refunded_at)->format('d M Y, H:i T') : '—' }}
          </dd>
        </div>
      </div>
    @endif
  </dl>
</x-ui.card>

<x-ui.card title="Billed Shipper Account" icon="users">
  @php
    $shipper = $invoice->user ?? $invoice->booking?->shipper;
    $shipperAddress = $shipper?->addresses?->first();
  @endphp

  @if($shipper)
    <dl class="space-y-3 text-xs">
      <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
        <dt class="text-ink-muted">Account Owner</dt>
        <dd class="mt-0.5">
          <a href="{{ route('admin.users.show', $shipper->id) }}" class="inline-flex min-h-[44px] sm:min-h-0 items-center font-semibold text-cyan-glow hover:underline">
            {{ $shipper->name }}
          </a>
        </dd>
      </div>

      <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
        <dt class="text-ink-muted">Email</dt>
        <dd class="mt-0.5 text-ink-primary break-all">{{ $shipper->email }}</dd>
      </div>

      <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
        <dt class="text-ink-muted">Phone</dt>
        <dd class="mt-0.5 font-mono text-ink-primary tabular-nums">{{ $shipper->phone ?? '—' }}</dd>
      </div>

      <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
        <dt class="text-ink-muted">Address</dt>
        <dd class="mt-0.5 text-ink-secondary">
          {{ $shipperAddress ? collect([$shipperAddress->street, $shipperAddress->city, $shipperAddress->country])->filter()->implode(', ') : '—' }}
        </dd>
      </div>
    </dl>
  @else
    <p class="text-xs text-ink-muted">No shipper account attached to this invoice.</p>
  @endif
</x-ui.card>
