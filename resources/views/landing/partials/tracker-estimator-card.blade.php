@php
  $estimatorHubs = $estimatorHubs ?? collect();
  $activeCurrency = $activeCurrency ?? 'IDR';
  $currencies = \App\Modules\Shared\Services\ExchangeRateService::SUPPORTED_CURRENCIES;
@endphp

<div id="track" class="fc-glass-panel fc-spacex-frame rounded-xl p-4 sm:p-5 space-y-4">
  <span class="fc-corner-tl" aria-hidden="true"></span>
  <span class="fc-corner-tr" aria-hidden="true"></span>
  <span class="fc-corner-bl" aria-hidden="true"></span>
  <span class="fc-corner-br" aria-hidden="true"></span>

  <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border-subtle pb-3">
    <div class="inline-flex rounded-xl border border-border-hairline bg-surface-0/85 p-0.5" role="tablist" aria-label="{{ __('Landing mission tools') }}">
      <button
        type="button"
        role="tab"
        id="tabTrackShipment"
        data-landing-tab="track"
        aria-selected="true"
        aria-controls="panelTrackShipment"
        class="fc-btn min-h-[44px] sm:min-h-[38px] px-3.5 py-1.5 text-xs font-semibold transition cursor-pointer bg-cyan-glow/20 text-cyan-glow border border-cyan-glow/50 shadow-glow-cyan"
      >
        {{ __('landing.tab_track') }}
      </button>
      <button
        type="button"
        role="tab"
        id="tabEstimateRate"
        data-landing-tab="estimate"
        aria-selected="false"
        aria-controls="panelEstimateRate"
        class="fc-btn min-h-[44px] sm:min-h-[38px] px-3.5 py-1.5 text-xs font-semibold transition cursor-pointer text-ink-secondary hover:text-ink-primary"
      >
        {{ __('landing.tab_estimate') }}
      </button>
    </div>

    <span class="fc-micro-label text-cyan-glow">{{ __('landing.tracker_eyebrow') }}</span>
  </div>

  <div id="panelTrackShipment" role="tabpanel" aria-labelledby="tabTrackShipment">
    <form id="trackForm" action="" method="GET" class="space-y-3">
      <label for="trackingInput" class="sr-only">{{ __('landing.tracker_eyebrow') }}</label>
      <div class="flex flex-col gap-2.5 sm:flex-row">
        <input type="text" id="trackingInput" name="resi" class="fc-input min-h-[44px] flex-1 font-mono text-sm" placeholder="{{ __('landing.tracker_placeholder') }}" autocomplete="off" required>
        <x-ui.button type="submit" variant="primary" size="md" icon="search" class="w-full sm:w-auto shrink-0">{{ __('landing.track_btn') }}</x-ui.button>
      </div>
    </form>
  </div>

  <div id="panelEstimateRate" role="tabpanel" aria-labelledby="tabEstimateRate" class="hidden space-y-3">
    <form id="estimateRateForm" action="{{ route('landing.estimate-rate', [], false) }}" method="POST" class="space-y-3">
      @csrf
      <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
        <div>
          <label for="estOriginHub" class="fc-label text-[11px]">{{ __('Origin Hub') }}</label>
          <select id="estOriginHub" name="origin_hub_id" class="fc-select min-h-[44px] text-xs" required>
            @foreach ($estimatorHubs as $hub)
              <option value="{{ $hub->id }}">{{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->formatHubLabel($hub) }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label for="estDestHub" class="fc-label text-[11px]">{{ __('Destination Hub') }}</label>
          <select id="estDestHub" name="destination_hub_id" class="fc-select min-h-[44px] text-xs" required>
            @foreach ($estimatorHubs as $hub)
              <option value="{{ $hub->id }}" @selected($loop->index === 1)>{{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->formatHubLabel($hub) }}</option>
            @endforeach
          </select>
        </div>
      </div>

      <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-3">
        <div>
          <label for="estWeightKg" class="fc-label text-[11px]">{{ __('Weight (kg)') }}</label>
          <input id="estWeightKg" name="weight_kg" type="number" step="0.5" min="0.5" max="50000" value="50" class="fc-input min-h-[44px] font-mono text-xs" required>
        </div>
        <div>
          <label for="estServiceTier" class="fc-label text-[11px]">{{ __('Service Tier') }}</label>
          <select id="estServiceTier" name="service_tier" class="fc-select min-h-[44px] text-xs">
            <option value="REGULAR">{{ __('REGULAR (Sea / Road)') }}</option>
            <option value="EXPRESS">{{ __('EXPRESS (Air Priority)') }}</option>
          </select>
        </div>
        <div>
          <label for="estCurrency" class="fc-label text-[11px]">{{ __('Currency') }}</label>
          <select id="estCurrency" name="currency" class="fc-select min-h-[44px] font-mono text-xs">
            @foreach ($currencies as $code)
              <option value="{{ $code }}" @selected($activeCurrency === $code)>{{ $code }}</option>
            @endforeach
          </select>
        </div>
      </div>

      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
        <p id="estimateErrorMsg" role="alert" class="hidden text-xs font-medium text-crimson-glow"></p>
        <x-ui.button type="submit" id="estimateSubmitBtn" variant="primary" size="md" icon="route" class="w-full sm:w-auto sm:ml-auto">
          {{ __('landing.tab_estimate') }}
        </x-ui.button>
      </div>
    </form>

    <div id="estimateResultCard" class="hidden rounded-xl border border-cyan-glow/40 bg-surface-0/85 p-3.5 space-y-2.5">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
          <div class="fc-micro-label text-ink-muted">{{ __('Estimated Freight & Port Dues') }}</div>
          <div id="estFormattedAmount" class="font-mono text-xl font-bold text-cyan-glow tabular-nums">-</div>
          <div id="estIdrReference" class="font-mono text-[11px] text-ink-muted tabular-nums"></div>
        </div>
        <div class="text-right space-y-1">
          <div id="estEtaLabel" class="font-mono text-xs font-semibold text-emerald-glow tabular-nums">-</div>
          <div id="estDistance" class="text-xs text-ink-secondary"></div>
          <div id="estModeMeta" class="font-mono text-[11px] text-ink-secondary">-</div>
        </div>
      </div>

      <div class="flex justify-end border-t border-border-subtle pt-2.5">
        <a id="estBookRouteLink" href="{{ rtrim((string) config('app.portal_urls.customer', 'http://customer.fastcargo.local:8080'), '/') }}/bookings/create"
          class="fc-btn fc-btn-primary min-h-[44px] inline-flex items-center gap-2 px-4 py-2 text-xs font-semibold">
          <span>{{ __('Book This Route') }}</span>
          <i class="fas fa-arrow-right text-[11px]" aria-hidden="true"></i>
        </a>
      </div>
    </div>
  </div>
</div>

