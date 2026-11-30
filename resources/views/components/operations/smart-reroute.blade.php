@props(['booking', 'preview', 'apply', 'recommendations' => null, 'fallback' => false])

@php
  $rerouteLegs = ($booking->shipmentLegs ?? collect())
      ->filter(fn ($leg) => ! $leg->isLocalDeliveryStep())
      ->values();

  $hubOptions = collect();
  foreach ($rerouteLegs as $rLeg) {
      if ($rLeg->fromHub) {
          $hubOptions->put($rLeg->fromHub->id, $rLeg->fromHub->id.' - '.$rLeg->fromHub->name.' ('.$rLeg->fromHub->city.')');
      }
      if ($rLeg->toHub) {
          $hubOptions->put($rLeg->toHub->id, $rLeg->toHub->id.' - '.$rLeg->toHub->name.' ('.$rLeg->toHub->city.')');
      }
  }
  foreach (\App\Modules\Shared\Services\CockpitMapService::activeHubs() as $activeHub) {
      if (! $hubOptions->has($activeHub->id)) {
          $hubOptions->put($activeHub->id, $activeHub->id.' - '.$activeHub->name.' ('.$activeHub->city.')');
      }
  }

  $corridorPairs = $rerouteLegs
      ->map(fn ($l) => [$l->from_hub_id, $l->to_hub_id])
      ->filter(fn ($p) => ! empty($p[0]) && ! empty($p[1]))
      ->values();

  $matchingRoutes = \App\Modules\Shared\Models\Route::with(['originPort', 'destinationPort'])
      ->where('is_active', true)
      ->where(function ($q) use ($booking, $corridorPairs): void {
          if ($booking->route_id) {
              $q->orWhere('id', $booking->route_id);
          }
          foreach ($corridorPairs as [$fromId, $toId]) {
              $q->orWhere(fn ($sq) => $sq->where('origin_port_id', $fromId)->where('destination_port_id', $toId));
          }
      })
      ->get();

  $routeOptions = $matchingRoutes->mapWithKeys(fn ($r): array => [
      $r->id => ($r->originPort?->id ?? $r->origin_port_id).' -> '.($r->destinationPort?->id ?? $r->destination_port_id).' ('.$r->transport_mode.')',
  ]);

  $selectedExcludedHub = old('excluded_hub', request('excluded_hub'));
  $selectedExcludedRoute = old('excluded_route', request('excluded_route'));
@endphp

<x-ui.card :title="__('Smart Alternate Route Recommender')" icon="route">
  <p class="mb-3 font-mono text-sm text-cyan-glow">{{ $booking->tracking_number }}</p>

  @if ($errors->hasAny(['excluded_hub', 'excluded_route', 'choice', 'confirm']))
    <div class="mb-3">
      <x-ui.alert type="danger" :title="__('Reroute validation failed')">
        <ul class="list-disc pl-4 space-y-0.5 text-xs">
          @foreach (['excluded_hub', 'excluded_route', 'choice', 'confirm'] as $errField)
            @foreach ($errors->get($errField) as $errMsg)
              <li>{{ $errMsg }}</li>
            @endforeach
          @endforeach
        </ul>
      </x-ui.alert>
    </div>
  @endif

  <form action="{{ $preview }}" method="GET" class="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
    <input type="hidden" name="reroute" value="1">
    @if ($fallback)
      <input type="hidden" name="reroute_booking" value="{{ $booking->id }}">
    @endif
    <x-ui.select
      name="excluded_hub"
      :label="__('Affected Hub')"
      :placeholder="__('-- None --')"
      :options="$hubOptions->all()"
      :selected="$selectedExcludedHub"
      :error="$errors->first('excluded_hub')"
    />
    <x-ui.select
      name="excluded_route"
      :label="__('Affected Corridor')"
      :placeholder="__('-- None --')"
      :options="$routeOptions->all()"
      :selected="$selectedExcludedRoute"
      :error="$errors->first('excluded_route')"
    />
    <x-ui.button type="submit" variant="secondary">{{ __('Find Routes') }}</x-ui.button>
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
          <p class="mt-1 text-xs text-ink-muted">{{ __(':hours · IDR :tariff estimated difference', ['hours' => sprintf('%+d h', $option['delta_hours']), 'tariff' => sprintf('%+.2f', $option['delta_tariff'])]) }}</p>
          <div class="mt-3 flex flex-wrap items-center gap-3">
            <label class="inline-flex min-h-[44px] items-center gap-2 text-xs">
              <input type="checkbox" name="confirm" value="1" required> {{ __('Confirm this route change') }}
            </label>
            <x-ui.button type="submit" size="sm">{{ __('Apply Reroute') }}</x-ui.button>
          </div>
          @error('confirm')
            <p role="alert" class="mt-1 text-xs font-medium text-[#FDA4AF]">{{ $message }}</p>
          @enderror
        </form>
      @empty
        <p class="text-sm text-ink-muted">{{ __('No eligible alternate route is available.') }}</p>
      @endforelse
    </div>
  @endif
</x-ui.card>
