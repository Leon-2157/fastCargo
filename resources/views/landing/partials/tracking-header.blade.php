<section class="fc-glass-panel relative overflow-hidden rounded-2xl border border-border-hairline bg-surface-1 shadow-hud">
  <div class="h-1 w-full bg-gradient-to-r from-cyan-glow via-emerald-glow to-cyan-glow" aria-hidden="true"></div>

  <div class="p-5 sm:p-7 space-y-6">
    <div class="flex flex-col gap-4 border-b border-border-subtle pb-5 sm:flex-row sm:items-center sm:justify-between">
      <div class="space-y-1.5 min-w-0">
        <div class="flex flex-wrap items-center gap-2.5">
          <span class="font-display text-xs font-semibold uppercase tracking-widest text-ink-muted">
            {{ __('tracking.international_waybill') }}
          </span>
          <button
            type="button"
            id="copyWaybillBtn"
            data-fc-copy="{{ $booking->tracking_number }}"
            data-copy-label-target="#copyBtnText"
            data-copied-text="{{ __('tracking.copied') }}"
            class="min-h-[44px] sm:min-h-[36px] inline-flex items-center gap-1.5 rounded-lg border border-cyan-glow/35 bg-cyan-glow/10 px-2.5 py-1 text-xs font-medium text-cyan-glow hover:bg-cyan-glow/20 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
          >
            <i class="far fa-copy text-xs" aria-hidden="true"></i>
            <span id="copyBtnText">{{ __('tracking.copy') }}</span>
          </button>
        </div>
        <h1 class="font-mono text-2xl sm:text-3xl font-bold tracking-wide text-cyan-glow tabular-nums break-all">
          {{ $booking->tracking_number }}
        </h1>
      </div>

      <div class="flex flex-wrap items-center gap-2.5 shrink-0">
        <x-ui.badge
          :status="$booking->cargo_status ?? 'BOOKED'"
          size="md"
          dot
          :pulse="$isSailingStatus"
          role="status"
          aria-live="polite"
        >
          {{ __(str_replace('_', ' ', strtoupper($booking->cargo_status ?? 'BOOKED'))) }}
        </x-ui.badge>

        @if(!empty($waSupportPhone))
          <a
            href="https://wa.me/{{ $waSupportPhone }}?text={{ urlencode($booking->tracking_number) }}"
            target="_blank"
            rel="noopener noreferrer"
            class="min-h-[44px] inline-flex items-center gap-2 rounded-full border border-emerald-glow/50 bg-[#047857] px-4 py-2 text-xs sm:text-sm font-semibold text-white hover:bg-[#065F46] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-glow"
            title="{{ __('Ask FastCargo WhatsApp Support Bot') }}"
          >
            <i class="fab fa-whatsapp text-base" aria-hidden="true"></i>
            <span>{{ __('tracking.ask_bot') }}</span>
          </a>
        @endif
      </div>
    </div>

    <div class="fc-surface-elevated p-4 sm:p-5">
      <div class="grid grid-cols-1 items-center gap-5 md:grid-cols-12">
        <div class="space-y-1 md:col-span-4 min-w-0">
          <div class="flex items-center gap-2">
            <x-ui.badge tone="emerald" size="xs">{{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($pubOriginHub?->country_code) }}</x-ui.badge>
            <span class="text-[11px] font-semibold uppercase tracking-wider text-ink-muted">{{ __('tracking.origin_hub') }}</span>
          </div>
          <h2 class="font-display text-base sm:text-lg font-bold text-ink-primary break-words">
            {{ $pubOriginHub?->name ?? $booking->origin_hub_id ?? $booking->route?->origin_port_id }}
          </h2>
          <p class="text-xs font-mono text-cyan-glow">
            {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->formatHubLabel($pubOriginHub) ?: __('World Hub') }}
          </p>
        </div>

        <div class="flex flex-col items-center gap-2 md:col-span-4">
          <x-ui.badge tone="cyan" size="xs">
            {{ __($booking->service_tier ?: 'REGULAR') }} {{ __('MULTI-LEG') }}
          </x-ui.badge>
          <div class="relative flex w-full items-center justify-center py-2">
            <div class="h-0.5 w-full rounded-full bg-gradient-to-r from-cyan-glow via-emerald-glow to-cyan-glow shadow-glow-cyan"></div>
            <span class="absolute inline-flex h-9 w-9 items-center justify-center rounded-full border border-cyan-glow/60 bg-surface-0 text-cyan-glow shadow-glow-cyan" aria-hidden="true">
              @if(($booking->service_tier ?? '') === 'EXPRESS')
                <x-icon name="plane" :size="17" />
              @else
                <x-icon name="ship" :size="17" />
              @endif
            </span>
          </div>
          <span class="text-[11px] text-ink-muted">{{ __('tracking.corridor_subtitle') }}</span>
        </div>

        <div class="space-y-1 md:col-span-4 md:text-right min-w-0">
          <div class="flex items-center gap-2 md:justify-end">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-ink-muted">{{ __('tracking.destination_hub') }}</span>
            <x-ui.badge tone="crimson" size="xs">{{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($pubDestHub?->country_code) }}</x-ui.badge>
          </div>
          <h2 class="font-display text-base sm:text-lg font-bold text-ink-primary break-words">
            {{ $pubDestHub?->name ?? $booking->destination_hub_id ?? $booking->route?->destination_port_id }}
          </h2>
          <p class="text-xs font-mono text-cyan-glow">
            {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->formatHubLabel($pubDestHub) ?: __('World Hub') }}
          </p>
        </div>
      </div>
    </div>

    @php
      $rawChannel = strtoupper($booking->customs_channel ?? 'GREEN');
      $cleanChannel = str_replace(['_CHANNEL', ' CHANNEL'], '', $rawChannel);
      $channelTone = str_contains($cleanChannel, 'GREEN') ? 'emerald' : (str_contains($cleanChannel, 'YELLOW') ? 'amber' : 'crimson');
    @endphp
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <div class="fc-surface-elevated p-3.5">
        <span class="block text-[11px] font-semibold uppercase tracking-wider text-ink-muted">{{ __('tracking.service_tier') }}</span>
        <span class="mt-1 block font-display text-sm font-semibold text-ink-primary">
          {{ __($booking->service_tier ?: 'REGULAR') }} &middot; {{ __(str_replace('_', ' ', (string) ($booking->cargo_type ?? 'GENERAL'))) }}
        </span>
      </div>
      <div class="fc-surface-elevated p-3.5">
        <span class="block text-[11px] font-semibold uppercase tracking-wider text-ink-muted">{{ __('tracking.total_weight') }}</span>
        <span class="mt-1 block font-mono text-base font-semibold text-ink-primary tabular-nums">
          {{ number_format((float) ($booking->total_weight_kg ?? 0), 0) }} kg
        </span>
      </div>
      <div class="fc-surface-elevated p-3.5">
        <span class="block text-[11px] font-semibold uppercase tracking-wider text-ink-muted">{{ __('tracking.total_volume') }}</span>
        <span class="mt-1 block font-mono text-base font-semibold text-ink-primary tabular-nums">
          {{ number_format((float) ($booking->total_volume_cbm ?? 0), 2) }} CBM
        </span>
      </div>
      <div class="fc-surface-elevated p-3.5">
        <span class="block text-[11px] font-semibold uppercase tracking-wider text-ink-muted">{{ __('tracking.customs_clearance') }}</span>
        <div class="mt-1">
          <x-ui.badge :tone="$channelTone" size="sm" dot>{{ __($cleanChannel . ' CHANNEL') }}</x-ui.badge>
        </div>
      </div>
    </div>
  </div>
</section>
