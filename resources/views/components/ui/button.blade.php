@props([
    'variant' => 'primary',
    'size' => 'md',
    'type' => 'button',
    'href' => null,
    'icon' => null,
    'loading' => false,
    'disabled' => false,
])

@php
    $variants = [
        'primary' => 'bg-[#0369A1] hover:bg-[#075985] text-white border border-cyan-glow/50 shadow-glow-cyan',
        'secondary' => 'bg-surface-2 hover:bg-surface-3 text-ink-primary border border-border-hairline backdrop-blur-sm',
        'emerald' => 'bg-[#047857] hover:bg-[#065F46] text-white border border-emerald-glow/40',
        'amber' => 'bg-amber-glow hover:bg-[#D97706] text-canvas font-semibold border border-amber-glow/60',
        'danger' => 'bg-[#BE123C] hover:bg-[#9F1239] text-white border border-crimson-glow/40',
        'ghost' => 'bg-transparent hover:bg-surface-2 text-ink-secondary hover:text-ink-primary border border-transparent hover:border-border-subtle',
    ];

    $sizes = [
        'sm' => 'min-h-[44px] min-w-[44px] px-3 py-2 text-xs rounded-lg gap-1.5',
        'md' => 'min-h-[44px] min-w-[44px] px-4 py-2.5 text-sm rounded-xl gap-2',
        'lg' => 'min-h-[48px] min-w-[44px] px-5 py-3 text-base rounded-xl gap-2.5',
    ];

    $iconSizes = [
        'sm' => 15,
        'md' => 17,
        'lg' => 19,
    ];

    $variantClass = $variants[$variant] ?? $variants['primary'];
    $sizeClass = $sizes[$size] ?? $sizes['md'];
    $iconSize = $iconSizes[$size] ?? 17;
    $isDisabled = $disabled || $loading;
    $disabledClass = $isDisabled ? 'opacity-60 pointer-events-none cursor-not-allowed' : 'cursor-pointer';

    $baseClass = 'inline-flex items-center justify-center font-medium transition duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow focus-visible:ring-offset-2 focus-visible:ring-offset-canvas select-none whitespace-nowrap';
    $allClasses = trim($baseClass . ' ' . $sizeClass . ' ' . $variantClass . ' ' . $disabledClass);
@endphp

@if($href)
    <a
        href="{{ $href }}"
        @if($isDisabled) aria-disabled="true" tabindex="-1" @endif
        @if($loading) aria-busy="true" @endif
        {{ $attributes->merge(['class' => $allClasses]) }}
    >
        @if($loading)
            <svg class="h-4 w-4 animate-spin shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v3a5 5 0 0 0-5 5H4z"></path>
            </svg>
        @elseif($icon)
            <x-icon :name="$icon" :size="$iconSize" />
        @endif
        {{ $slot }}
    </a>
@else
    <button
        type="{{ $type }}"
        @if($isDisabled) disabled @endif
        @if($loading) aria-busy="true" @endif
        {{ $attributes->merge(['class' => $allClasses]) }}
    >
        @if($loading)
            <svg class="h-4 w-4 animate-spin shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v3a5 5 0 0 0-5 5H4z"></path>
            </svg>
        @elseif($icon)
            <x-icon :name="$icon" :size="$iconSize" />
        @endif
        {{ $slot }}
    </button>
@endif
