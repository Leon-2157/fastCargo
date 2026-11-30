<section class="adm-panel p-5 min-w-0" aria-label="{{ __('Financial Summary') }}">
  @inject('fx', 'App\Modules\Shared\Services\ExchangeRateService')
  @inject('tz', 'App\Modules\Shared\Services\UserTimezoneService')
  @php
    $activeCurrency = $fx->activeCurrency();
    $fmt = fn (float $amount): string => $fx->convertFromIdr($amount, $activeCurrency)['formatted'];
    $adminUser = auth('admin')->user();
    $netPayable = (float) $invoice->total_invoice_amount;
    $promoDiscount = (float) ($invoice->promo_discount_idr ?? 0);
    $creditUsed = (float) ($invoice->credit_used_idr ?? 0);
    $grossTotal = round($netPayable + $promoDiscount + $creditUsed, 2);
    $settledEscrowBase = round($netPayable + $creditUsed, 2);
  @endphp
  <header class="flex items-center gap-2.5 pb-3.5 mb-4 border-b border-slate-400/15">
    <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-cyan-glow/30 bg-cyan-glow/10 text-cyan-glow">
      <x-icon name="file" :size="16" />
    </span>
    <h2 class="font-display text-sm font-semibold text-slate-100">{{ __('Financial Summary') }}</h2>
  </header>

  <div class="adm-panel-elevated p-4 text-center mb-4">
    <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ __('Total Invoice Amount') }}</div>
    <div class="mt-1 font-mono text-2xl font-bold text-cyan-glow tabular-nums">
      {{ $fmt($netPayable) }}
    </div>
    @if($promoDiscount > 0 || $creditUsed > 0)
      <div class="mt-1 text-[11px] font-mono text-slate-400 tabular-nums">
        {{ __('Gross Freight') }}: {{ $fmt($grossTotal) }}
      </div>
    @endif
  </div>

  <dl class="space-y-2.5 text-xs">
    <div class="flex items-center justify-between gap-2 border-b border-slate-400/15 pb-2">
      <dt class="text-slate-400">{{ __('Invoice Number') }}</dt>
      <dd class="font-mono font-bold text-cyan-glow tabular-nums">{{ $invoice->invoice_number }}</dd>
    </div>

    <div class="flex items-center justify-between gap-2 border-b border-slate-400/15 pb-2">
      <dt class="text-slate-400">{{ __('Payment Status') }}</dt>
      <dd>
        <x-ui.badge :tone="$statusBadge['tone']" size="xs">{{ __(str_replace('_', ' ', (string) $invoice->payment_status)) }}</x-ui.badge>
      </dd>
    </div>

    @if($promoDiscount > 0 || $creditUsed > 0)
      <div class="flex items-center justify-between gap-2 border-b border-slate-400/15 pb-2">
        <dt class="text-slate-400">{{ __('Gross Freight') }}</dt>
        <dd class="font-mono font-semibold text-slate-100 tabular-nums">{{ $fmt($grossTotal) }}</dd>
      </div>
      @if($promoDiscount > 0)
        <div class="flex items-center justify-between gap-2 border-b border-slate-400/15 pb-2">
          <dt class="text-slate-400">
            {{ __('Promo Discount') }}
            @if($invoice->promo_code)
              <span class="font-mono text-cyan-glow">({{ $invoice->promo_code }})</span>
            @endif
          </dt>
          <dd class="font-mono font-semibold text-[#6EE7B7] tabular-nums">- {{ $fmt($promoDiscount) }}</dd>
        </div>
      @endif
      @if($creditUsed > 0)
        <div class="flex items-center justify-between gap-2 border-b border-slate-400/15 pb-2">
          <dt class="text-slate-400">{{ __('Credit Wallet Applied') }}</dt>
          <dd class="font-mono font-semibold text-[#6EE7B7] tabular-nums">- {{ $fmt($creditUsed) }}</dd>
        </div>
        <div class="flex items-center justify-between gap-2 border-b border-slate-400/15 pb-2">
          <dt class="text-slate-400">{{ __('Escrow Funded Value') }}</dt>
          <dd class="font-mono font-semibold text-slate-100 tabular-nums">{{ $fmt($settledEscrowBase) }}</dd>
        </div>
      @endif
    @endif

    <div class="flex items-center justify-between gap-2 border-b border-slate-400/15 pb-2">
      <dt class="text-slate-400">{{ __('Issue Date') }}</dt>
      <dd class="font-mono text-slate-300 tabular-nums">{{ $invoice->created_at ? $tz->format($invoice->created_at, $adminUser, 'd M Y, H:i T') : '-' }}</dd>
    </div>

    <div class="flex items-center justify-between gap-2 border-b border-slate-400/15 pb-2">
      <dt class="text-slate-400">{{ __('Due Date') }}</dt>
      <dd class="font-mono font-semibold text-slate-100 tabular-nums">
        {{ $invoice->due_date ? \Carbon\Carbon::parse($invoice->due_date)->format('d M Y') : '-' }}
      </dd>
    </div>

    <div class="flex items-center justify-between gap-2">
      <dt class="text-slate-400">{{ __('Settled Timestamp') }}</dt>
      <dd class="font-mono text-slate-300 tabular-nums">
        {{ $invoice->paid_at ? $tz->format($invoice->paid_at, $adminUser, 'd M Y, H:i T') : __('Pending Settlement') }}
      </dd>
    </div>

    @if($invoice->refundDisbursementState())
      <p class="text-xs text-ink-muted">{{ __('refund.status.' . $invoice->refundDisbursementState()) }}</p>
    @endif
    @if($invoice->refunded_at || $invoice->refund_transaction_ref)
      <div class="pt-3 border-t border-slate-400/15 space-y-2">
        <div class="flex items-center justify-between gap-2">
          <dt class="text-slate-400">{{ __('Refunded Amount') }}</dt>
          <dd class="font-mono font-bold text-[#7DD3FC] tabular-nums">
            {{ $fmt((float) ($invoice->refunded_amount ?? 0)) }}
          </dd>
        </div>
        <div class="flex items-center justify-between gap-2">
          <dt class="text-slate-400">{{ __('Refund Reference') }}</dt>
          <dd class="font-mono text-cyan-glow break-all text-right">{{ $invoice->refund_transaction_ref ?? '-' }}</dd>
        </div>
        <div class="flex items-center justify-between gap-2">
          <dt class="text-slate-400">{{ __('Refunded Timestamp') }}</dt>
          <dd class="font-mono text-slate-300 tabular-nums">
            {{ $invoice->refunded_at ? $tz->format($invoice->refunded_at, $adminUser, 'd M Y, H:i T') : '-' }}
          </dd>
        </div>
      </div>
    @endif
  </dl>
</section>

<section class="adm-panel p-5 min-w-0" aria-label="{{ __('Billed Shipper Account') }}">
  <header class="flex items-center gap-2.5 pb-3.5 mb-4 border-b border-slate-400/15">
    <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-cyan-glow/30 bg-cyan-glow/10 text-cyan-glow">
      <x-icon name="users" :size="16" />
    </span>
    <h2 class="font-display text-sm font-semibold text-slate-100">{{ __('Billed Shipper Account') }}</h2>
  </header>

  @php
    $shipper = $invoice->user ?? $invoice->booking?->shipper;
    $shipperAddress = $shipper?->addresses?->first();
  @endphp

  @if($shipper)
    <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
      <div class="adm-panel-elevated p-3 min-w-0">
        <dt class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ __('Account Owner') }}</dt>
        <dd class="mt-0.5 min-w-0">
          <a
            href="{{ route('admin.users.show', $shipper->id) }}"
            class="inline-flex min-h-[44px] sm:min-h-0 items-center font-semibold text-cyan-glow hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow rounded break-words"
          >
            {{ $shipper->name }}
          </a>
        </dd>
      </div>

      <div class="adm-panel-elevated p-3 min-w-0">
        <dt class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ __('Phone') }}</dt>
        <dd class="mt-1 font-mono text-slate-100 tabular-nums break-all">{{ $shipper->phone ?? '-' }}</dd>
      </div>

      <div class="sm:col-span-2 adm-panel-elevated p-3 min-w-0">
        <dt class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ __('Email') }}</dt>
        <dd class="mt-1 text-slate-100 break-all">{{ $shipper->email }}</dd>
      </div>

      <div class="sm:col-span-2 adm-panel-elevated p-3 min-w-0">
        <dt class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ __('Address') }}</dt>
        <dd class="mt-1 text-slate-300 break-words">
          {{ $shipperAddress ? collect([$shipperAddress->street, $shipperAddress->city, $shipperAddress->country])->filter()->implode(', ') : '-' }}
        </dd>
      </div>
    </dl>
  @else
    <p class="text-xs text-slate-400">{{ __('No shipper account attached to this invoice.') }}</p>
  @endif
</section>
