@props([
    'leg',
    'fromLabel' => null,
    'toLabel' => null,
    'actionable' => false,
    'highlightTone' => 'accent',
    'statusLabel' => null,
])

@php
  $legTypeRaw = (string) ($leg->leg_type ?? 'LEG');
  $legTypeLabel = __(ucwords(strtolower(str_replace('_', ' ', $legTypeRaw))));
  $transportMode = strtoupper((string) ($leg->transport_mode ?? 'TRUCK'));
  $slaStatus = strtoupper((string) ($leg->sla_status ?? 'ON_TRACK'));
  $legStatus = strtoupper((string) ($leg->status ?? 'PENDING'));

  $borderClass = match (true) {
      $legStatus === 'FAILED' || $slaStatus === 'BREACHED' => 'border-[#EF4444]/55',
      $actionable && $highlightTone === 'emerald' => 'border-[#22C55E]/60 shadow-[0_0_0_1px_rgba(34,197,94,0.2)]',
      $actionable => 'border-[#1A73FF]/65 shadow-[0_0_0_1px_rgba(26,115,255,0.25)]',
      default => 'border-white/[0.08]',
  };
@endphp

<article {{ $attributes->merge(['class' => 'rounded-xl bg-[#13161B] border p-3.5 sm:p-4 space-y-2.5 min-w-0 transition ' . $borderClass]) }}>
  <div class="flex flex-wrap items-center justify-between gap-2 min-w-0">
    <div class="flex flex-wrap items-center gap-2 min-w-0">
      <span class="font-mono text-xs font-bold text-[#F3F4F6] tabular-nums">
        {{ __('Leg #:seq', ['seq' => $leg->sequence_order]) }}
      </span>
      <span class="text-xs font-medium text-[#A1A7B3]">{{ $legTypeLabel }}</span>
      <span class="inline-flex items-center rounded-full bg-white/[0.06] border border-white/[0.08] px-2 py-0.5 font-mono text-[10px] font-semibold uppercase tracking-wider text-[#A1A7B3]">
        {{ __($transportMode) }}
      </span>
    </div>

    <div class="flex flex-wrap items-center gap-1.5 shrink-0">
      @if ($slaStatus === 'BREACHED')
        <x-ui.badge tone="crimson" size="xs" dot pulse>{{ __('SLA BREACHED') }}</x-ui.badge>
      @elseif ($slaStatus === 'WARNING')
        <x-ui.badge tone="amber" size="xs" dot>{{ __('SLA WARNING') }}</x-ui.badge>
      @endif

      @if (isset($badge) && trim((string) $badge) !== '')
        {{ $badge }}
      @else
        <x-ui.badge :status="$leg->status" size="xs" data-leg-status-id="{{ $leg->id }}">
          {{ $statusLabel ?? __(str_replace('_', ' ', (string) $leg->status)) }}
        </x-ui.badge>
      @endif
    </div>
  </div>

  <div class="flex flex-wrap items-center justify-between gap-2 text-xs min-w-0">
    <div class="font-medium text-[#F3F4F6] break-words min-w-0">
      <span>{{ $fromLabel ?? __('Pickup') }}</span>
      <span class="mx-1 text-[#3B82F6]" aria-hidden="true">&rarr;</span>
      <span>{{ $toLabel ?? __('Delivery') }}</span>
    </div>
    <span class="font-mono tabular-nums text-[#A1A7B3] shrink-0">
      {{ $leg->distance_km === null ? '-' : number_format((float) $leg->distance_km, 2) . ' km' }}
    </span>
  </div>

  @if (isset($actions) && trim((string) $actions) !== '')
    <div class="pt-1 flex flex-col sm:flex-row flex-wrap items-stretch sm:items-center gap-2 [&>form]:flex-auto [&>form]:max-w-full [&>form>button]:w-full [&>form>button]:whitespace-normal [&>form>button]:min-h-[44px] [&>a]:flex-1 [&>a]:min-h-[44px] [&>button]:min-h-[44px]">
      {{ $actions }}
    </div>
  @elseif (isset($slot) && trim((string) $slot) !== '')
    <div class="pt-0.5 text-xs text-[#A1A7B3]">
      {{ $slot }}
    </div>
  @endif
</article>
