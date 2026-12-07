@props([
    'title' => null,
    'headingLevel' => 3,
    'subtitle' => null,
    'icon' => null,
    'padding' => 'p-5',
    'interactive' => false,
    'telemetryCode' => null,
])

@php
    $hasHeader = filled($title) || filled($subtitle) || filled($icon) || isset($actions);
    $interactiveClass = $interactive
        ? 'transition duration-150 hover:border-cyan-glow/45 hover:shadow-glow-cyan'
        : '';
@endphp

<section {{ $attributes->merge(['class' => trim('fc-glass-panel fc-spacex-frame rounded-xl min-w-0 ' . $interactiveClass)]) }}>
    <span class="fc-corner-tl" aria-hidden="true"></span>
    <span class="fc-corner-tr" aria-hidden="true"></span>
    <span class="fc-corner-bl" aria-hidden="true"></span>
    <span class="fc-corner-br" aria-hidden="true"></span>

    @if($hasHeader)
        <header class="flex flex-wrap items-center justify-between gap-3 border-b border-border-subtle px-5 py-3.5 min-w-0 shrink-0">
            <div class="flex items-center gap-3 min-w-0">
                @if($icon)
                    <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-cyan-glow/35 bg-cyan-glow/10 text-cyan-glow">
                        <x-icon :name="$icon" :size="16" />
                    </span>
                @endif
                <div class="min-w-0">
                    @if($title)
                        @if((int) $headingLevel === 2)
                            <h2 class="font-display text-base font-semibold tracking-tight text-ink-primary leading-snug">{{ $title }}</h2>
                        @else
                            <h3 class="font-display text-base font-semibold tracking-tight text-ink-primary leading-snug">{{ $title }}</h3>
                        @endif
                    @endif
                    @if($subtitle)
                        <p class="mt-0.5 text-xs text-ink-muted">
                            {{ $subtitle }}
                        </p>
                    @elseif(filled($telemetryCode))
                        <p class="fc-micro-label mt-0.5">{{ $telemetryCode }}</p>
                    @endif
                </div>
            </div>

            @isset($actions)
                <div class="flex flex-wrap items-center gap-2 min-w-0 max-w-full">
                    {{ $actions }}
                </div>
            @endisset
        </header>
    @endif

    <div class="{{ $padding }} min-w-0">
        {{ $slot }}
    </div>

    @isset($footer)
        <footer class="border-t border-border-subtle bg-surface-0/40 px-5 py-3.5 rounded-b-xl min-w-0">
            {{ $footer }}
        </footer>
    @endisset
</section>
