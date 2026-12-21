<section class="adm-panel p-5 min-w-0" aria-label="{{ __('Incident Log & Resolution Notes') }}">
  <header class="flex items-center gap-2.5 pb-3.5 mb-4 border-b border-slate-400/15">
    <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-cyan-glow/30 bg-cyan-glow/10 text-cyan-glow">
      <x-icon name="clipboard" :size="16" />
    </span>
    <h2 class="font-display text-sm font-semibold text-slate-100">{{ __('Incident Log & Resolution Notes') }}</h2>
  </header>

  @php
    $fieldReport = $incident->reported_by_role === 'OPERATOR' ? $incident->claim_description : null;
  @endphp
  @if (filled($fieldReport))
    <pre class="adm-panel-elevated p-3.5 text-xs text-slate-300 whitespace-pre-wrap break-words font-sans leading-relaxed">{{ $fieldReport }}</pre>
  @endif
  @if (filled($incident->admin_notes) || blank($fieldReport))
    <pre class="adm-panel-elevated mt-2 p-3.5 text-xs text-slate-300 whitespace-pre-wrap break-words font-sans leading-relaxed">{{ $incident->admin_notes ?: __('No field or administrative notes recorded yet.') }}</pre>
  @endif
</section>

<section class="adm-panel p-5 min-w-0" aria-label="{{ __('Executive Governance Decision') }}">
  @inject('fx', 'App\Modules\Shared\Services\ExchangeRateService')
  <header class="flex items-center gap-2.5 pb-3.5 mb-4 border-b border-slate-400/15">
    <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-cyan-glow/30 bg-cyan-glow/10 text-cyan-glow">
      <x-icon name="shield" :size="16" />
    </span>
    <h2 class="font-display text-sm font-semibold text-slate-100">{{ __('Executive Governance Decision') }}</h2>
  </header>

  @php
    $activeCurrency = $fx->activeCurrency();
    $fmt = fn (float $amount): string => $fx->convertFromIdr($amount, $activeCurrency)['formatted'];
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
    $hasDisbursedPayout = $linkedBooking?->legPayouts?->contains(fn ($p) => $p->disbursed_at !== null) ?? false;
    $refundState = $linkedEscrow?->refundDisbursementState();
    $canRefundEscrow = $linkedBooking
      && $linkedEscrow
      && $linkedEscrow->allowsIncidentRefund($incident, $linkedBooking)
      && ! $hasDisbursedPayout;
    $escrowBadgeTone = $linkedEscrow?->escrow_status === 'REFUNDED'
      ? 'cyan'
      : (in_array($linkedEscrow?->escrow_status, ['PARTIAL_REFUNDED', 'PARTIALLY_REFUNDED'], true) ? 'indigo' : 'slate');
  @endphp

  @if ($meteredCharge > 0)
    <p class="mb-3 text-sm text-[#FCD34D]">{{ __('Hub storage estimate: :amount over :days overdue day(s).', ['amount' => $fmt((float) $meteredCharge), 'days' => $storageMeter['overdue_days']]) }}</p>
  @endif

  @if($linkedEscrow || $linkedInvoice)
    <div class="adm-panel-elevated p-3.5 mb-4 text-xs space-y-2.5">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <span class="font-semibold text-slate-100">{{ __('Escrow & Invoice Ledger Status') }}</span>
        <x-ui.badge :tone="$escrowBadgeTone" size="xs">{{ $refundState ? __('refund.status.' . $refundState) : ($linkedEscrow?->escrow_status ? __(str_replace('_', ' ', (string) $linkedEscrow->escrow_status)) : __('NO ESCROW')) }}</x-ui.badge>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 tabular-nums">
        <div>
          <span class="text-slate-400">{{ __('Escrow Funded:') }}</span>
          <strong class="font-mono text-slate-100">{{ $fmt($escrowTotal) }}</strong>
        </div>
        <div>
          <span class="text-slate-400">{{ __('Invoice Status:') }}</span>
          <strong class="font-mono text-slate-100">{{ $linkedInvoice?->payment_status ? __(str_replace('_', ' ', (string) $linkedInvoice->payment_status)) : __('N/A') }}</strong>
        </div>
        @if($linkedEscrow?->refund_transaction_ref)
          <div class="min-w-0">
            <span class="text-slate-400">{{ __('Refund Ref:') }}</span>
            <code class="font-mono text-cyan-glow break-all">{{ $linkedEscrow->refund_transaction_ref }}</code>
          </div>
          <div>
            <span class="text-slate-400">{{ __('Refund amount') }}</span>
            <strong class="font-mono text-slate-100">{{ $fmt((float) ($linkedEscrow->approved_refund_amount ?? $linkedEscrow->refunded_amount ?? 0)) }}</strong>
            @if((float) ($linkedEscrow->demurrage_amount ?? 0) > 0)
              <span class="font-mono text-slate-400">/ {{ __('Hub') }} {{ $fmt((float) $linkedEscrow->demurrage_amount) }}</span>
            @endif
          </div>
        @endif
      </div>
    </div>
  @endif

  @if(! $incident->isPending())
    <x-ui.alert :type="$incident->approval_status === 'REJECTED' ? 'warning' : 'info'" :dismissible="false">
      @if($incident->isFinanciallyResolved() && $refundState)
        <strong>{{ __('refund.status.' . $refundState) }}</strong>
      @else
        {{ __('This incident has already been adjudicated under decision') }} <strong>{{ __(str_replace('_', ' ', (string) $incident->approval_status)) }}</strong>.
      @endif
      @if($linkedEscrow?->refund_transaction_ref)
        {{ __('Reference:') }} <code class="font-mono text-cyan-glow">{{ $linkedEscrow->refund_transaction_ref }}</code>.
      @endif
    </x-ui.alert>
  @else
    <form method="POST" action="{{ route('admin.incidents.approve', $incident->id) }}" id="incidentAdjudicationForm" class="space-y-4">
      @csrf
      <x-ui.input
        id="incidentAdminNotes"
        type="textarea"
        name="admin_notes"
        :label="__('Resolution Notes / Audit Rationale')"
        :value="old('admin_notes')"
        rows="3"
        :placeholder="__('Document the rationale for refund, hub demurrage, or claim decision...')"
        :hint="__('Appended with timestamp and your administrator identity into the immutable audit log.')"
      />

      @if($canRefundEscrow && $escrowTotal > 0)
        <div class="adm-panel-elevated p-3.5 space-y-3">
          <h3 class="font-display text-xs font-semibold uppercase tracking-wider text-slate-100">
            {{ __('Escrow Dispute Settlement') }}
          </h3>

          <label class="flex items-center gap-2.5 min-h-[44px] sm:min-h-0 text-sm text-slate-200 cursor-pointer">
            <input type="checkbox" name="refund_to_wallet" value="1" class="h-4 w-4 rounded accent-cyan-glow" @checked(old('refund_to_wallet'))>
            <span>{{ __("Send claim refund to the customer's Credit Wallet") }}</span>
          </label>

          <x-ui.input
            id="demurrageAmountInput"
            type="number"
            name="demurrage_amount"
            :label="__('Hub Demurrage Deduction (IDR, strictly less than :max)', ['max' => number_format($escrowTotal, 0, ',', '.')])"
            :value="old('demurrage_amount', $defaultDemurrage)"
            :error="$errors->first('demurrage_amount')"
            :hint="$activeCurrency !== 'IDR' ? __('Default converted preview: :amount', ['amount' => $fmt((float) $defaultDemurrage)]) : null"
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
              onclick="return confirm({{ json_encode(__('Approve 100% escrow refund (:amount) back to the customer?', ['amount' => $fmt($escrowTotal)])) }});"
            >
              {{ __('Approve Refund to Customer') }}
            </x-ui.button>
            <x-ui.button
              type="submit"
              variant="amber"
              size="sm"
              formaction="{{ route('admin.incidents.demurrage', $incident->id) }}"
              onclick="return confirm({{ json_encode(__('Authorize hub demurrage payout and refund remaining balance to customer?')) }});"
            >
              {{ __('Authorize Hub Demurrage & Partial Payout') }}
            </x-ui.button>
          </div>
        </div>
      @elseif($linkedEscrow)
        <p class="text-xs text-slate-400">
          {{ $hasDisbursedPayout
              ? __('Escrow refund actions are locked because an operator payout has already been disbursed for this shipment.')
              : __('Escrow refund actions are unavailable for the current ledger and shipment state.') }}
        </p>
      @endif

      <div class="flex flex-wrap gap-2">
        <x-ui.button
          type="submit"
          variant="emerald"
          size="sm"
          icon="check"
          formnovalidate
          onclick="return confirm({{ json_encode(__('Approve and authorize incident :ticket?', ['ticket' => $incident->incident_ticket_no])) }});"
        >
          {{ __('Approve & Authorize') }}
        </x-ui.button>
        <x-ui.button
          type="submit"
          variant="danger"
          size="sm"
          icon="close"
          formaction="{{ route('admin.incidents.reject', $incident->id) }}"
          formnovalidate
          onclick="return confirm({{ json_encode(__('Reject incident :ticket? Any active hold will be evaluated for release.', ['ticket' => $incident->incident_ticket_no])) }});"
        >
          {{ __('Reject Claim') }}
        </x-ui.button>
      </div>
    </form>
  @endif
</section>
