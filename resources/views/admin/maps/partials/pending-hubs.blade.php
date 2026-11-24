<x-ui.card
  :title="'Pending Hub Proposals Requiring Admin Approval (' . $pendingHubs->count() . ')'"
  icon="map"
  padding="p-0"
  class="bg-surface-1/90 backdrop-blur-xl"
>
  <x-slot:actions>
    <x-ui.badge tone="amber" size="xs">Compare Coordinates &amp; Radius Before Activating</x-ui.badge>
  </x-slot:actions>

  <x-ui.table card-mobile>
    <x-slot:head>
      <tr>
        <th>Proposed Hub</th>
        <th>Country &amp; Tier</th>
        <th>Coordinates &amp; Radius</th>
        <th>Nearest Existing Hub</th>
        <th>Proposed By</th>
        <th class="text-right">Decision</th>
      </tr>
    </x-slot:head>

    @forelse($pendingHubs as $pending)
      @php
        $cc = strtoupper((string) $pending->country_code);
        $nearestHub = null;
        $nearestDist = null;
        foreach ($approvedByCountry->get($cc, collect()) as $existing) {
          $dist = \App\Modules\Shared\Services\Maps\BaseMapBuilder::haversineKm(
            (float) $pending->latitude,
            (float) $pending->longitude,
            (float) $existing->latitude,
            (float) $existing->longitude
          );
          if ($nearestDist === null || $dist < $nearestDist) {
            $nearestDist = $dist;
            $nearestHub = $existing;
          }
        }
      @endphp
      <tr>
        <td class="min-w-0">
          <div class="font-semibold text-ink-primary">
            <span class="font-mono text-cyan-glow">[{{ $pending->id }}]</span> {{ $pending->name }}
          </div>
          <div class="text-xs text-ink-muted">{{ $pending->city }}</div>
        </td>
        <td>
          <div class="flex flex-wrap items-center gap-1.5">
            <x-ui.badge tone="indigo" size="xs" class="font-mono">{{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($cc) }}</x-ui.badge>
            <x-ui.badge tone="cyan" size="xs">{{ $pending->hub_tier }}</x-ui.badge>
          </div>
          @if($pending->parentHub)
            <div class="mt-1 font-mono text-xs text-ink-muted">Parent: {{ $pending->parentHub->id }}</div>
          @endif
        </td>
        <td class="font-mono text-xs tabular-nums">
          <div class="text-ink-primary">
            {{ number_format((float) $pending->latitude, 5) }}, {{ number_format((float) $pending->longitude, 5) }}
          </div>
          <div class="text-ink-muted">Radius: {{ number_format((float) $pending->service_radius_km, 0) }} km</div>
        </td>
        <td class="text-xs tabular-nums">
          @if($nearestHub)
            <div class="font-semibold text-ink-primary">[{{ $nearestHub->id }}] {{ $nearestHub->name }}</div>
            <div class="{{ $nearestDist < 20 ? 'text-[#FDA4AF] font-semibold' : 'text-ink-muted' }}">
              {{ number_format($nearestDist, 1) }} km away (existing radius {{ number_format((float) $nearestHub->service_radius_km, 0) }} km)
            </div>
          @else
            <span class="text-ink-muted">First hub in {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($cc) }}</span>
          @endif
        </td>
        <td class="text-xs">
          <div class="font-medium text-ink-primary">{{ $pending->proposedBy?->name ?? 'Country Operator' }}</div>
          <div class="text-ink-muted">{{ $pending->proposedBy?->email ?? '' }}</div>
        </td>
        <td class="text-right">
          <div class="inline-flex flex-wrap items-center justify-end gap-2">
            <form method="POST" action="{{ route('admin.hubs.approve', $pending->id) }}">
              @csrf
              <x-ui.button type="submit" variant="emerald" size="sm" icon="check">
                Approve
              </x-ui.button>
            </form>
            <form method="POST" action="{{ route('admin.hubs.reject', $pending->id) }}">
              @csrf
              <x-ui.button type="submit" variant="danger" size="sm" icon="close">
                Reject
              </x-ui.button>
            </form>
          </div>
        </td>
      </tr>
    @empty
      <tr>
        <td colspan="6" class="py-6">
          <x-ui.empty-state
            icon="map"
            title="No pending hub proposals"
            description="No pending hub proposals awaiting Admin approval."
          />
        </td>
      </tr>
    @endforelse
  </x-ui.table>
</x-ui.card>
