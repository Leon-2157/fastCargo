<x-ui.card
  id="pjh-roster-panel"
  title="{{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }} Hub Officers (PJH) Monitor ({{ $pjhOperators->count() }})"
  icon="users"
  padding="p-4 sm:p-5"
  class="bg-surface-1/90 backdrop-blur-xl"
>
  <x-ui.table :dense="true" :card-mobile="true">
    <x-slot:head>
      <tr>
        <th>Officer</th>
        <th>Assigned Hub</th>
        <th>Duty &amp; Account</th>
        <th>KPI</th>
        <th class="text-right">Active Consignments</th>
      </tr>
    </x-slot:head>

    @forelse($pjhOperators as $pjh)
      <tr>
        <td class="min-w-0">
          <div class="font-semibold text-ink-primary">{{ $pjh->user?->name ?? $pjh->employee_id }}</div>
          <div class="font-mono text-xs text-ink-muted truncate">
            {{ $pjh->employee_id }} &middot; {{ $pjh->user?->email ?? '' }}
          </div>
        </td>
        <td class="text-xs">
          <span class="font-mono font-semibold text-cyan-glow">{{ $pjh->assigned_hub_id }}</span>
          <span class="text-ink-muted">&mdash; {{ $pjh->hub?->name ?? 'Unassigned' }}</span>
        </td>
        <td>
          <div class="flex flex-wrap items-center gap-1.5">
            <x-ui.badge :tone="$pjh->is_on_duty ? 'emerald' : 'slate'" size="xs" dot>
              {{ $pjh->is_on_duty ? 'ON_DUTY' : 'OFF_DUTY' }}
            </x-ui.badge>
            <x-ui.badge :status="$pjh->user?->status ?? 'UNKNOWN'" size="xs">
              {{ $pjh->user?->status ?? 'UNKNOWN' }}
            </x-ui.badge>
          </div>
        </td>
        <td class="font-mono tabular-nums text-xs font-semibold text-ink-primary">
          {{ number_format((float) $pjh->kpi_rating, 2) }}
        </td>
        <td class="text-right font-mono tabular-nums font-bold text-ink-primary">
          {{ $pjh->active_bookings_count }}
        </td>
      </tr>
    @empty
      <tr>
        <td colspan="5" class="py-6">
          <x-ui.empty-state
            icon="users"
            title="No Hub Officers assigned"
            description="No Hub Officers assigned in {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }} yet."
          />
        </td>
      </tr>
    @endforelse
  </x-ui.table>
</x-ui.card>
