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
        'primary' => 'fc-btn fc-btn-primary',
        'secondary' => 'fc-btn fc-btn-secondary',
        'emerald' => 'fc-btn bg-emerald-deep/25 hover:bg-emerald-deep/40 text-ink-primary border border-emerald-glow/60 backdrop-blur-md [clip-path:polygon(0_0,calc(100%-10px)_0,100%_10px,100%_100%,10px_100%,0_calc(100%-10px))] !rounded-none',
        'amber' => 'fc-btn bg-amber-glow/85 hover:bg-amber-glow text-canvas font-semibold border border-amber-glow [clip-path:polygon(0_0,calc(100%-10px)_0,100%_10px,100%_100%,10px_100%,0_calc(100%-10px))] !rounded-none',
        'danger' => 'fc-btn fc-btn-danger',
        'ghost' => 'fc-btn fc-btn-ghost',
    ];

    $sizes = [
        'sm' => 'min-h-[44px] min-w-[44px] px-3 py-2 text-xs gap-1.5',
        'md' => 'min-h-[44px] min-w-[44px] px-4 py-2.5 text-sm gap-2',
        'lg' => 'min-h-[48px] min-w-[44px] px-5 py-3 text-base gap-2.5',
    ];

    $iconSizes = ['sm' => 15, 'md' => 17, 'lg' => 19];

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
