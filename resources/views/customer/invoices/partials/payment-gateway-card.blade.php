@php
  $fx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
  $tz = app(\App\Modules\Shared\Services\UserTimezoneService::class);
  $activeCurrency = $fx->activeCurrency();
  $customerViewer = auth('customer')->user();
  $netPayable = (float) $invoice->total_invoice_amount;
  $promoDiscount = (float) ($invoice->promo_discount_idr ?? 0);
  $creditUsed = (float) ($invoice->credit_used_idr ?? 0);
  $settledViaWalletOnly = $invoice->payment_status === 'PAID_SETTLED' && $netPayable <= 0 && $creditUsed > 0;
  $settledViaPromoOnly = $invoice->payment_status === 'PAID_SETTLED' && $netPayable <= 0 && $creditUsed <= 0 && $promoDiscount > 0;
  $cardTitle = $settledViaWalletOnly ? __('Credit Wallet Settlement') : __('Direct QRIS Gateway');
  $paymentDeadline = app(\App\Modules\Shared\Services\UnpaidBookingExpirationService::class)->paymentDeadline($invoice);
@endphp

<x-ui.card :title="$cardTitle" icon="shield" class="flex h-full min-h-0 flex-col" padding="p-3 sm:p-3.5 flex-1 min-h-0 overflow-y-auto">
  <x-slot:actions>
    @if($invoice->payment_status === 'PAID_SETTLED')
      <x-ui.badge data-qris-status-badge tone="emerald" size="xs" dot>{{ __('Settled') }}</x-ui.badge>
    @elseif($invoice->payment_status === 'REFUNDED' || $invoice->payment_status === 'PARTIALLY_REFUNDED')
      <x-ui.badge data-qris-status-badge tone="cyan" size="xs" dot>{{ __('Escrow Refund') }}</x-ui.badge>
    @elseif($invoice->payment_status === 'CANCELLED')
      <x-ui.badge data-qris-status-badge tone="crimson" size="xs" dot>{{ __('Cancelled') }}</x-ui.badge>
    @elseif($documentsBlocked)
      <x-ui.badge data-qris-status-badge tone="amber" size="xs" dot>{{ __('Document verification required') }}</x-ui.badge>
    @elseif(empty($qrisData))
      <x-ui.badge data-qris-status-badge tone="amber" size="xs" dot>{{ __('QRIS unavailable') }}</x-ui.badge>
    @else
      <x-ui.badge data-qris-status-badge tone="emerald" size="xs" dot>{{ __('Direct QRIS Live') }}</x-ui.badge>
    @endif
  </x-slot:actions>

  @if($paymentDeadline)
    <p class="mb-3 text-xs text-ink-muted">{{ __('Payment deadline: :date', ['date' => $tz->format($paymentDeadline, $customerViewer, 'd M Y, H:i T')]) }}</p>
  @endif

  @if($invoice->payment_status === 'PAID_SETTLED')
    <div class="space-y-4 text-center">
      <div class="mx-auto inline-flex h-14 w-14 items-center justify-center rounded-2xl border border-emerald-200 bg-emerald-50 text-emerald-700">
        <x-icon name="check" :size="28" />
      </div>
      <div>
        <h3 class="font-display text-lg font-semibold text-emerald-700">{{ __('Payment Settled') }}</h3>
        <p class="mt-1 text-xs text-ink-muted">
          @php $paidTimestamp = $tz->format($invoice->paid_at ?? $invoice->updated_at ?? now(), $customerViewer, 'd M Y, H:i T'); @endphp
          @if($settledViaWalletOnly)
            {{ __('Settled via Credit Wallet on') }} {{ $paidTimestamp }}
          @elseif($settledViaPromoOnly)
            {{ __('Settled via Promo Discount on') }} {{ $paidTimestamp }}
          @else
            {{ __('Settled via Direct QRIS Gateway on') }} {{ $paidTimestamp }}
          @endif
        </p>
      </div>

      <x-ui.alert type="success" :dismissible="false" class="text-left text-xs">
        <strong>{{ __('Escrow Active:') }}</strong> {{ __('Funds are locked in FastCargo Escrow Ledger and released progressively to the operator across milestones.') }}
      </x-ui.alert>

      @if($invoice->paymentTransactions->isNotEmpty() || $creditUsed > 0 || $promoDiscount > 0)
        @php $tx = $invoice->paymentTransactions->first(); @endphp
        <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 text-left text-xs space-y-2">
          @if($tx)
            <div class="flex justify-between gap-2">
              <span class="text-ink-muted">{{ __('Transaction Ref:') }}</span>
              <span class="font-mono font-semibold text-ink-primary break-all text-right">{{ $tx->transaction_ref }}</span>
            </div>
            <div class="flex justify-between gap-2">
              <span class="text-ink-muted">{{ __('Gateway:') }}</span>
              <span class="font-semibold text-ink-primary text-right">{{ __('Direct QRIS') }} ({{ $tx->payment_channel ?? 'QRIS' }})</span>
            </div>
            <div class="flex justify-between gap-2">
              <span class="text-ink-muted">{{ __('Amount Paid:') }}</span>
              <span class="font-mono font-semibold text-emerald-700 tabular-nums">{{ $fx->convertFromIdr((float) $tx->amount, $activeCurrency)['formatted'] }}</span>
            </div>
          @endif
          @if($creditUsed > 0)
            <div class="flex justify-between gap-2">
              <span class="text-ink-muted">{{ __('Credit Wallet:') }}</span>
              <span class="font-mono font-semibold text-emerald-700 tabular-nums">{{ $fx->convertFromIdr($creditUsed, $activeCurrency)['formatted'] }}</span>
            </div>
          @endif
          @if($promoDiscount > 0)
            <div class="flex justify-between gap-2">
              <span class="text-ink-muted">{{ __('Promo discount') }}@if($invoice->promo_code) ({{ $invoice->promo_code }})@endif:</span>
              <span class="font-mono font-semibold text-emerald-700 tabular-nums">{{ $fx->convertFromIdr($promoDiscount, $activeCurrency)['formatted'] }}</span>
            </div>
          @endif
        </div>
      @endif
    </div>
  @elseif($invoice->payment_status === 'REFUNDED' || $invoice->payment_status === 'PARTIALLY_REFUNDED')
    @php
      $isPartialRefund = $invoice->payment_status === 'PARTIALLY_REFUNDED';
      $refundLedger = $invoice->booking?->escrowLedger;
      $refundState = $invoice->refundDisbursementState();
      $refundDisplayAmount = $refundState === 'pending' ? $refundLedger->approved_refund_amount : $invoice->refunded_amount;
      $demurrageDeducted = (float) ($refundLedger?->demurrage_amount ?? 0);
    @endphp
    <div class="space-y-4 text-center">
      <div class="mx-auto inline-flex h-14 w-14 items-center justify-center rounded-2xl border border-blue-200 bg-blue-50 text-blue-700">
        <x-icon name="shield" :size="26" />
      </div>
      <div>
        <h3 class="font-display text-base font-semibold text-ink-primary">
          {{ __('refund.status.' . $refundState) }}
        </h3>
        @if (in_array($refundState, ['recorded', 'wallet'], true) && $invoice->refunded_at)
          <p class="mt-1 text-xs text-ink-muted">{{ $tz->format($invoice->refunded_at, $customerViewer, 'd M Y, H:i T') }}</p>
        @endif
      </div>

      <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 text-left text-xs space-y-2 tabular-nums">
        @if($invoice->refund_transaction_ref)
          <div class="flex justify-between gap-2">
            <span class="text-ink-muted">{{ __('Refund Reference:') }}</span>
            <span class="font-mono font-semibold text-ink-primary text-right">{{ $invoice->refund_transaction_ref }}</span>
          </div>
        @endif
        @if($refundDisplayAmount !== null)
          <div class="flex justify-between gap-2">
            <span class="text-ink-muted">{{ __('Refund amount') }}</span>
            <span class="font-mono font-semibold text-ink-primary">{{ $fx->convertFromIdr((float) $refundDisplayAmount, $activeCurrency)['formatted'] }}</span>
          </div>
        @endif
        @if($refundState === 'recorded')
          <div class="flex justify-between gap-2">
            <span class="text-ink-muted">{{ __('Transfer reference') }}</span>
            <span class="font-mono text-right">{{ $refundLedger->refund_transfer_reference }}</span>
          </div>
        @endif
        @if($isPartialRefund && $demurrageDeducted > 0)
          <div class="flex justify-between gap-2">
            <span class="text-ink-muted">{{ __('Hub Demurrage Deduction:') }}</span>
            <span class="font-mono font-semibold text-ink-primary">{{ $fx->convertFromIdr($demurrageDeducted, $activeCurrency)['formatted'] }}</span>
          </div>
        @endif
      </div>
    </div>
  @elseif($invoice->payment_status === 'CANCELLED')
    @include('customer.invoices.partials.payment-gateway-cancelled')
  @elseif($documentsBlocked)
    <p class="mb-3 text-sm">{{ $invoice->awaiting_customs_review
        ? __('Your 24-hour payment window starts once all mandatory documents are verified.')
        : __('Checkout opens once all mandatory documents are verified.') }}</p>
    <x-ui.button :href="route('customer.bookings.show', $invoice->cargo_booking_id).'#customs'" size="sm">{{ __('View document status') }}</x-ui.button>
  @elseif(empty($qrisData))
    <p>{{ __('Merchant QRIS is currently unavailable.') }}</p>
  @else
    @php
      $baseAmount = (float) ($qrisData['amount'] ?? $invoice->total_invoice_amount);
      $uniqueCode = (int) ($qrisData['unique_code'] ?? 0);
      $payableAmount = (float) ($qrisData['payable_amount'] ?? $invoice->total_invoice_amount);
      $payableInteger = (int) round($payableAmount);
      $expiresTs = isset($qrisData['expires_at']) ? (int) $qrisData['expires_at']->timestamp : (now()->timestamp + 900);
      $isInitiallyExpired = $expiresTs <= now()->timestamp;
      $qrPayloadText = $qrisData['qris_payload'] ?? $qrisData['qr_string'] ?? '';
      $qrisHash = $qrPayloadText !== '' ? md5($qrPayloadText) : '';
      $paymentCode = $qrisData['transaction_ref'] ?? $invoice->invoice_number;
      $milestonePct = \App\Modules\Shared\Services\Escrow\EscrowPolicy::percentages(\App\Modules\Shared\Services\Escrow\EscrowPolicy::MILESTONES);
      $fmtPct = static fn (mixed $v): string => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    @endphp

    <div id="qrisLiveCheckoutPanel" class="space-y-2.5" data-qris-hash="{{ $qrisHash }}" data-expires-ts="{{ $expiresTs }}">
      <div class="rounded-2xl border border-slate-200 bg-slate-50 p-2.5 text-center">
        <div
          id="qrisQrContainer"
          class="fc-qris-frame mx-auto w-full max-w-[210px] [&_svg]:w-full [&_svg]:h-auto [&_svg]:block {{ $isInitiallyExpired ? 'hidden blur-sm opacity-25 pointer-events-none select-none' : '' }}"
          @if($isInitiallyExpired) aria-hidden="true" @endif
        >
          @if(! empty($qrisData['qr_svg']))
            {!! $qrisData['qr_svg'] !!}
          @else
            <i class="fas fa-qrcode fa-7x text-slate-800" aria-hidden="true"></i>
          @endif
        </div>
        <div id="qrisExpiredNotice" class="{{ $isInitiallyExpired ? '' : 'hidden' }} mx-auto flex max-w-[240px] flex-col items-center justify-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50 px-3 py-5 text-center">
          <x-icon name="alert" :size="22" class="text-rose-700" />
          <div class="text-xs font-bold uppercase tracking-wider text-rose-700">{{ __('QRIS Code Expired') }}</div>
          <p class="text-[11px] text-rose-700">{{ __('Click Regenerate QR Code below to issue a new active QRIS.') }}</p>
        </div>
        <div class="mt-2 text-xs text-ink-secondary">
          {{ __('Expires in') }} <strong id="qrisCountdown" class="font-mono tabular-nums {{ $isInitiallyExpired ? 'text-rose-700' : 'text-amber-800' }}">{{ $isInitiallyExpired ? __('EXPIRED') : '--:--' }}</strong>
        </div>
      </div>

      <div class="rounded-xl border border-slate-200 bg-slate-50 p-2.5 text-xs space-y-1.5">
        <div class="flex items-start justify-between gap-2 pb-1.5 border-b border-border-subtle">
          <span class="text-ink-muted">{{ __('Merchant:') }}</span>
          <div class="text-right">
            <div class="font-semibold text-ink-primary">{{ $qrisData['merchant_name'] ?? 'FASTCARGO ASEAN LOGISTICS' }}</div>
            @if(! empty($qrisData['merchant_city']))
              <div class="text-[11px] text-ink-muted">{{ $qrisData['merchant_city'] }}</div>
            @endif
          </div>
        </div>
        <div class="flex justify-between gap-2">
          <span class="text-ink-muted">{{ __('Base Invoice:') }}</span>
          <span class="font-mono font-semibold text-ink-primary tabular-nums">IDR {{ number_format($baseAmount, 0, ',', '.') }}</span>
        </div>
        <div id="qrisUniqueCodeRow" class="flex justify-between gap-2 {{ $uniqueCode > 0 ? '' : 'hidden' }}">
          <span class="text-ink-muted">{{ __('Unique Verification Code:') }}</span>
          <span id="qrisUniqueCodeValue" class="font-mono font-semibold text-amber-800 tabular-nums">+ {{ number_format($uniqueCode, 0, ',', '.') }}</span>
        </div>
        <div class="flex items-center justify-between gap-2 pt-1.5 border-t border-border-subtle">
          <span class="font-semibold text-ink-primary">{{ __('Exact Payable Amount:') }}</span>
          <div class="flex items-center gap-2">
            <div class="text-right">
              <span id="qrisPayableAmount" class="block font-mono text-sm font-bold text-blue-700 tabular-nums">
                IDR {{ number_format($payableAmount, 0, ',', '.') }}
              </span>
              @if($activeCurrency !== 'IDR')
                <span class="block font-mono text-[11px] text-ink-muted tabular-nums">
                  ({{ $fx->convertFromIdr($payableAmount, $activeCurrency)['formatted'] }})
                </span>
              @endif
            </div>
            <button
              type="button"
              id="btn-copy-exact-amount"
              data-copy-value="{{ $payableInteger }}"
              aria-label="{{ __('Copy exact payable amount') }}"
              @disabled($isInitiallyExpired)
              @if($isInitiallyExpired) aria-disabled="true" @endif
              class="min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-2.5 text-xs font-semibold text-blue-700 hover:border-blue-400 hover:bg-blue-50 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 disabled:opacity-50 disabled:pointer-events-none disabled:cursor-not-allowed"
            >
              <i class="fas fa-copy" aria-hidden="true"></i>
            </button>
          </div>
        </div>
      </div>

      <div class="rounded-xl border border-slate-200 bg-slate-50 p-2.5 text-xs">
        <div class="flex items-center justify-between gap-2">
          <div class="min-w-0">
            <div class="text-[11px] uppercase tracking-wider text-ink-muted">{{ __('Payment Reference') }}</div>
            <code id="qrisPaymentCode" class="font-mono font-semibold text-blue-700 break-all">{{ $paymentCode }}</code>
          </div>
          <div class="flex shrink-0 items-center gap-1.5">
            <button
              type="button"
              id="btn-copy-payment-code"
              data-copy-value="{{ $paymentCode }}"
              data-copied-text="{{ __('Copied') }}"
              @disabled($isInitiallyExpired)
              @if($isInitiallyExpired) aria-disabled="true" @endif
              class="min-h-[38px] inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:border-blue-400 hover:bg-blue-50 hover:text-blue-700 transition cursor-pointer disabled:opacity-50 disabled:pointer-events-none disabled:cursor-not-allowed"
            >
              <i class="fas fa-copy" aria-hidden="true"></i>
              <span>{{ __('Copy Ref') }}</span>
            </button>
            @if($qrPayloadText !== '')
              <button
                type="button"
                id="btn-copy-qris-payload"
                data-copy-value="{{ $qrPayloadText }}"
                aria-label="{{ __('Copy QRIS payload string') }}"
                @disabled($isInitiallyExpired)
                @if($isInitiallyExpired) aria-disabled="true" @endif
                class="min-h-[38px] inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:border-blue-400 hover:bg-blue-50 hover:text-blue-700 transition cursor-pointer disabled:opacity-50 disabled:pointer-events-none disabled:cursor-not-allowed"
              >
                <i class="fas fa-copy" aria-hidden="true"></i>
                <span>QRIS</span>
              </button>
            @endif
          </div>
        </div>
      </div>

      <div
        id="qris-polling-status"
        class="rounded-xl border px-3 py-2 text-xs flex items-center gap-2 {{ $isInitiallyExpired ? 'border-rose-200 bg-rose-50 text-rose-800' : 'border-blue-200 bg-blue-50 text-slate-800' }}"
        role="status"
      >
        <span id="qris-polling-dot" class="h-2.5 w-2.5 rounded-full shrink-0 {{ $isInitiallyExpired ? 'bg-rose-600' : 'bg-blue-600 animate-pulse' }}" aria-hidden="true"></span>
        <span id="qris-polling-text">
          @if($isInitiallyExpired)
            {{ __('QRIS code expired. Regenerate a fresh QR code to continue payment.') }}
          @else
            {{ __('Awaiting payment confirmation') }} &hellip; <span class="text-slate-600">{{ __('(auto-checking every 2s)') }}</span>
          @endif
        </span>
      </div>

      <div class="rounded-xl border border-slate-200 bg-slate-50 p-2.5 text-xs space-y-1.5">
        <div class="font-semibold text-blue-700 flex items-center gap-1.5">
          <x-icon name="shield" :size="14" />
          <span>{{ __('3-Stage Escrow Protection:') }}</span>
        </div>
        <div class="flex flex-wrap gap-1.5">
          <x-ui.badge tone="slate" size="xs">{{ $fmtPct($milestonePct['escrow_milestone_1_percent']) }}% {{ __('Gate-In') }}</x-ui.badge>
          <x-ui.badge tone="slate" size="xs">{{ $fmtPct($milestonePct['escrow_milestone_2_percent']) }}% {{ __('Sailing') }}</x-ui.badge>
          <x-ui.badge tone="slate" size="xs">{{ $fmtPct($milestonePct['escrow_milestone_3_percent']) }}% {{ __('ePOD') }}</x-ui.badge>
        </div>
      </div>

      <form method="POST" action="{{ route('customer.invoices.pay', $invoice->id, false) }}">
        @csrf
        <input type="hidden" name="action" value="regenerate">
        <x-ui.button type="submit" variant="secondary" size="sm" icon="radar" class="w-full">
          {{ __('Regenerate QR Code') }}
        </x-ui.button>
      </form>
    </div>
  @endif
</x-ui.card>
