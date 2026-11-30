@props([
    'label',
    'value',
    'tone' => 'default',
    'delta' => null,
    'deltaTone' => 'emerald',
    'icon' => null,
    'href' => null,
    'unit' => null,
])

@php
  $normalizedTone = match ($tone) {
      'cyan' => 'accent',
      'crimson' => 'red',
      default => $tone,
  };

  $borderClasses = match ($normalizedTone) {
      'accent' => 'border-[#1A73FF]/40 hover:border-[#1A73FF]/70',
      'emerald' => 'border-[#22C55E]/35 hover:border-[#22C55E]/65',
      'amber' => 'border-[#F59E0B]/35 hover:border-[#F59E0B]/65',
      'red' => 'border-[#EF4444]/40 hover:border-[#EF4444]/70',
      default => 'border-white/[0.08] hover:border-white/[0.18]',
  };

  $iconAccentClasses = match ($normalizedTone) {
      'accent' => 'text-[#3B82F6] bg-[#1A73FF]/12 border-[#1A73FF]/30',
      'emerald' => 'text-[#22C55E] bg-[#22C55E]/12 border-[#22C55E]/30',
      'amber' => 'text-[#F59E0B] bg-[#F59E0B]/12 border-[#F59E0B]/30',
      'red' => 'text-[#EF4444] bg-[#EF4444]/12 border-[#EF4444]/30',
      default => 'text-[#A1A7B3] bg-white/[0.04] border-white/[0.08]',
  };

  $deltaClasses = match ($deltaTone) {
      'accent', 'cyan' => 'bg-[#1A73FF]/14 text-[#60A5FA] border-[#1A73FF]/35',
      'amber' => 'bg-[#F59E0B]/14 text-[#FBBF24] border-[#F59E0B]/35',
      'red', 'crimson' => 'bg-[#EF4444]/14 text-[#F87171] border-[#EF4444]/35',
      'slate' => 'bg-white/[0.06] text-[#A1A7B3] border-white/[0.10]',
      default => 'bg-[#22C55E]/14 text-[#4ADE80] border-[#22C55E]/35',
  };

  $baseClass = 'rounded-xl bg-[#13161B] border p-3.5 sm:p-4 min-w-0 flex flex-col justify-between gap-2.5 transition duration-150 ' . $borderClasses;
  $interactiveClass = $href
      ? 'min-h-[44px] hover:bg-[#1A1E26] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]'
      : '';
@endphp

@if ($href)
  <a href="{{ $href }}" {{ $attributes->merge(['class' => trim($baseClass . ' ' . $interactiveClass)]) }}>
@else
  <div {{ $attributes->merge(['class' => $baseClass]) }}>
@endif
  <div class="flex items-start justify-between gap-2 min-w-0">
    <p class="text-xs font-medium text-[#A1A7B3] leading-snug break-words">{{ $label }}</p>
    @if ($icon)
      <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border {{ $iconAccentClasses }}">
        <x-icon :name="$icon" :size="14" />
      </span>
    @endif
  </div>

  <div class="flex items-baseline justify-between gap-2 flex-wrap min-w-0">
    <div class="flex items-baseline gap-1.5 min-w-0">
      <p class="font-mono tabular-nums text-2xl sm:text-[26px] font-bold tracking-tight text-[#F3F4F6] leading-none">
        {{ $value }}
      </p>
      @if ($unit)
        <span class="font-mono text-[11px] font-semibold text-[#A1A7B3]">{{ $unit }}</span>
      @endif
    </div>

    @if ($delta)
      <span class="inline-flex items-center rounded-full border px-2 py-0.5 font-mono text-[11px] font-semibold tabular-nums {{ $deltaClasses }}">
        {{ $delta }}
      </span>
    @endif
  </div>
@if ($href)
  </a>
@else
  </div>
@endif
