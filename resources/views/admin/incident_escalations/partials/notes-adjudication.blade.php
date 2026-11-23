<x-ui.card title="Incident Log &amp; Resolution Notes" icon="clipboard">
  <pre class="rounded-xl border border-border-subtle bg-surface-0/80 p-3.5 text-xs text-ink-secondary whitespace-pre-wrap font-sans leading-relaxed">{{ $incident->admin_notes ?: 'No field or administrative notes recorded yet.' }}</pre>
</x-ui.card>

<x-ui.card title="Executive Governance Decision" icon="shield">
  @php
    $linkedBooking = $incident->cargoBooking;
    $linkedEscrow = $linkedBooking?->escrowLedger;
    $linkedInvoice = $linkedBooking?->invoices?->first();
    $escrowTotal = (float) ($linkedEscrow?->total_paid_amount ?? 0);
    $defaultDemurrage = ($incident->requested_amount > 0 && $escrowTotal > 0 && (float) $incident->requested_amount < $escrowTotal)
      ? (float) $incident->requested_amount
      : ($escrowTotal > 0 ? round($escrowTotal * 0.25, 2) : 0);
    $meteredCharge = $storageMeter['amount_idr'] ?? 0;
    if ($meteredCharge > 0 && $meteredCharge < $escrowTotal) {
      $defaultDemurrage = $meteredCharge;
    }
    $canRefundEscrow = $linkedEscrow && ! $linkedEscrow->isFrozenOrRefunded() && ! $incident->isFinanciallyResolved();
    $escrowBadgeTone = $linkedEscrow?->escrow_status === 'REFUNDED'
      ? 'cyan'
      : ($linkedEscrow?->escrow_status === 'PARTIAL_REFUNDED' ? 'indigo' : 'slate');
  @endphp
  @if ($meteredCharge > 0)
    <p class="mb-3 text-sm text-amber-glow">Hub storage estimate: Rp {{ number_format($meteredCharge, 0, ',', '.') }} over {{ $storageMeter['overdue_days'] }} overdue day(s).</p>
  @endif

  @if($linkedEscrow || $linkedInvoice)
    <div class="rounded-xl border border-border-hairline bg-surface-0/75 p-3.5 mb-4 text-xs space-y-2.5">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <span class="font-semibold text-ink-primary">Escrow &amp; Invoice Ledger Status</span>
        <x-ui.badge :tone="$escrowBadgeTone" size="xs">{{ $linkedEscrow?->escrow_status ?? 'NO_ESCROW' }}</x-ui.badge>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 tabular-nums">
        <div>
          <span class="text-ink-muted">Escrow Funded:</span>
          <strong class="font-mono text-ink-primary">IDR {{ number_format($escrowTotal, 0, ',', '.') }}</strong>
        </div>
        <div>
          <span class="text-ink-muted">Invoice Status:</span>
          <strong class="font-mono text-ink-primary">{{ $linkedInvoice?->payment_status ?? 'N/A' }}</strong>
        </div>
        @if($linkedEscrow?->refund_transaction_ref)
          <div>
            <span class="text-ink-muted">Refund Ref:</span>
            <code class="font-mono text-cyan-glow">{{ $linkedEscrow->refund_transaction_ref }}</code>
          </div>
          <div>
            <span class="text-ink-muted">Refunded / Demurrage:</span>
            <strong class="font-mono text-ink-primary">IDR {{ number_format((float) ($linkedEscrow->refunded_amount ?? 0), 0, ',', '.') }}</strong>
            @if((float) ($linkedEscrow->demurrage_amount ?? 0) > 0)
              <span class="font-mono text-ink-muted">/ Hub IDR {{ number_format((float) $linkedEscrow->demurrage_amount, 0, ',', '.') }}</span>
            @endif
          </div>
        @endif
      </div>
    </div>
  @endif

  @if($incident->isFinanciallyResolved())
    <x-ui.alert type="info" :dismissible="false">
      Escrow settlement completed under decision <strong>{{ str_replace('_', ' ', $incident->approval_status) }}</strong>.
      @if($linkedEscrow?->refund_transaction_ref)
        Reference: <code class="font-mono text-cyan-glow">{{ $linkedEscrow->refund_transaction_ref }}</code>.
      @endif
    </x-ui.alert>
  @else
    <form method="POST" action="{{ route('admin.incidents.approve', $incident->id) }}" id="incidentAdjudicationForm" class="space-y-4">
      @csrf
      <x-ui.input
        id="incidentAdminNotes"
        type="textarea"
        name="admin_notes"
        label="Resolution Notes / Audit Rationale"
        :value="old('admin_notes')"
        rows="3"
        placeholder="Document the rationale for refund, hub demurrage, or claim decision..."
        hint="Appended with timestamp and your administrator identity into the immutable audit log."
      />
      <label class="flex items-center gap-2 text-sm">
        <input type="checkbox" name="refund_to_wallet" value="1"> Send full claim refund to the customer's Credit Wallet
      </label>

      @if($canRefundEscrow && $escrowTotal > 0)
        <div class="rounded-xl border border-border-hairline bg-surface-0/75 p-3.5 space-y-3">
          <h4 class="font-display text-xs font-semibold uppercase tracking-wider text-ink-primary">
            Escrow Dispute Settlement
          </h4>

          <x-ui.input
            id="demurrageAmountInput"
            type="number"
            name="demurrage_amount"
            :label="'Hub Demurrage Deduction (IDR, strictly less than ' . number_format($escrowTotal, 0, ',', '.') . ')'"
            :value="old('demurrage_amount', $defaultDemurrage)"
            :error="$errors->first('demurrage_amount')"
            step="0.01"
            min="1"
            max="{{ max(1, $escrowTotal - 1) }}"
            class="font-mono tabular-nums"
          />

          <div class="flex flex-wrap gap-2">
            <x-ui.button
              type="submit"
              variant="primary"
              size="sm"
              formaction="{{ route('admin.incidents.refund', $incident->id) }}"
              formnovalidate
              onclick="return confirm('Approve 100% escrow refund (IDR {{ number_format($escrowTotal, 0, ',', '.') }}) back to the customer?');"
            >
              Approve Refund to Customer
            </x-ui.button>
            <x-ui.button
              type="submit"
              variant="amber"
              size="sm"
              formaction="{{ route('admin.incidents.demurrage', $incident->id) }}"
              onclick="return confirm('Authorize hub demurrage payout and refund remaining balance to customer?');"
            >
              Authorize Hub Demurrage &amp; Partial Payout
            </x-ui.button>
          </div>
        </div>
      @endif

      <div class="flex flex-wrap gap-2">
        <x-ui.button type="submit" variant="emerald" size="sm" icon="check" formnovalidate>
          Approve &amp; Authorize
        </x-ui.button>
        <x-ui.button
          type="submit"
          variant="danger"
          size="sm"
          icon="close"
          formaction="{{ route('admin.incidents.reject', $incident->id) }}"
          formnovalidate
        >
          Reject Claim
        </x-ui.button>
      </div>
    </form>
  @endif
</x-ui.card>
