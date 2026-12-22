<div
  id="finPanel-corporate-credits"
  role="tabpanel"
  aria-labelledby="finTab-corporate-credits"
  data-fin-panel="corporate-credits"
  class="flex flex-col flex-1 min-h-0 {{ $initialTab === 'corporate-credits' ? '' : 'hidden' }}"
>
  <p class="shrink-0 px-4 py-3 text-xs text-slate-300">{{ __('Unused wallet credit from closed accounts. These are internal ledger entries, not bank transfers or refunds.') }}</p>
  <div class="lg:flex-1 lg:min-h-0 overflow-x-auto lg:overflow-y-auto adm-thin-scroll">
    <table class="cockpit-table-card w-full text-left text-xs text-slate-300 [&_th]:px-3 [&_td]:px-3">
      <thead>
        <tr>
          <th scope="col">{{ __('Closed Account ID') }}</th>
          <th scope="col">{{ __('Wallet Debit ID') }}</th>
          <th scope="col">{{ __('Amount') }} (IDR)</th>
          <th scope="col">{{ __('Recorded At') }} ({{ $refundTimezone }})</th>
        </tr>
      </thead>
      <tbody>
        @forelse($corporateCredits as $entry)
          <tr>
            <td class="font-mono break-all">{{ $entry->user_id }}</td>
            <td class="font-mono break-all">{{ $entry->wallet_debit_id }}</td>
            <td class="font-mono tabular-nums whitespace-nowrap">{{ number_format((float) $entry->amount_idr, 2, ',', '.') }}</td>
            <td class="whitespace-nowrap">{{ $entry->created_at->copy()->timezone($refundTimezone)->format('Y-m-d H:i') }}</td>
          </tr>
        @empty
          <tr><td colspan="4">{{ __('No account closure credits recorded yet.') }}</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
  @if($corporateCredits->hasPages())
    <footer class="shrink-0 px-4 py-2.5 border-t border-slate-400/15 bg-[#09101E]">
      {{ $corporateCredits->links() }}
    </footer>
  @endif
</div>
