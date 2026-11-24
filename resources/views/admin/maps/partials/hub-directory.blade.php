<x-ui.card
  :title="'Hub Network Directory (' . $allHubs->count() . ')'"
  subtitle="Hubs can only be activated or deactivated to preserve historical cargo & audit integrity."
  icon="ship"
  padding="p-0"
  class="bg-surface-1/90 backdrop-blur-xl"
>
  <x-ui.table dense card-mobile>
    <x-slot:head>
      <tr>
        <th>Code &amp; Hub</th>
        <th>Country &amp; Tier</th>
        <th>Coverage</th>
        <th>Assigned PJH</th>
        <th>Status</th>
        <th class="text-right">Toggle</th>
      </tr>
    </x-slot:head>

    @forelse($allHubs as $hub)
      @php
        $pjhNames = $hub->operatorProfiles->map(fn ($op) => $op->user?->name)->filter()->values();
        $approvalTone = $hub->approval_status === 'APPROVED'
          ? 'emerald'
          : ($hub->approval_status === 'PENDING' ? 'amber' : 'crimson');
      @endphp
      <tr>
        <td class="min-w-0">
          <div class="font-semibold text-ink-primary">
            <span class="font-mono text-cyan-glow">{{ $hub->id }}</span> {{ $hub->name }}
          </div>
          <div class="text-xs text-ink-muted">{{ $hub->city }}</div>
        </td>
        <td>
          <div class="flex flex-wrap items-center gap-1.5">
            <x-ui.badge tone="slate" size="xs" class="font-mono">{{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($hub->country_code) }}</x-ui.badge>
            <x-ui.badge tone="indigo" size="xs">{{ $hub->hub_tier }}</x-ui.badge>
          </div>
        </td>
        <td class="font-mono text-xs tabular-nums text-ink-secondary">
          {{ number_format((float) $hub->service_radius_km, 0) }} km
        </td>
        <td class="text-xs">
          @if($pjhNames->isNotEmpty())
            <span class="text-ink-primary">{{ $pjhNames->implode(', ') }}</span>
          @else
            <span class="text-ink-muted">Fallback to {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($hub->country_code) }} ON</span>
          @endif
        </td>
        <td>
          <div class="flex flex-wrap items-center gap-1.5">
            <x-ui.badge :tone="$approvalTone" size="xs">{{ $hub->approval_status }}</x-ui.badge>
            <x-ui.badge :tone="$hub->is_active ? 'cyan' : 'slate'" size="xs" dot>
              {{ $hub->is_active ? 'ACTIVE' : 'INACTIVE' }}
            </x-ui.badge>
          </div>
        </td>
        <td class="text-right">
          @if($hub->approval_status === 'APPROVED')
            <form method="POST" action="{{ route('admin.hubs.toggle', $hub->id) }}" class="inline-block">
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
            <span class="text-xs text-ink-muted">Pending Approval</span>
          @endif
        </td>
      </tr>
    @empty
      <tr>
        <td colspan="6" class="py-6">
          <x-ui.empty-state
            icon="ship"
            title="No hubs found"
            description="No hubs found for the selected filter."
          />
        </td>
      </tr>
    @endforelse
  </x-ui.table>
</x-ui.card>
