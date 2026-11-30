@extends('layouts.dashboard')

@section('title', __('Corridors & Tariff Governance'))
@section('admin-viewport-lock', '1')

@section('content')
@inject('fx', 'App\Modules\Shared\Services\ExchangeRateService')
@php
  $activeCurrency = $fx->activeCurrency();
  $fmt = fn (float $amount): string => $fx->convertFromIdr($amount, $activeCurrency)['formatted'];
  $surchargeErrorKeys = ['regular_multiplier', 'express_multiplier', 'reefer_perishable_premium', 'hazmat_premium'];
  $activeCorridorTab = $errors->hasAny($surchargeErrorKeys) ? 'surcharges' : 'create';
  $filterSearch = (string) request('search', '');
  $filterMode = strtoupper((string) request('mode', 'ALL'));
  $filterStatus = strtoupper((string) request('status', 'ALL'));
  $hasCorridorFilter = $filterSearch !== '' || $filterMode !== 'ALL' || $filterStatus !== 'ALL';
@endphp

<div class="w-full min-w-0 flex flex-col gap-3 lg:flex-1 lg:min-h-0">
  <span class="sr-only">{{ __('Corridors & Tariff Governance') }}</span>

  @if($errors->any())
    <x-ui.alert type="error" :title="__('Governance Action Rejected')" :dismissible="false" class="shrink-0">
      {{ $errors->first() }}
    </x-ui.alert>
  @endif

  <div class="grid grid-cols-1 lg:grid-cols-12 gap-3 lg:flex-1 lg:min-h-0 min-w-0">
    <section class="adm-panel lg:col-span-4 flex flex-col min-h-0 overflow-hidden" aria-label="{{ __('Corridor Controls') }}">
      <header class="shrink-0 px-3.5 py-2.5 border-b border-slate-400/15 bg-[#09101E] flex flex-wrap items-center gap-1.5" role="tablist" aria-label="{{ __('Corridor Governance Tabs') }}">
        <button
          type="button"
          id="corridorTabBtn-create"
          role="tab"
          data-corridor-tab="create"
          aria-controls="corridorTab-create"
          aria-selected="{{ $activeCorridorTab === 'create' ? 'true' : 'false' }}"
          class="adm-tab-pill min-h-[44px] sm:min-h-[36px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $activeCorridorTab === 'create' ? 'is-active' : '' }}"
        >
          <x-icon name="route" :size="14" />
          <span>{{ __('Add Corridor') }}</span>
        </button>

        <button
          type="button"
          id="corridorTabBtn-surcharges"
          role="tab"
          data-corridor-tab="surcharges"
          aria-controls="corridorTab-surcharges"
          aria-selected="{{ $activeCorridorTab === 'surcharges' ? 'true' : 'false' }}"
          class="adm-tab-pill min-h-[44px] sm:min-h-[36px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $activeCorridorTab === 'surcharges' ? 'is-active' : '' }}"
        >
          <x-icon name="shield" :size="14" />
          <span>{{ __('Surcharge Multipliers') }}</span>
        </button>
      </header>

      <div class="lg:flex-1 lg:min-h-0 overflow-y-auto adm-thin-scroll p-4">
        <div
          id="corridorTab-create"
          role="tabpanel"
          aria-labelledby="corridorTabBtn-create"
          data-corridor-panel="create"
          class="{{ $activeCorridorTab === 'create' ? '' : 'hidden' }}"
        >
          <form action="{{ route('admin.corridors.store') }}" method="POST" class="space-y-3.5">
            @csrf
            <x-ui.select
              id="create_origin_port_id"
              name="origin_port_id"
              :label="__('Origin Hub')"
              required
              :options="$hubOptions"
              :selected="old('origin_port_id')"
              :placeholder="__('Select Origin Hub')"
            />
            <x-ui.select
              id="create_destination_port_id"
              name="destination_port_id"
              :label="__('Destination Hub')"
              required
              :options="$hubOptions"
              :selected="old('destination_port_id')"
              :placeholder="__('Select Destination Hub')"
            />
            <x-ui.select
              id="create_transport_mode"
              name="transport_mode"
              :label="__('Transport Mode')"
              required
              :options="$modeOptions"
              :selected="old('transport_mode')"
            />
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <x-ui.input
                id="create_base_rate_per_kg"
                name="base_rate_per_kg"
                type="number"
                step="0.01"
                min="0.01"
                required
                :label="__('Base Rate / kg (IDR)')"
                :value="old('base_rate_per_kg')"
              />
              <x-ui.input
                id="create_estimated_transit_hours"
                name="estimated_transit_hours"
                type="number"
                min="1"
                :label="__('Est. Transit (hours)')"
                :value="old('estimated_transit_hours')"
              />
            </div>
            <label class="flex items-center gap-2.5 min-h-[44px] sm:min-h-[32px] text-xs font-medium text-slate-200 cursor-pointer">
              <input type="hidden" name="is_active" value="0">
              <input type="checkbox" name="is_active" value="1" @checked(old('is_active', '1') == '1') class="h-4 w-4 rounded accent-cyan-glow">
              <span>{{ __('Activate corridor immediately') }}</span>
            </label>
            <x-ui.button type="submit" variant="primary" size="md" icon="check" class="w-full">
              {{ __('Create Corridor') }}
            </x-ui.button>
          </form>
        </div>

        <div
          id="corridorTab-surcharges"
          role="tabpanel"
          aria-labelledby="corridorTabBtn-surcharges"
          data-corridor-panel="surcharges"
          class="{{ $activeCorridorTab === 'surcharges' ? '' : 'hidden' }}"
        >
          <form action="{{ route('admin.corridors.surcharges.update') }}" method="POST" class="space-y-3">
            @csrf
            @method('PUT')
            @foreach ([
              'regular_multiplier' => [__('REGULAR Tier Multiplier'), '1.0', __('Baseline multiplier applied to REGULAR tier linehaul charges.')],
              'express_multiplier' => [__('EXPRESS Tier Multiplier'), '1.65', __('EXPRESS tier service-level multiplier.')],
              'reefer_perishable_premium' => [__('REEFER_PERISHABLE Premium'), '0.35', __('Per-kg premium ratio applied to reefer/perishable cargo classes.')],
              'hazmat_premium' => [__('HAZMAT Premium'), '0.5', __('Per-kg premium ratio applied to hazmat cargo classes.')],
            ] as $key => [$label, $default, $hint])
              <x-ui.input
                :id="'surcharge_' . $key"
                :name="$key"
                type="number"
                step="0.01"
                min="0"
                :label="$label"
                :value="old($key, $settings[$key] ?? $default)"
                :hint="$hint"
                required
              />
            @endforeach
            <div class="pt-1">
              <x-ui.button type="submit" variant="emerald" size="md" icon="check" class="w-full">
                {{ __('Apply Surcharge Multipliers') }}
              </x-ui.button>
            </div>
          </form>
        </div>
      </div>
    </section>

    <section class="adm-table-shell lg:col-span-8 min-h-0" aria-label="{{ __('Active Corridor Matrix') }}">
      <header class="shrink-0 px-3.5 sm:px-4 py-2.5 border-b border-slate-400/15 bg-[#09101E] flex flex-col gap-2.5 min-w-0">
        <div class="flex flex-wrap items-center justify-between gap-2 min-w-0">
          <div class="flex items-center gap-2 min-w-0">
            <x-icon name="globe" :size="16" class="text-cyan-glow shrink-0" />
            <h2 class="font-display text-sm font-semibold text-slate-100 truncate">{{ __('Active Corridor Matrix') }}</h2>
          </div>
          <x-ui.badge tone="cyan" size="xs">{{ __(':count ACTIVE', ['count' => $activeCorridors ?? 0]) }}</x-ui.badge>
        </div>

        <form method="GET" action="{{ route('admin.corridors.index') }}" class="flex flex-wrap items-center gap-2 min-w-0">
          <label for="corridorSearchInput" class="sr-only">{{ __('Search corridors') }}</label>
          <input
            id="corridorSearchInput"
            type="search"
            name="search"
            value="{{ $filterSearch }}"
            placeholder="{{ __('Search hub code, name, or city...') }}"
            class="fc-input min-h-[44px] sm:min-h-[34px] flex-1 min-w-[160px] text-xs"
          >
          <label for="corridorModeFilter" class="sr-only">{{ __('Filter by mode') }}</label>
          <select id="corridorModeFilter" name="mode" class="fc-select min-h-[44px] sm:min-h-[34px] w-full sm:w-auto text-xs">
            <option value="ALL" @selected($filterMode === 'ALL')>{{ __('All Modes') }}</option>
            @foreach($modeOptions as $modeValue => $modeLabel)
              <option value="{{ $modeValue }}" @selected($filterMode === $modeValue)>{{ $modeLabel }}</option>
            @endforeach
          </select>
          <label for="corridorStatusFilter" class="sr-only">{{ __('Filter by status') }}</label>
          <select id="corridorStatusFilter" name="status" class="fc-select min-h-[44px] sm:min-h-[34px] w-full sm:w-auto text-xs">
            <option value="ALL" @selected($filterStatus === 'ALL')>{{ __('All Statuses') }}</option>
            <option value="ACTIVE" @selected($filterStatus === 'ACTIVE')>{{ __('Active') }}</option>
            <option value="INACTIVE" @selected($filterStatus === 'INACTIVE')>{{ __('Inactive') }}</option>
          </select>
          <x-ui.button type="submit" variant="primary" size="sm" icon="search" class="sm:min-h-[34px] shrink-0">
            {{ __('Filter') }}
          </x-ui.button>
          @if($hasCorridorFilter)
            <x-ui.button :href="route('admin.corridors.index')" variant="secondary" size="sm" class="sm:min-h-[34px] shrink-0">
              {{ __('Reset') }}
            </x-ui.button>
          @endif
        </form>
      </header>

      @if($corridors->isEmpty())
        <div class="flex-1 min-h-0 flex items-center justify-center p-6">
          <x-ui.empty-state
            icon="route"
            :title="$hasCorridorFilter ? __('No corridors match the current filter.') : __('No corridors registered.')"
          />
        </div>
      @else
        <div class="lg:flex-1 lg:min-h-0 overflow-x-auto lg:overflow-y-auto adm-thin-scroll">
          <table class="cockpit-table-card w-full text-left text-xs text-slate-300 [&_th]:px-3 [&_td]:px-3">
            <thead class="lg:sticky lg:top-0 lg:z-10">
              <tr>
                <th>{{ __('Corridor') }}</th>
                <th>{{ __('Mode') }}</th>
                <th>{{ __('Base Rate / kg (:currency)', ['currency' => $activeCurrency]) }}</th>
                <th>{{ __('ETA') }}</th>
                <th>{{ __('Status') }}</th>
                <th class="text-right">{{ __('Governance Actions') }}</th>
              </tr>
            </thead>
            <tbody>
              @foreach($corridors as $route)
                <tr>
                  <td data-label="{{ __('Corridor') }}" class="min-w-0">
                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Corridor') }}</span>
                    <div class="font-mono text-xs font-semibold text-cyan-glow">
                      {{ $route->originPort?->name ?? '-' }} &rarr; {{ $route->destinationPort?->name ?? '-' }}
                    </div>
                  </td>
                  <td data-label="{{ __('Mode') }}">
                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Mode') }}</span>
                    <x-ui.badge tone="indigo" size="xs">{{ __($route->transport_mode) }}</x-ui.badge>
                  </td>
                  <td data-label="{{ __('Base Rate / kg (:currency)', ['currency' => $activeCurrency]) }}" class="font-mono tabular-nums text-xs text-slate-100 whitespace-nowrap">
                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Base Rate / kg (:currency)', ['currency' => $activeCurrency]) }}</span>
                    {{ $fmt((float) ($route->base_rate_per_kg ?? 0)) }}
                  </td>
                  <td data-label="{{ __('ETA') }}" class="font-mono text-xs tabular-nums text-slate-200 whitespace-nowrap">
                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('ETA') }}</span>
                    {{ $route->estimated_transit_hours !== null ? __(':hours h', ['hours' => $route->estimated_transit_hours]) : __(':days d', ['days' => $route->transit_days ?? '-']) }}
                  </td>
                  <td data-label="{{ __('Status') }}">
                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Status') }}</span>
                    <x-ui.badge :status="$route->is_active ? 'active' : 'inactive'" size="xs" dot>
                      {{ $route->is_active ? __('ACTIVE') : __('INACTIVE') }}
                    </x-ui.badge>
                  </td>
                  <td data-label="{{ __('Governance Actions') }}" class="text-right">
                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Governance Actions') }}</span>
                    <div class="inline-flex flex-wrap items-center justify-start sm:justify-end gap-2">
                      <form action="{{ route('admin.corridors.toggle', $route->id) }}" method="POST" class="inline">
                        @csrf
                        <x-ui.button type="submit" variant="secondary" size="sm" class="sm:min-h-[34px]">
                          {{ $route->is_active ? __('Deactivate') : __('Activate') }}
                        </x-ui.button>
                      </form>
                      <x-ui.button
                        type="button"
                        variant="primary"
                        size="sm"
                        class="sm:min-h-[34px]"
                        data-fc-toggle="modal"
                        data-fc-target="#editCorridorModal"
                        data-corridor-edit
                        data-update-url="{{ route('admin.corridors.update', $route->id) }}"
                        data-corridor-label="{{ ($route->originPort?->name ?? '-') . ' -> ' . ($route->destinationPort?->name ?? '-') }}"
                        data-origin="{{ $route->origin_port_id }}"
                        data-destination="{{ $route->destination_port_id }}"
                        data-mode="{{ $route->transport_mode }}"
                        data-rate="{{ $route->base_rate_per_kg }}"
                        data-eta="{{ $route->estimated_transit_hours }}"
                        data-active="{{ $route->is_active ? '1' : '0' }}"
                      >
                        {{ __('Edit') }}
                      </x-ui.button>
                    </div>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>

        @if($corridors->hasPages())
          <footer class="shrink-0 min-w-0 px-4 py-2.5 lg:pr-[225px] border-t border-slate-400/15 bg-[#09101E]">
            <div class="min-w-0 [&_nav]:min-w-0 [&_nav>div:last-child]:flex-wrap [&_nav>div:last-child]:gap-2 [&_nav_span.inline-flex]:flex-wrap">
              {{ $corridors->onEachSide(0)->links() }}
            </div>
          </footer>
        @endif
      @endif
    </section>
  </div>
</div>

<x-ui.modal id="editCorridorModal" :data-fc-reopen="$errors->any() && old('_modal') === 'editCorridorModal' ? '1' : null" :title="__('Edit Corridor')" size="md">
  <p id="editCorridorContext" class="mb-3 text-xs font-mono text-cyan-glow"></p>
  <form id="editCorridorForm" action="{{ old('_modal') === 'editCorridorModal' && old('_record') ? route('admin.corridors.update', old('_record')) : '#' }}" method="POST" class="space-y-3.5">
    @csrf
    @method('PUT')
    <x-ui.select
      id="edit_origin_port_id"
      :selected="old('_modal') === 'editCorridorModal' ? old('origin_port_id') : null"
      :error="old('_modal') === 'editCorridorModal' ? $errors->first('origin_port_id') : null"
      name="origin_port_id"
      :label="__('Origin Hub')"
      :options="$hubOptions"
      required
    />
    <x-ui.select
      id="edit_destination_port_id"
      :selected="old('_modal') === 'editCorridorModal' ? old('destination_port_id') : null"
      :error="old('_modal') === 'editCorridorModal' ? $errors->first('destination_port_id') : null"
      name="destination_port_id"
      :label="__('Destination Hub')"
      :options="$hubOptions"
      required
    />
    <x-ui.select
      id="edit_transport_mode"
      :selected="old('_modal') === 'editCorridorModal' ? old('transport_mode') : null"
      :error="old('_modal') === 'editCorridorModal' ? $errors->first('transport_mode') : null"
      name="transport_mode"
      :label="__('Transport Mode')"
      :options="$modeOptions"
      required
    />
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
      <x-ui.input
        id="edit_base_rate_per_kg"
      :value="old('_modal') === 'editCorridorModal' ? old('base_rate_per_kg') : null"
      :error="old('_modal') === 'editCorridorModal' ? $errors->first('base_rate_per_kg') : null"
        name="base_rate_per_kg"
        type="number"
        step="0.01"
        min="0.01"
        required
        :label="__('Base Rate / kg (IDR)')"
      />
      <x-ui.input
        id="edit_estimated_transit_hours"
      :value="old('_modal') === 'editCorridorModal' ? old('estimated_transit_hours') : null"
      :error="old('_modal') === 'editCorridorModal' ? $errors->first('estimated_transit_hours') : null"
        name="estimated_transit_hours"
        type="number"
        min="1"
        :label="__('ETA (hours)')"
      />
    </div>
    <label class="flex items-center gap-2.5 min-h-[44px] sm:min-h-[32px] text-xs font-medium text-slate-200 cursor-pointer">
      <input type="hidden" name="is_active" value="0">
      <input
        id="edit_is_active"
        type="checkbox"
        name="is_active"
        value="1"
        @checked(old('_modal') === 'editCorridorModal' ? old('is_active') == '1' : true)
        class="h-4 w-4 rounded accent-cyan-glow"
      >
      <span>{{ __('Corridor active') }}</span>
    </label>
    <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-slate-400/15">
      <x-ui.button type="button" variant="secondary" size="sm" data-fc-dismiss="modal">
        {{ __('Cancel') }}
      </x-ui.button>
      <x-ui.button type="submit" variant="primary" size="sm">
        {{ __('Save Corridor') }}
      </x-ui.button>
    </div>
  </form>
</x-ui.modal>
@endsection

@push('scripts')
<script>
  (function () {
    const tabBtns = document.querySelectorAll('[data-corridor-tab]');
    const tabPanels = document.querySelectorAll('[data-corridor-panel]');

    tabBtns.forEach(function (btn) {
      btn.addEventListener('click', function () {
        const key = btn.getAttribute('data-corridor-tab');
        tabBtns.forEach(function (item) {
          const active = item.getAttribute('data-corridor-tab') === key;
          item.setAttribute('aria-selected', String(active));
          item.classList.toggle('is-active', active);
        });
        tabPanels.forEach(function (panel) {
          panel.classList.toggle('hidden', panel.getAttribute('data-corridor-panel') !== key);
        });
      });
    });

    const editForm = document.getElementById('editCorridorForm');
    const editContext = document.getElementById('editCorridorContext');
    const originEl = document.getElementById('edit_origin_port_id');
    const destEl = document.getElementById('edit_destination_port_id');
    const modeEl = document.getElementById('edit_transport_mode');
    const rateEl = document.getElementById('edit_base_rate_per_kg');
    const etaEl = document.getElementById('edit_estimated_transit_hours');
    const activeEl = document.getElementById('edit_is_active');

    document.addEventListener('click', function (ev) {
      const btn = ev.target.closest('[data-corridor-edit]');
      if (!btn || !editForm) return;
      editForm.setAttribute('action', btn.dataset.updateUrl || '#');
      if (editContext) editContext.textContent = btn.dataset.corridorLabel || '';
      if (originEl) originEl.value = btn.dataset.origin || '';
      if (destEl) destEl.value = btn.dataset.destination || '';
      if (modeEl) modeEl.value = btn.dataset.mode || '';
      if (rateEl) rateEl.value = btn.dataset.rate ?? '';
      if (etaEl) etaEl.value = btn.dataset.eta ?? '';
      if (activeEl) activeEl.checked = btn.dataset.active === '1';
    });
  })();
</script>
@endpush
