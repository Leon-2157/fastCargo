<div id="finPanel-refunds" role="tabpanel" aria-labelledby="finTab-refunds" data-fin-panel="refunds"
  class="flex-1 min-h-0 overflow-y-auto p-4 space-y-3 {{ $initialTab === 'refunds' ? '' : 'hidden' }}">
  @if (session('success'))
    <x-ui.alert type="success">{{ session('success') }}</x-ui.alert>
  @endif
  @if ($errors->hasAny(['refund_transfer_reference', 'refund_transfer_amount', 'refund_transferred_at']))
    <x-ui.alert type="danger">{{ $errors->first() }}</x-ui.alert>
  @endif

  <h2 class="text-sm font-semibold text-ink-primary">{{ __('refund.status.pending') }}</h2>
  @forelse ($pendingRefunds as $refund)
    <article class="rounded-xl border border-border-hairline p-3.5 space-y-3">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
          <a class="font-mono text-cyan-glow font-semibold underline" href="{{ route('admin.shipments.show', $refund->cargo_booking_id) }}">
            {{ $refund->cargoBooking?->tracking_number ?? $refund->refund_transaction_ref }}
          </a>
          <p class="text-xs text-ink-muted mt-1">{{ $refund->refund_transaction_ref }}</p>
        </div>
        <p class="font-mono tabular-nums text-sm text-ink-primary">IDR {{ $refund->approved_refund_amount }}</p>
      </div>
      @if ($canRecordRefund)
        <form method="POST" action="{{ route('admin.finance.refunds.disburse', $refund->id) }}"
          class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4 items-end">
          @csrf
          <label class="text-xs font-semibold text-ink-secondary">
            {{ __('Transfer reference') }}
            <input class="fc-input w-full mt-1" required name="refund_transfer_reference" maxlength="120" type="text" />
          </label>
          <label class="text-xs font-semibold text-ink-secondary">
            {{ __('Transfer amount (IDR)') }}
            <input class="fc-input w-full mt-1" required name="refund_transfer_amount" min="0.01" step="0.01" type="number" />
          </label>
          <label class="text-xs font-semibold text-ink-secondary">
            {{ __('Transfer time') }} ({{ $refundTimezone }})
            <input class="fc-input w-full mt-1" required name="refund_transferred_at" step="1" type="datetime-local" />
          </label>
          <x-ui.button type="submit" variant="primary">{{ __('Record transfer') }}</x-ui.button>
        </form>
      @endif
    </article>
  @empty
    <p class="text-sm text-ink-muted">{{ __('No external refunds are awaiting disbursement.') }}</p>
  @endforelse

  {{ $pendingRefunds->links() }}
  @if ($legacyRefundCount > 0)
    <p class="text-sm text-ink-muted">{{ __('Historical refunds without transfer evidence') }} · {{ $legacyRefundCount }}</p>
    <a href="{{ route('admin.finance.index', ['tab' => 'escrow', 'refund_history' => 1]) }}"
      class="inline-flex text-sm text-cyan-glow underline">{{ __('Review historical refunds') }}</a>
  @endif
</div>
