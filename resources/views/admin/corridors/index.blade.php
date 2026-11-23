@extends('layouts.dashboard')

@section('title', 'Corridors & Tariff Governance — FastCargo Admin')

@section('content')
<div class="space-y-5 min-w-0">
  <x-layout.page-header
    title="Corridors &amp; Tariff Governance"
    subtitle="Manage ASEAN corridors, freight rates and transit times."
  />

  @if(session('success'))
    <x-ui.alert type="success" title="Change Committed" :dismissible="false">{{ session('success') }}</x-ui.alert>
  @endif
  @if(session('error') || $errors->any())
    <x-ui.alert type="error" title="Governance Action Rejected" :dismissible="false">{{ session('error') ?: $errors->first() }}</x-ui.alert>
  @endif

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
    <x-ui.card title="New Corridor" icon="route" class="lg:col-span-2">
      <form action="{{ route('admin.corridors.store') }}" method="POST" class="space-y-4">
        @csrf
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <x-ui.select name="origin_port_id" label="Origin Hub" required :options="$hubOptions" placeholder="Select Origin Hub" />
          <x-ui.select name="destination_port_id" label="Destination Hub" required :options="$hubOptions" placeholder="Select Destination Hub" />
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
          <x-ui.select name="transport_mode" label="Transport Mode" required :options="$modeOptions" />
          <x-ui.input name="base_rate_per_kg" type="number" step="0.01" min="0" label="Base Rate / kg (IDR)" />
          <x-ui.input name="estimated_transit_hours" type="number" min="1" label="Est. Transit (hours)" />
        </div>
        <label class="flex items-center gap-2 text-xs text-ink-secondary">
          <input type="hidden" name="is_active" value="0">
          <input type="checkbox" name="is_active" value="1" checked class="accent-cyan-glow" />
          Activate corridor immediately
        </label>
        <x-ui.button type="submit" variant="primary" size="md" icon="check">Create Corridor</x-ui.button>
      </form>
    </x-ui.card>

    <x-ui.card title="Tier &amp; Cargo-Class Surcharge" icon="shield">
      <form action="{{ route('admin.corridors.surcharges.update') }}" method="POST" class="space-y-4">
        @csrf
        @method('PUT')
        @foreach ([
            'regular_multiplier' => ['REGULAR Tier Multiplier', '1.0', 'Baseline multiplier applied to REGULAR tier linehaul charges.'],
            'express_multiplier' => ['EXPRESS Tier Multiplier', '1.65', 'EXPRESS tier service-level multiplier.'],
            'reefer_perishable_premium' => ['REEFER_PERISHABLE Premium', '0.35', 'Per-kg premium ratio applied to reefer/perishable cargo classes.'],
            'hazmat_premium' => ['HAZMAT Premium', '0.5', 'Per-kg premium ratio applied to hazmat cargo classes.'],
        ] as $key => [$label, $default, $hint])
          <x-ui.input
            :name="$key"
            type="number"
            step="0.01"
            min="0"
            :label="$label"
            :value="$settings[$key] ?? $default"
            :hint="$hint"
            required
          />
        @endforeach
        <x-ui.button type="submit" variant="emerald" size="md" icon="check">Apply Surcharge Multipliers</x-ui.button>
      </form>
    </x-ui.card>
  </div>

  <x-ui.card title="Active Corridor Matrix" icon="globe" :badge="($activeCorridors ?? 0) . ' ACTIVE'" padding="p-0">
    <x-ui.table card-mobile>
      <x-slot:head>
        <tr><th>Corridor</th><th>Mode</th><th>Base Rate / kg</th><th>ETA</th><th>Status</th><th>Governance Actions</th></tr>
      </x-slot:head>
      @forelse($corridors as $route)
        <tr>
          <td class="text-xs font-mono font-semibold text-cyan-glow">{{ $route->originPort?->name ?? '-' }} &rarr; {{ $route->destinationPort?->name ?? '-' }}</td>
          <td><x-ui.badge tone="indigo" size="xs">{{ $route->transport_mode }}</x-ui.badge></td>
          <td class="font-mono tabular-nums text-xs">IDR {{ number_format((float) ($route->base_rate_per_kg ?? 0), 0, ',', '.') }}</td>
          <td class="font-mono text-xs tabular-nums">{{ $route->estimated_transit_hours !== null ? $route->estimated_transit_hours . ' h' : ($route->transit_days ?? '-') . ' d' }}</td>
          <td><x-ui.badge :status="$route->is_active ? 'active' : 'inactive'" size="xs">{{ $route->is_active ? 'ACTIVE' : 'INACTIVE' }}</x-ui.badge></td>
          <td>
            <div class="flex flex-wrap gap-2">
              <form action="{{ route('admin.corridors.toggle', $route->id) }}" method="POST" class="inline">
                @csrf
                <x-ui.button type="submit" variant="secondary" size="sm">{{ $route->is_active ? 'Deactivate' : 'Activate' }}</x-ui.button>
              </form>
              <details class="text-xs">
                <summary class="cursor-pointer text-cyan-glow font-mono">Edit</summary>
                <form action="{{ route('admin.corridors.update', $route->id) }}" method="POST" class="mt-2 space-y-2 max-w-sm">
                  @csrf
                  @method('PUT')
                  <x-ui.select :id="'origin-'.$route->id" name="origin_port_id" label="Origin Hub" :options="$hubOptions" :selected="$route->origin_port_id" required />
                  <x-ui.select :id="'destination-'.$route->id" name="destination_port_id" label="Destination Hub" :options="$hubOptions" :selected="$route->destination_port_id" required />
                  <x-ui.select :id="'mode-'.$route->id" name="transport_mode" label="Transport Mode" :options="$modeOptions" :selected="$route->transport_mode" required />
                  <div class="grid grid-cols-2 gap-2">
                    <x-ui.input :id="'rate-'.$route->id" name="base_rate_per_kg" type="number" step="0.01" min="0" :label="'Base Rate / kg'" :value="$route->base_rate_per_kg" />
                    <x-ui.input :id="'eta-'.$route->id" name="estimated_transit_hours" type="number" min="1" :label="'ETA (hours)'" :value="$route->estimated_transit_hours" />
                  </div>
                  <x-ui.button type="submit" variant="primary" size="sm">Save Corridor</x-ui.button>
                </form>
              </details>
            </div>
          </td>
        </tr>
      @empty
        <tr><td colspan="6" class="py-5 text-center text-xs text-ink-muted">No corridors registered.</td></tr>
      @endforelse
    </x-ui.table>
  </x-ui.card>
  {{ $corridors->links() }}
</div>
@endsection
