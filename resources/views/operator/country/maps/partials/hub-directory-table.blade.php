<x-ui.card
  id="hub-directory-panel"
  title="{{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }} Hub Directory ({{ $hubs->count() }})"
  subtitle="Approved hubs can be toggled Active / Inactive non-destructively."
  icon="globe"
  padding="p-4 sm:p-5"
  class="bg-surface-1/90 backdrop-blur-xl"
>
  <x-ui.table :card-mobile="true">
    <x-slot:head>
      <tr>
        <th>Code &amp; Hub</th>
        <th>Tier &amp; Gateways</th>
        <th>Radius</th>
        <th>Assigned PJH</th>
        <th>Status</th>
        <th class="text-right">Action</th>
      </tr>
    </x-slot:head>

    @forelse($hubs as $hub)
      <tr>
        <td class="min-w-0">
          <div class="flex flex-wrap items-center gap-1.5">
            <span class="font-mono font-bold text-cyan-glow">{{ $hub->id }}</span>
            <span class="font-medium text-ink-primary">{{ $hub->name }}</span>
          </div>
          <div class="text-xs text-ink-muted">{{ $hub->city }}</div>
        </td>
        <td>
          <x-ui.badge tone="indigo" size="xs">{{ $hub->hub_tier }}</x-ui.badge>
          @if($hub->parentHub)
            <div class="mt-1 font-mono text-xs text-ink-muted">Parent: {{ $hub->parentHub->id }}</div>
          @endif
        </td>
        <td class="font-mono tabular-nums text-xs text-ink-primary whitespace-nowrap">
          {{ number_format((float) $hub->service_radius_km, 0) }} km
        </td>
        <td class="text-xs">
          @if($hub->operatorProfiles->isNotEmpty())
            <span class="text-ink-primary">
              {{ $hub->operatorProfiles->map(fn ($op) => $op->user?->name)->filter()->implode(', ') }}
            </span>
          @else
            <x-ui.badge tone="amber" size="xs">ON Fallback</x-ui.badge>
          @endif
        </td>
        <td>
          <div class="flex flex-wrap items-center gap-1.5">
            <x-ui.badge :status="$hub->approval_status" size="xs">{{ $hub->approval_status }}</x-ui.badge>
            <x-ui.badge :tone="$hub->is_active ? 'cyan' : 'slate'" size="xs" dot>
              {{ $hub->is_active ? 'ACTIVE' : 'INACTIVE' }}
            </x-ui.badge>
          </div>
        </td>
        <td class="text-right">
          @if($hub->approval_status === 'APPROVED')
            <form method="POST" action="{{ route('operator.country.hubs.toggle', $hub->id) }}" class="inline-block">
              @csrf
              <x-ui.button
                type="submit"
                :variant="$hub->is_active ? 'secondary' : 'emerald'"
                size="sm"
              >
                {{ $hub->is_active ? 'Deactivate' : 'Activate' }}
              </x-ui.button>
            </form>
          @else
            <span class="text-xs text-ink-muted">Awaiting Admin Approval</span>
          @endif
        </td>
      </tr>
    @empty
      <tr>
        <td colspan="6" class="py-6">
          <x-ui.empty-state
            icon="globe"
            title="No hubs registered"
            description="No hubs registered for {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }} yet."
          />
        </td>
      </tr>
    @endforelse
  </x-ui.table>
</x-ui.card>
