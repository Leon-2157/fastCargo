@props([
    'title' => null,
    'subtitle' => null,
    'icon' => null,
    'padding' => 'p-5',
    'interactive' => false,
])

@php
    $hasHeader = filled($title) || filled($subtitle) || filled($icon) || isset($actions);
    $interactiveClass = $interactive
        ? 'transition duration-150 hover:border-border-strong hover:bg-surface-2/75'
        : '';
@endphp

<section {{ $attributes->merge(['class' => trim('fc-glass-panel rounded-2xl border border-border-hairline bg-surface-1 backdrop-blur-md shadow-hud min-w-0 ' . $interactiveClass)]) }}>
    @if($hasHeader)
        <header class="flex flex-wrap items-start justify-between gap-3 border-b border-border-subtle px-5 py-4 min-w-0">
            <div class="flex items-start gap-3 min-w-0">
                @if($icon)
                    <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-border-hairline bg-surface-2 text-cyan-glow">
                        <x-icon :name="$icon" :size="18" />
                    </span>
                @endif
                <div class="min-w-0">
                    @if($title)
                        <h3 class="font-display text-base font-semibold tracking-tight text-ink-primary">
                            {{ $title }}
                        </h3>
                    @endif
                    @if($subtitle)
                        <p class="mt-0.5 text-xs text-ink-muted">
                            {{ $subtitle }}
                        </p>
                    @endif
                </div>
            </div>

            @isset($actions)
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    {{ $actions }}
                </div>
            @endisset
        </header>
    @endif

    <div class="{{ $padding }} min-w-0">
        {{ $slot }}
    </div>

    @isset($footer)
        <footer class="border-t border-border-subtle bg-surface-0/40 px-5 py-3.5 rounded-b-2xl min-w-0">
            {{ $footer }}
        </footer>
    @endisset
</section>
