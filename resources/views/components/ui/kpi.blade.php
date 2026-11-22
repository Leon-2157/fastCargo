@props([
    'label',
    'value',
    'trend' => null,
    'trendTone' => 'cyan',
    'icon' => null,
    'tone' => 'cyan',
    'href' => null,
])

@php
    $toneIcons = [
        'cyan' => 'border-cyan-glow/35 bg-cyan-glow/12 text-cyan-glow',
        'emerald' => 'border-emerald-glow/35 bg-emerald-glow/12 text-emerald-glow',
        'indigo' => 'border-indigo-glow/35 bg-indigo-glow/12 text-indigo-glow',
        'amber' => 'border-amber-glow/35 bg-amber-glow/12 text-amber-glow',
        'crimson' => 'border-crimson-glow/35 bg-crimson-glow/12 text-crimson-glow',
        'slate' => 'border-border-subtle bg-surface-2 text-ink-secondary',
    ];
    $trendTones = [
        'cyan' => 'border-cyan-glow/35 bg-cyan-glow/12 text-[#7DD3FC]',
        'emerald' => 'border-emerald-glow/35 bg-emerald-glow/12 text-[#6EE7B7]',
        'indigo' => 'border-indigo-glow/35 bg-indigo-glow/12 text-[#A5B4FC]',
        'amber' => 'border-amber-glow/35 bg-amber-glow/12 text-[#FCD34D]',
        'crimson' => 'border-crimson-glow/40 bg-crimson-glow/12 text-[#FDA4AF]',
        'slate' => 'border-border-subtle bg-surface-2 text-ink-secondary',
    ];

    $iconClass = $toneIcons[$tone] ?? $toneIcons['cyan'];
    $trendClass = $trendTones[$trendTone] ?? $trendTones['cyan'];
    $baseClass = 'fc-glass-panel rounded-2xl border border-border-hairline bg-surface-1 backdrop-blur-md shadow-hud p-4 sm:p-5 min-w-0 flex flex-col justify-between gap-3';
    $interactiveClass = $href
        ? 'min-h-[44px] transition duration-150 hover:border-border-strong hover:bg-surface-2/80 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow focus-visible:ring-offset-2 focus-visible:ring-offset-canvas'
        : '';
@endphp

@if($href)
<a href="{{ $href }}" {{ $attributes->merge(['class' => trim($baseClass . ' ' . $interactiveClass)]) }}>
@else
<div {{ $attributes->merge(['class' => $baseClass]) }}>
@endif
    <div class="flex items-start justify-between gap-3 min-w-0">
        <div class="min-w-0 flex-1">
            <p class="text-xs font-medium uppercase tracking-wider text-ink-muted truncate">
                {{ $label }}
            </p>
            <p class="mt-1.5 font-mono tabular-nums text-2xl font-semibold text-ink-primary break-words">
                {{ $value }}
            </p>
        </div>
        @if($icon)
            <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border {{ $iconClass }}">
                <x-icon :name="$icon" :size="20" />
            </span>
        @endif
    </div>

    @if($trend)
        <div class="flex items-center gap-2 min-w-0">
            <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 font-mono text-xs font-medium tabular-nums {{ $trendClass }}">
                {{ $trend }}
            </span>
        </div>
    @endif
@if($href)
</a>
@else
</div>
@endif
