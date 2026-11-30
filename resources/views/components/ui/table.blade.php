@props([
    'caption' => null,
    'dense' => false,
    'cardMobile' => false,
    'empty' => false,
])

@php
    $tableClasses = 'fc-table w-full text-left text-sm text-ink-secondary';
    if ($cardMobile) {
        $tableClasses .= ' cockpit-table-card';
    }
    if ($dense) {
        $tableClasses .= ' [&_th]:py-2 [&_td]:py-2';
    }
    $slotContent = trim((string) $slot);
@endphp

<div {{ $attributes->merge(['class' => 'min-w-0 max-w-full space-y-3']) }}>
    @isset($toolbar)
        <div class="flex flex-wrap items-center justify-between gap-3 min-w-0">
            {{ $toolbar }}
        </div>
    @endisset

    <div class="fc-table-wrap fc-spacex-frame overflow-x-auto rounded-xl min-w-0 max-w-full">
        <span class="fc-corner-tl" aria-hidden="true"></span>
        <span class="fc-corner-tr" aria-hidden="true"></span>
        <span class="fc-corner-bl" aria-hidden="true"></span>
        <span class="fc-corner-br" aria-hidden="true"></span>

        <table class="{{ $tableClasses }}">
            @if($caption)
                <caption class="border-b border-border-subtle px-4 py-2.5 text-left fc-micro-label">
                    {{ $caption }}
                </caption>
            @endif

            @isset($head)
                <thead>
                    {{ $head }}
                </thead>
            @endisset

            @if($slotContent !== '')
                <tbody>
                    {{ $slot }}
                </tbody>
            @endif
        </table>

        @if($empty && $slotContent === '')
            <div class="p-6">
                <x-ui.empty-state />
            </div>
        @endif
    </div>

    @isset($pagination)
        <div class="min-w-0 pt-1">
            {{ $pagination }}
        </div>
    @endisset
</div>
