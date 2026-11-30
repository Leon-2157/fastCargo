@props([
    'title' => null,
    'subtitle' => null,
    'badge' => null,
    'badgeTone' => 'cyan',
])

@php
  $hasBreadcrumbs = isset($breadcrumbs) && trim((string) $breadcrumbs) !== '';
  $hasActions = isset($actions) && trim((string) $actions) !== '';
@endphp

@if ($hasBreadcrumbs || $hasActions)
  <div {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-2.5 min-w-0 ' . ($hasBreadcrumbs ? 'justify-between' : 'justify-end')]) }}>
    @if ($hasBreadcrumbs)
      <nav aria-label="{{ __('Breadcrumb') }}" class="flex flex-wrap items-center gap-1.5 text-xs font-medium text-ink-muted min-w-0">
        {{ $breadcrumbs }}
      </nav>
    @endif

    @if ($hasActions)
      <div class="flex flex-wrap items-center gap-2 shrink-0">
        {{ $actions }}
      </div>
    @endif
  </div>
@endif
