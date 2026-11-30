@props([
    'icon' => 'radar',
    'title' => __('No records found'),
    'description' => null,
])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center rounded-2xl border border-dashed border-border-hairline bg-surface-0/50 px-6 py-10 text-center min-w-0']) }}>
    <span class="mb-4 inline-flex h-12 w-12 items-center justify-center rounded-2xl border border-border-hairline bg-surface-2/80 text-cyan-glow">
        <x-icon :name="$icon" :size="24" />
    </span>

    <h3 class="font-display text-base font-semibold text-ink-primary">
        {{ $title }}
    </h3>

    @if($description)
        <p class="mt-1.5 max-w-md text-sm text-ink-muted">
            {{ $description }}
        </p>
    @endif

    @if(isset($actions) || $slot->isNotEmpty())
        <div class="mt-5 flex flex-wrap items-center justify-center gap-3">
            {{ $actions ?? '' }}
            {{ $slot }}
        </div>
    @endif
</div>
