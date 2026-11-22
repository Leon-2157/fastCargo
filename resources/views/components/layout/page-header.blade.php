@props([
    'title',
    'subtitle' => null,
    'badge' => null,
    'badgeTone' => 'cyan',
])

<div {{ $attributes->merge(['class' => 'flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between pb-4 border-b border-border-hairline min-w-0']) }}>
  <div class="min-w-0">
    @isset($breadcrumbs)
      <nav aria-label="Breadcrumb" class="mb-2 flex flex-wrap items-center gap-1.5 text-xs text-ink-muted">
        {{ $breadcrumbs }}
      </nav>
    @endisset

    <div class="flex flex-wrap items-center gap-2.5">
      <h1 class="font-display text-xl sm:text-2xl font-semibold tracking-tight text-ink-primary">
        {{ $title }}
      </h1>
      @if ($badge)
        <x-ui.badge :tone="$badgeTone" size="sm">{{ $badge }}</x-ui.badge>
      @endif
    </div>

    @if ($subtitle)
      <p class="mt-1 text-sm text-ink-secondary max-w-3xl">
        {{ $subtitle }}
      </p>
    @endif
  </div>

  @isset($actions)
    <div class="flex flex-wrap items-center gap-2 shrink-0">
      {{ $actions }}
    </div>
  @endisset
</div>
