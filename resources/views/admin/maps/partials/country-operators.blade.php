<x-ui.card
  :title="'National Operators (ON) Registry (' . $countryOperators->count() . ')'"
  icon="globe"
  padding="p-0"
  class="bg-surface-1/90 backdrop-blur-xl"
>
  <x-ui.table card-mobile>
    <x-slot:head>
      <tr>
        <th>Country</th>
        <th>National Operator</th>
        <th>Employee ID</th>
        <th>Duty &amp; Account</th>
        <th class="text-right">Inspect</th>
      </tr>
    </x-slot:head>

    @forelse($countryOperators as $on)
      <tr>
        <td>
          <x-ui.badge tone="slate" size="xs" class="font-mono">{{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($on->country_code) }}</x-ui.badge>
        </td>
        <td class="min-w-0">
          <div class="font-semibold text-ink-primary">{{ $on->user?->name ?? 'Unlinked User' }}</div>
          <div class="text-xs text-ink-muted">{{ $on->user?->email ?? '' }}</div>
        </td>
        <td class="font-mono text-xs text-ink-secondary tabular-nums">{{ $on->employee_id }}</td>
        <td>
          <div class="flex flex-wrap items-center gap-1.5">
            <x-ui.badge :tone="$on->is_on_duty ? 'emerald' : 'slate'" size="xs" dot>
              {{ $on->is_on_duty ? 'ON_DUTY' : 'OFF_DUTY' }}
            </x-ui.badge>
            <x-ui.badge :status="$on->user?->status === 'ACTIVE' ? 'active' : 'rejected'" size="xs">
              {{ $on->user?->status ?? 'UNKNOWN' }}
            </x-ui.badge>
          </div>
        </td>
        <td class="text-right">
          <div class="inline-flex flex-wrap items-center justify-end gap-2">
            <x-ui.button :href="route('admin.maps.network', ['country' => $on->country_code])" variant="secondary" size="sm" icon="search">
              Drill Down
            </x-ui.button>
            @if($on->user_id)
              <x-ui.button :href="route('admin.users.show', $on->user_id)" variant="ghost" size="sm">
                User
              </x-ui.button>
            @endif
          </div>
        </td>
      </tr>
    @empty
      <tr>
        <td colspan="5" class="py-6">
          <x-ui.empty-state
            icon="users"
            title="No National Operators registered"
            description="No National Operators registered yet."
          />
        </td>
      </tr>
    @endforelse
  </x-ui.table>
</x-ui.card>
