@props([
    'label',
    'value',
    'trend' => null,
    'trendTone' => 'cyan',
    'icon' => null,
    'tone' => 'cyan',
    'href' => null,
    'unit' => null,
    'progress' => 78,
])

@php
    $toneColors = [
        'cyan' => ['stroke' => '#38BDF8', 'track' => 'rgba(56, 189, 248, 0.16)', 'text' => 'text-cyan-glow', 'seg' => 'bg-cyan-glow'],
        'emerald' => ['stroke' => '#10B981', 'track' => 'rgba(16, 185, 129, 0.16)', 'text' => 'text-emerald-glow', 'seg' => 'bg-emerald-glow'],
        'indigo' => ['stroke' => '#818CF8', 'track' => 'rgba(129, 140, 248, 0.16)', 'text' => 'text-indigo-glow', 'seg' => 'bg-indigo-glow'],
        'amber' => ['stroke' => '#F59E0B', 'track' => 'rgba(245, 158, 11, 0.16)', 'text' => 'text-amber-glow', 'seg' => 'bg-amber-glow'],
        'crimson' => ['stroke' => '#F43F5E', 'track' => 'rgba(244, 63, 94, 0.16)', 'text' => 'text-crimson-glow', 'seg' => 'bg-crimson-glow'],
        'slate' => ['stroke' => '#94A3B8', 'track' => 'rgba(148, 163, 184, 0.18)', 'text' => 'text-ink-secondary', 'seg' => 'bg-ink-secondary'],
    ];
    $trendTones = [
        'cyan' => 'fc-badge-cyan',
        'emerald' => 'fc-badge-emerald',
        'indigo' => 'fc-badge-indigo',
        'amber' => 'fc-badge-amber',
        'crimson' => 'fc-badge-crimson',
        'slate' => 'fc-badge-slate',
    ];

    $palette = $toneColors[$tone] ?? $toneColors['cyan'];
    $trendClass = $trendTones[$trendTone] ?? $trendTones['cyan'];
    $pct = max(10, min(100, (int) $progress));
    $circumference = 113.1;
    $dashOffset = round($circumference * (1 - $pct / 100), 2);
    $activeSegments = max(1, min(10, (int) round($pct / 10)));

    $baseClass = 'fc-glass-panel fc-spacex-frame fc-scanline-hud rounded-xl p-4 sm:p-5 min-w-0 flex flex-col justify-between gap-3';
    $interactiveClass = $href
        ? 'min-h-[44px] transition duration-150 hover:border-cyan-glow/50 hover:shadow-glow-cyan focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow focus-visible:ring-offset-2 focus-visible:ring-offset-canvas'
        : '';
@endphp

@if($href)
<a href="{{ $href }}" {{ $attributes->merge(['class' => trim($baseClass . ' ' . $interactiveClass)]) }}>
@else
<div {{ $attributes->merge(['class' => $baseClass]) }}>
@endif
    <span class="fc-corner-tl" aria-hidden="true"></span>
    <span class="fc-corner-tr" aria-hidden="true"></span>
    <span class="fc-corner-bl" aria-hidden="true"></span>
    <span class="fc-corner-br" aria-hidden="true"></span>

    <div class="flex items-start justify-between gap-3 min-w-0">
        <div class="min-w-0 flex-1">
            <p class="fc-micro-label truncate">{{ $label }}</p>
            <div class="mt-1.5 flex items-baseline gap-1.5 flex-wrap">
                <p class="font-mono tabular-nums text-2xl font-semibold text-ink-primary break-words">{{ $value }}</p>
                @if($unit)
                    <sub class="font-mono text-[10px] font-semibold uppercase tracking-wider {{ $palette['text'] }}">{{ $unit }}</sub>
                @endif
            </div>
        </div>

        <div class="relative inline-flex h-11 w-11 shrink-0 items-center justify-center">
            <svg class="h-11 w-11 -rotate-90" viewBox="0 0 44 44" fill="none" aria-hidden="true">
                <circle cx="22" cy="22" r="18" stroke="{{ $palette['track'] }}" stroke-width="2.5" />
                <circle
                    cx="22"
                    cy="22"
                    r="18"
                    stroke="{{ $palette['stroke'] }}"
                    stroke-width="2.5"
                    stroke-linecap="round"
                    stroke-dasharray="{{ $circumference }}"
                    stroke-dashoffset="{{ $dashOffset }}"
                    style="filter: drop-shadow(0 0 5px {{ $palette['stroke'] }});"
                />
            </svg>
            @if($icon)
                <span class="absolute inset-0 flex items-center justify-center {{ $palette['text'] }}">
                    <x-icon :name="$icon" :size="16" />
                </span>
            @endif
        </div>
    </div>

    <div class="space-y-2 min-w-0">
        @if($trend)
            <div class="flex items-center gap-2 min-w-0">
                <span class="fc-badge {{ $trendClass }}">{{ $trend }}</span>
            </div>
        @endif

        <div class="grid grid-cols-10 gap-1" aria-hidden="true">
            @for($seg = 1; $seg <= 10; $seg++)
                <span class="h-1 rounded-xs {{ $seg <= $activeSegments ? $palette['seg'] . ' opacity-85' : 'bg-ink-muted/20' }}"></span>
            @endfor
        </div>
    </div>
@if($href)
</a>
@else
</div>
@endif
