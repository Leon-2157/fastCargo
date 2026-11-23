@props(['booking', 'preview', 'apply', 'recommendations' => null, 'fallback' => false])

<x-ui.card title="Smart Alternate Route Recommender" icon="route">
  <p class="mb-3 font-mono text-sm text-cyan-glow">{{ $booking->tracking_number }}</p>
  @if (session('success'))
    <x-ui.alert type="success">{{ session('success') }}</x-ui.alert>
  @endif
  <form action="{{ $preview }}" method="GET" class="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
    <input type="hidden" name="reroute" value="1">
    @if ($fallback)
      <input type="hidden" name="reroute_booking" value="{{ $booking->id }}">
    @endif
    <x-ui.input name="excluded_hub" label="Affected Hub Code" :value="request('excluded_hub')" maxlength="10" />
    <x-ui.input name="excluded_route" label="Affected Corridor ID" :value="request('excluded_route')" maxlength="36" />
    <x-ui.button type="submit" variant="secondary">Find Routes</x-ui.button>
  </form>
  @if ($recommendations !== null)
    @if ($recommendations['summary'])
      <p class="my-3 text-sm text-ink-secondary">{{ $recommendations['summary'] }}</p>
    @endif
    <div class="mt-4 space-y-3">
      @forelse ($recommendations['options'] as $option)
        <form action="{{ $apply }}" method="POST" class="rounded-xl border border-border-hairline p-3">
          @csrf
          <input type="hidden" name="excluded_hub" value="{{ request('excluded_hub') }}">
          <input type="hidden" name="excluded_route" value="{{ request('excluded_route') }}">
          <input type="hidden" name="choice" value="{{ $option['choice'] }}">
          <p class="font-mono text-sm">{{ implode(' → ', $option['hubs']) }}</p>
          <p class="mt-1 text-xs text-ink-muted">{{ sprintf('%+d h', $option['delta_hours']) }} · IDR {{ sprintf('%+.2f', $option['delta_tariff']) }} estimated difference</p>
          <div class="mt-3 flex flex-wrap items-center gap-3">
            <label class="inline-flex min-h-[44px] items-center gap-2 text-xs">
              <input type="checkbox" name="confirm" value="1" required> Confirm this route change
            </label>
            <x-ui.button type="submit" size="sm">Apply Reroute</x-ui.button>
          </div>
        </form>
      @empty
        <p class="text-sm text-ink-muted">No eligible alternate route is available.</p>
      @endforelse
    </div>
  @endif
</x-ui.card>
