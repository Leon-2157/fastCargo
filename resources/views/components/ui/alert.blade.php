@props([
    'type' => 'info',
    'title' => null,
    'dismissible' => true,
])

@php
    $normalizedType = $type === 'error' ? 'danger' : $type;

    $typeStyles = [
        'info' => [
            'wrapper' => 'border-cyan-glow/35 bg-cyan-glow/10 text-ink-primary',
            'iconWrap' => 'text-cyan-glow',
            'icon' => 'info',
        ],
        'success' => [
            'wrapper' => 'border-emerald-glow/35 bg-emerald-glow/10 text-ink-primary',
            'iconWrap' => 'text-emerald-glow',
            'icon' => 'check',
        ],
        'warning' => [
            'wrapper' => 'border-amber-glow/40 bg-amber-glow/10 text-ink-primary',
            'iconWrap' => 'text-amber-glow',
            'icon' => 'alert',
        ],
        'danger' => [
            'wrapper' => 'border-crimson-glow/40 bg-crimson-glow/10 text-ink-primary',
            'iconWrap' => 'text-crimson-glow',
            'icon' => 'alert',
        ],
    ];

    $style = $typeStyles[$normalizedType] ?? $typeStyles['info'];
@endphp

<div {{ $attributes->merge(['class' => 'alert flex items-start justify-between gap-3 rounded-xl border px-4 py-3 text-sm backdrop-blur-sm min-w-0 ' . $style['wrapper']]) }} role="alert">
    <div class="flex items-start gap-3 min-w-0 flex-1">
        <span class="mt-0.5 shrink-0 {{ $style['iconWrap'] }}">
            <x-icon :name="$style['icon']" :size="18" />
        </span>
        <div class="min-w-0 flex-1 space-y-0.5">
            @if($title)
                <p class="font-display text-sm font-semibold text-ink-primary">{{ $title }}</p>
            @endif
            <div class="text-sm text-ink-secondary break-words">
                {{ $slot }}
            </div>
        </div>
    </div>

    @if($dismissible)
        <button
            type="button"
            data-bs-dismiss="alert"
            data-fc-dismiss="alert"
            aria-label="{{ __('Dismiss alert') }}"
            class="-my-1 -mr-1 inline-flex min-h-[44px] min-w-[44px] shrink-0 items-center justify-center rounded-lg text-ink-secondary transition hover:bg-surface-2 hover:text-ink-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow focus-visible:ring-offset-2 focus-visible:ring-offset-canvas"
        >
            <x-icon name="close" :size="16" />
        </button>
    @endif
</div>
