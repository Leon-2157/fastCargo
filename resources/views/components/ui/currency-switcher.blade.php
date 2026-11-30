@inject('fx', 'App\Modules\Shared\Services\ExchangeRateService')
@php
  $activeCurrency = $fx->activeCurrency();
  $currencies = \App\Modules\Shared\Services\ExchangeRateService::SUPPORTED_CURRENCIES;
@endphp

<div class="relative inline-flex items-center" data-fc-dropdown data-currency-switcher>
  <button
    type="button"
    data-bs-toggle="dropdown"
    data-fc-toggle="dropdown"
    aria-expanded="false"
    aria-haspopup="menu"
    aria-label="{{ __('Select display currency') }}"
    class="min-h-[44px] sm:min-h-[36px] inline-flex items-center gap-1.5 rounded-xl border border-border-hairline bg-surface-2/85 px-2.5 py-1 text-xs font-mono font-semibold text-cyan-glow hover:border-border-strong transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
  >
    <span>{{ $activeCurrency }}</span>
    <x-icon name="chevron-down" :size="13" class="text-ink-muted shrink-0" />
  </button>

  <div role="menu" class="dropdown-menu fc-spacex-frame absolute right-0 top-full mt-2 w-32 rounded-xl p-1.5 z-50">
    @foreach ($currencies as $code)
      <form action="{{ route('currency.switch', $code, false) }}" method="POST">
        @csrf
        <button
          type="submit"
          role="menuitem"
          data-currency-option="{{ $code }}"
          class="w-full min-h-[40px] flex items-center justify-between rounded-lg px-2.5 py-1.5 text-xs font-mono font-semibold transition cursor-pointer {{ $activeCurrency === $code ? 'bg-cyan-glow/20 text-cyan-glow' : 'text-ink-secondary hover:bg-surface-2 hover:text-ink-primary' }}"
        >
          <span>{{ $code }}</span>
          @if ($activeCurrency === $code)
            <x-icon name="check" :size="13" />
          @endif
        </button>
      </form>
    @endforeach
  </div>
</div>

