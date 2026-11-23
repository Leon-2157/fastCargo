@props([
    'photos' => collect(),
    'role' => 'customer',
])

@php
  $routeName = match ($role) {
      'admin' => 'admin.photos.show',
      'operator' => 'operator.photos.show',
      default => 'customer.photos.show',
  };
@endphp

<x-ui.card title="Cargo Condition Photo Proof" icon="radar">
  @if ($photos && $photos->isNotEmpty())
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
      @foreach ($photos as $photo)
        <figure class="fc-surface-elevated overflow-hidden rounded-xl border border-border-hairline">
          <a href="{{ route($routeName, $photo->id, false) }}" target="_blank" rel="noopener noreferrer" class="block aspect-video bg-canvas overflow-hidden">
            <img
              src="{{ route($routeName, $photo->id, false) }}"
              alt="{{ $photo->caption ?? $photo->stage }}"
              loading="lazy"
              class="h-full w-full object-cover hover:scale-105 transition-transform duration-300"
            >
          </a>
          <figcaption class="p-3 space-y-1 text-xs">
            <div class="flex items-center justify-between gap-2">
              <x-ui.badge tone="cyan" size="xs">{{ str_replace('_', ' ', $photo->stage) }}</x-ui.badge>
              <span class="font-mono text-[10px] text-ink-muted">{{ number_format($photo->size_bytes / 1024, 1) }} KB</span>
            </div>
            @if ($photo->caption)
              <p class="text-ink-secondary truncate">{{ $photo->caption }}</p>
            @endif
            <p class="font-mono text-[10px] text-ink-muted">{{ $photo->created_at?->format('d M Y H:i') }}</p>
          </figcaption>
        </figure>
      @endforeach
    </div>
  @else
    <x-ui.empty-state
      icon="radar"
      title="No inspection photos uploaded"
      description="Optional cargo condition proofs captured at Hub Receive, Incident, or e-POD stages appear here."
    />
  @endif
</x-ui.card>

