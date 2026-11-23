@props([
    'id',
    'title' => '',
    'subtitle' => null,
    'size' => 'md',
    'staticBackdrop' => false,
])

@php
    $sizes = [
        'sm' => 'max-w-md',
        'md' => 'max-w-xl',
        'lg' => 'max-w-3xl',
        'xl' => 'max-w-5xl',
    ];
    $sizeClass = $sizes[$size] ?? $sizes['md'];
@endphp

<div
    id="{{ $id }}"
    {{ $attributes->merge(['class' => 'modal fixed inset-0 z-[1055] overflow-y-auto p-4 sm:p-6']) }}
    tabindex="-1"
    role="dialog"
    aria-modal="true"
    aria-labelledby="{{ $id }}-title"
    aria-hidden="true"
    @if($staticBackdrop) data-bs-backdrop="static" data-fc-backdrop="static" @endif
>
    <div class="fc-modal-panel fc-spacex-frame mx-auto my-8 w-full {{ $sizeClass }} rounded-xl overflow-hidden">
        <span class="fc-corner-tl" aria-hidden="true"></span>
        <span class="fc-corner-tr" aria-hidden="true"></span>
        <span class="fc-corner-bl" aria-hidden="true"></span>
        <span class="fc-corner-br" aria-hidden="true"></span>

        <header class="flex items-start justify-between gap-4 border-b border-border-subtle px-5 py-4 min-w-0">
            <div class="min-w-0">
                <p class="fc-micro-label mb-1">CMD // DIALOG</p>
                <h2 id="{{ $id }}-title" class="font-display text-lg font-semibold tracking-tight text-ink-primary">
                    {{ $title }}
                </h2>
                @if($subtitle)
                    <p class="mt-0.5 text-xs text-ink-muted">
                        {{ $subtitle }}
                    </p>
                @endif
            </div>
            <button
                type="button"
                data-bs-dismiss="modal"
                data-fc-dismiss="modal"
                aria-label="Close modal"
                class="inline-flex min-h-[44px] min-w-[44px] shrink-0 items-center justify-center rounded-xl border border-border-subtle bg-surface-2/70 text-ink-secondary transition hover:border-border-strong hover:text-ink-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow focus-visible:ring-offset-2 focus-visible:ring-offset-canvas"
            >
                <x-icon name="close" :size="18" />
            </button>
        </header>

        <div class="p-5 text-sm text-ink-secondary min-w-0">
            {{ $slot }}
        </div>

        @isset($footer)
            <footer class="flex flex-wrap items-center justify-end gap-2.5 border-t border-border-subtle bg-surface-0/40 px-5 py-3.5 min-w-0">
                {{ $footer }}
            </footer>
        @endisset
    </div>
</div>
