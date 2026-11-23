<x-ui.card title="Direct QRIS Gateway" icon="shield" padding="p-5">
  <x-slot:actions>
    @if($invoice->payment_status === 'PAID_SETTLED')
      <x-ui.badge tone="emerald" size="xs" dot>Settled</x-ui.badge>
    @elseif($invoice->payment_status === 'REFUNDED' || $invoice->payment_status === 'PARTIALLY_REFUNDED')
      <x-ui.badge tone="cyan" size="xs" dot>Escrow Refund</x-ui.badge>
    @elseif($invoice->payment_status === 'CANCELLED')
      <x-ui.badge tone="crimson" size="xs" dot>Cancelled</x-ui.badge>
    @elseif(isset($qrisData) && $qrisData['is_mock'])
      <x-ui.badge data-qris-status-badge tone="amber" size="xs" dot>QRIS Checkout</x-ui.badge>
    @else
      <x-ui.badge data-qris-status-badge tone="emerald" size="xs" dot>Direct QRIS Live</x-ui.badge>
    @endif
  </x-slot:actions>

  @if($invoice->payment_status === 'PAID_SETTLED')
    <div class="space-y-4 text-center">
      <div class="mx-auto inline-flex h-14 w-14 items-center justify-center rounded-2xl border border-emerald-glow/40 bg-emerald-glow/15 text-[#6EE7B7]">
        <x-icon name="check" :size="28" />
      </div>
      <div>
        <h3 class="font-display text-lg font-semibold text-[#6EE7B7]">Payment Settled</h3>
        <p class="mt-1 text-xs text-ink-muted">
          Settled via Direct QRIS Gateway on {{ \Carbon\Carbon::parse($invoice->paid_at ?? now())->format('d M Y, H:i T') }}
        </p>
      </div>

      <x-ui.alert type="success" :dismissible="false" class="text-left text-xs">
        <strong>Escrow Active:</strong> Funds are locked in FastCargo Escrow Ledger and released progressively to the operator across milestones.
      </x-ui.alert>

      @if($invoice->paymentTransactions->isNotEmpty())
        @php $tx = $invoice->paymentTransactions->first(); @endphp
        <div class="fc-surface-elevated p-3.5 text-left text-xs space-y-2">
          <div class="flex justify-between gap-2">
            <span class="text-ink-muted">Transaction Ref:</span>
            <span class="font-mono font-semibold text-ink-primary break-all text-right">{{ $tx->transaction_ref }}</span>
          </div>
          <div class="flex justify-between gap-2">
            <span class="text-ink-muted">Gateway:</span>
            <span class="font-semibold text-ink-primary text-right">Direct QRIS ({{ $tx->payment_channel ?? 'QRIS' }})</span>
          </div>
          <div class="flex justify-between gap-2">
            <span class="text-ink-muted">Amount Paid:</span>
            <span class="font-mono font-semibold text-[#6EE7B7] tabular-nums">IDR {{ number_format($tx->amount, 0, ',', '.') }}</span>
          </div>
        </div>
      @endif

      <x-ui.button :href="route('customer.invoices.pdf', $invoice->id)" variant="secondary" size="sm" icon="file" class="w-full">
        Download Tax Receipt
      </x-ui.button>
    </div>
  @elseif($invoice->payment_status === 'REFUNDED' || $invoice->payment_status === 'PARTIALLY_REFUNDED')
    @php
      $isPartialRefund = $invoice->payment_status === 'PARTIALLY_REFUNDED';
      $refundDisplayAmount = (float) ($invoice->refunded_amount ?? ($isPartialRefund ? 0 : $invoice->total_invoice_amount));
      $demurrageDeducted = max(0.0, round((float) $invoice->total_invoice_amount - $refundDisplayAmount, 2));
    @endphp
    <div class="space-y-4 text-center">
      <div class="mx-auto inline-flex h-14 w-14 items-center justify-center rounded-2xl border border-cyan-glow/40 bg-cyan-glow/15 text-cyan-glow">
        <x-icon name="shield" :size="26" />
      </div>
      <div>
        <h3 class="font-display text-base font-semibold text-ink-primary">
          {{ $isPartialRefund ? 'Partially Refunded (Hub Demurrage Applied)' : 'Full Escrow Refund Issued' }}
        </h3>
        <p class="mt-1 text-xs text-ink-muted">
          Processed on {{ \Carbon\Carbon::parse($invoice->refunded_at ?? $invoice->updated_at)->format('d M Y, H:i T') }}.
        </p>
      </div>

      <div class="fc-surface-elevated p-3.5 text-left text-xs space-y-2 tabular-nums">
        @if($invoice->refund_transaction_ref)
          <div class="flex justify-between gap-2">
            <span class="text-ink-muted">Refund Reference:</span>
            <span class="font-mono font-semibold text-ink-primary text-right">{{ $invoice->refund_transaction_ref }}</span>
          </div>
        @endif
        <div class="flex justify-between gap-2">
          <span class="text-ink-muted">Refunded to Customer:</span>
          <span class="font-mono font-semibold text-[#6EE7B7]">IDR {{ number_format($refundDisplayAmount, 0, ',', '.') }}</span>
        </div>
        @if($isPartialRefund && $demurrageDeducted > 0)
          <div class="flex justify-between gap-2">
            <span class="text-ink-muted">Hub Demurrage Deduction:</span>
            <span class="font-mono font-semibold text-ink-primary">IDR {{ number_format($demurrageDeducted, 0, ',', '.') }}</span>
          </div>
        @endif
      </div>

      <x-ui.button :href="route('customer.invoices.pdf', $invoice->id)" variant="secondary" size="sm" icon="file" class="w-full">
        Download Refund Receipt PDF
      </x-ui.button>
    </div>
  @elseif($invoice->payment_status === 'CANCELLED')
    <div class="space-y-4 text-center">
      <div class="mx-auto inline-flex h-14 w-14 items-center justify-center rounded-2xl border border-crimson-glow/40 bg-crimson-glow/15 text-[#FDA4AF]">
        <x-icon name="alert" :size="26" />
      </div>
      <div>
        <h3 class="font-display text-base font-semibold text-[#FDA4AF]">Invoice Cancelled</h3>
        <p class="mt-1 text-xs text-ink-muted">
          Unpaid invoices not settled within 24 hours are automatically cancelled along with their booking.
        </p>
      </div>
      <x-ui.button :href="route('customer.bookings.create')" variant="primary" size="sm" icon="plus" class="w-full">
        Create New Booking
      </x-ui.button>
    </div>
  @else
    @php
      $baseAmount = (float) ($qrisData['amount'] ?? $invoice->total_invoice_amount);
      $uniqueCode = (int) ($qrisData['unique_code'] ?? 0);
      $payableAmount = (float) ($qrisData['payable_amount'] ?? $invoice->total_invoice_amount);
      $payableInteger = (int) round($payableAmount);
      $expiresTs = isset($qrisData['expires_at']) ? $qrisData['expires_at']->timestamp : (now()->timestamp + 900);
      $qrPayloadText = $qrisData['qris_payload'] ?? $qrisData['qr_string'] ?? '';
      $qrisHash = $qrPayloadText !== '' ? md5($qrPayloadText) : '';
      $paymentCode = $qrisData['transaction_ref'] ?? $invoice->invoice_number;
    @endphp

    <div id="qrisLiveCheckoutPanel" class="space-y-4" data-qris-hash="{{ $qrisHash }}">
      <div class="rounded-2xl border border-border-hairline bg-surface-0/80 p-3 text-center">
        <div id="qrisQrContainer" class="fc-qris-frame min-h-[240px] [&_svg]:w-full [&_svg]:h-auto [&_svg]:block">
          @if(! empty($qrisData['qr_svg']))
            {!! $qrisData['qr_svg'] !!}
          @else
            <i class="fas fa-qrcode fa-7x text-canvas" aria-hidden="true"></i>
          @endif
        </div>
        <div class="mt-2.5 text-xs text-ink-secondary">
          Expires in <strong id="qrisCountdown" class="font-mono tabular-nums text-[#FCD34D]">--:--</strong>
        </div>
      </div>

      <div class="fc-surface-elevated p-3.5 text-xs space-y-2.5">
        <div class="flex items-start justify-between gap-2 pb-2 border-b border-border-subtle">
          <span class="text-ink-muted">Merchant:</span>
          <div class="text-right">
            <div class="font-semibold text-ink-primary">{{ $qrisData['merchant_name'] ?? 'FASTCARGO ASEAN LOGISTICS' }}</div>
            @if(! empty($qrisData['merchant_city']))
              <div class="text-[11px] text-ink-muted">{{ $qrisData['merchant_city'] }}</div>
            @endif
          </div>
        </div>
        <div class="flex justify-between gap-2">
          <span class="text-ink-muted">Base Invoice:</span>
          <span class="font-mono font-semibold text-ink-primary tabular-nums">IDR {{ number_format($baseAmount, 0, ',', '.') }}</span>
        </div>
        @if($uniqueCode > 0)
          <div id="qrisUniqueCodeRow" class="flex justify-between gap-2">
            <span class="text-ink-muted">Unique Verification Code:</span>
            <span class="font-mono font-semibold text-[#FCD34D] tabular-nums">+ {{ number_format($uniqueCode, 0, ',', '.') }}</span>
          </div>
        @endif
        <div class="flex items-center justify-between gap-2 pt-2 border-t border-border-subtle">
          <span class="font-semibold text-ink-primary">Exact Payable Amount:</span>
          <div class="flex items-center gap-2">
            <span id="qrisPayableAmount" class="font-mono text-sm font-semibold text-cyan-glow tabular-nums">
              IDR {{ number_format($payableAmount, 0, ',', '.') }}
            </span>
            <button
              type="button"
              id="btn-copy-exact-amount"
              data-copy-value="{{ $payableInteger }}"
              aria-label="Copy exact payable amount"
              class="min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-lg border border-border-hairline bg-surface-0 px-2.5 text-xs font-semibold text-cyan-glow hover:border-border-strong transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
            >
              <i class="fas fa-copy" aria-hidden="true"></i>
            </button>
          </div>
        </div>
      </div>

      <div class="fc-surface-elevated p-3 flex items-center justify-between gap-2 text-xs">
        <div class="min-w-0">
          <div class="text-[11px] uppercase tracking-wider text-ink-muted">Payment Code</div>
          <code id="qrisPaymentCode" class="font-mono font-semibold text-cyan-glow break-all">{{ $paymentCode }}</code>
        </div>
        <button
          type="button"
          id="btn-copy-payment-code"
          data-copy-value="{{ $paymentCode }}"
          data-copied-text="Copied"
          class="min-h-[44px] shrink-0 inline-flex items-center gap-1.5 rounded-lg border border-border-hairline bg-surface-2 px-3 py-2 text-xs font-semibold text-ink-primary hover:border-border-strong hover:text-cyan-glow transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
        >
          <i class="fas fa-copy" aria-hidden="true"></i>
          <span>Copy Payment Code</span>
        </button>
      </div>

      <div class="flex items-center justify-between gap-2 text-xs">
        <span class="text-ink-muted truncate">
          Ref: <code class="font-mono text-ink-primary">{{ $qrisData['transaction_ref'] ?? 'QRIS-PENDING' }}</code>
        </span>
        @if($qrPayloadText !== '')
          <button
            type="button"
            id="btn-copy-qris-payload"
            data-copy-value="{{ $qrPayloadText }}"
            aria-label="Copy QRIS payload string"
            class="min-h-[44px] shrink-0 inline-flex items-center gap-1.5 rounded-lg border border-border-hairline bg-surface-2 px-3 py-2 text-xs font-semibold text-ink-primary hover:border-border-strong hover:text-cyan-glow transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
          >
            <i class="fas fa-copy" aria-hidden="true"></i>
            <span>Copy QRIS</span>
          </button>
        @endif
      </div>

      <div
        id="qris-polling-status"
        class="rounded-xl border border-cyan-glow/35 bg-cyan-glow/10 px-3.5 py-2.5 text-xs text-ink-primary flex items-center gap-2.5"
        role="status"
      >
        <span class="h-2.5 w-2.5 rounded-full bg-cyan-glow animate-pulse shrink-0" aria-hidden="true"></span>
        <span>Awaiting payment confirmation &hellip; <span class="text-ink-muted">(auto-checking every 2s)</span></span>
      </div>

      <div class="fc-surface-elevated p-3 text-xs space-y-2">
        <div class="font-semibold text-cyan-glow flex items-center gap-1.5">
          <x-icon name="shield" :size="14" />
          <span>3-Stage Escrow Protection:</span>
        </div>
        <div class="flex flex-wrap gap-1.5">
          <x-ui.badge tone="slate" size="xs">30% Gate-In</x-ui.badge>
          <x-ui.badge tone="slate" size="xs">40% Sailing</x-ui.badge>
          <x-ui.badge tone="slate" size="xs">30% ePOD</x-ui.badge>
        </div>
      </div>

      <form method="POST" action="{{ route('customer.invoices.pay', $invoice->id, false) }}">
        @csrf
        <input type="hidden" name="action" value="regenerate">
        <x-ui.button type="submit" variant="secondary" size="sm" icon="radar" class="w-full">
          Regenerate QR Code
        </x-ui.button>
      </form>
    </div>
  @endif
</x-ui.card>
