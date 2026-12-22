<div class="flex flex-wrap items-center gap-1.5 min-w-0" role="tablist" aria-label="{{ __('Financial Command Tabs') }}">
  <button
    type="button"
    id="finTab-escrow"
    role="tab"
    data-fin-tab="escrow"
    aria-controls="finPanel-escrow"
    aria-selected="{{ $initialTab === 'escrow' ? 'true' : 'false' }}"
    class="adm-tab-pill min-h-[44px] sm:min-h-[36px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $initialTab === 'escrow' ? 'is-active' : '' }}"
  >
    <span>{{ __('Escrow Ledger') }}</span>
    <span class="inline-flex items-center justify-center rounded-full bg-cyan-glow/20 px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none text-[#F8FAFC]">{{ number_format($escrowTotal) }}</span>
  </button>

  <button
    type="button"
    id="finTab-payouts"
    role="tab"
    data-fin-tab="payouts"
    aria-controls="finPanel-payouts"
    aria-selected="{{ $initialTab === 'payouts' ? 'true' : 'false' }}"
    class="adm-tab-pill min-h-[44px] sm:min-h-[36px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $initialTab === 'payouts' ? 'is-active' : '' }}"
  >
    <span>{{ __('Leg Payouts') }}</span>
    <span class="inline-flex items-center justify-center rounded-full bg-cyan-glow/20 px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none text-[#F8FAFC]">{{ number_format($payoutTotal) }}</span>
  </button>

  <button
    type="button"
    id="finTab-refunds"
    role="tab"
    data-fin-tab="refunds"
    aria-controls="finPanel-refunds"
    aria-selected="{{ $initialTab === 'refunds' ? 'true' : 'false' }}"
    class="adm-tab-pill min-h-[44px] sm:min-h-[36px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $initialTab === 'refunds' ? 'is-active' : '' }}"
  >
    {{ __('External refunds') }} <span class="font-mono tabular-nums">{{ $pendingRefunds->total() }}</span>
  </button>

  <button
    type="button"
    id="finTab-splits"
    role="tab"
    data-fin-tab="splits"
    aria-controls="finPanel-splits"
    aria-selected="{{ $initialTab === 'splits' ? 'true' : 'false' }}"
    class="adm-tab-pill min-h-[44px] sm:min-h-[36px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $initialTab === 'splits' ? 'is-active' : '' }}"
  >
    <span>{{ __('Revenue Splits') }}</span>
    <span class="inline-flex items-center justify-center rounded-full bg-cyan-glow/20 px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none text-[#F8FAFC]">{{ number_format($splitTotal) }}</span>
  </button>
  <button
    type="button"
    id="finTab-corporate-credits"
    role="tab"
    data-fin-tab="corporate-credits"
    aria-controls="finPanel-corporate-credits"
    aria-selected="{{ $initialTab === 'corporate-credits' ? 'true' : 'false' }}"
    class="adm-tab-pill min-h-[44px] sm:min-h-[36px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $initialTab === 'corporate-credits' ? 'is-active' : '' }}"
  >
    {{ __('Corporate Credit Ledger') }}
  </button>
</div>
