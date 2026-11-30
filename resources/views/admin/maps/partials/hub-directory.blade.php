<div class="shrink-0 px-3.5 py-2.5 border-b border-slate-400/15 bg-[#070D1A] space-y-2">
  <p class="text-[11px] text-slate-400 leading-snug">
    {{ __('Hubs can only be activated or deactivated to preserve historical cargo & audit integrity.') }}
  </p>

  <div class="relative">
    <label for="hubDirectorySearch" class="sr-only">{{ __('Search hub code, city, country...') }}</label>
    <x-icon name="search" :size="14" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
    <input
      id="hubDirectorySearch"
      type="search"
      placeholder="{{ __('Search hub code, city, country...') }}"
      class="fc-input w-full min-h-[40px] sm:min-h-[36px] pl-8 pr-3 py-1.5 text-xs"
    />
  </div>
</div>

<div class="flex-1 min-h-0 overflow-y-auto divide-y divide-slate-400/10 adm-thin-scroll">
  @forelse($allHubs as $hub)
    @php
      $cc = strtoupper((string) $hub->country_code);
      $hubCountryName = $countryDirectory->countryName($cc);
      $approvalTone = $hub->approval_status === 'APPROVED'
        ? 'emerald'
        : ($hub->approval_status === 'PENDING' ? 'amber' : 'crimson');
      $searchText = strtolower(trim(
        $hub->id . ' ' . $hub->name . ' ' . $hub->city . ' ' . $cc . ' ' . $hubCountryName . ' ' . $hub->hub_tier . ' ' . $hub->approval_status
      ));
    @endphp
    <article
      data-hub-search="{{ $searchText }}"
      class="px-3.5 py-2.5 hover:bg-sky-400/[0.04] transition space-y-2 min-w-0"
    >
      <div class="flex items-start justify-between gap-2 min-w-0">
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-1.5 min-w-0">
            <span class="font-mono text-[13px] font-bold text-sky-400 shrink-0">{{ $hub->id }}</span>
            <span class="text-xs font-semibold text-slate-50 truncate">{{ $hub->name }}</span>
          </div>
          <p class="mt-0.5 text-[11px] text-slate-400 truncate">
            {{ $hub->city }} &middot; {{ $hubCountryName }} &middot;
            <span class="font-mono tabular-nums">{{ number_format((float) $hub->service_radius_km, 0) }} km</span>
          </p>
        </div>

        <x-ui.badge tone="indigo" size="xs" class="shrink-0">{{ __(str_replace('_', ' ', (string) $hub->hub_tier)) }}</x-ui.badge>
      </div>

      <div class="flex flex-wrap items-center justify-between gap-2 min-w-0">
        <div class="flex flex-wrap items-center gap-1.5 min-w-0">
          <x-ui.badge :tone="$approvalTone" size="xs">{{ __(str_replace('_', ' ', (string) $hub->approval_status)) }}</x-ui.badge>
          <x-ui.badge :tone="$hub->is_active ? 'cyan' : 'slate'" size="xs" dot>
            {{ $hub->is_active ? __('ACTIVE') : __('INACTIVE') }}
          </x-ui.badge>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2 shrink-0">
          @if($hub->latitude !== null && $hub->longitude !== null)
            <button
              type="button"
              data-network-fly-lng="{{ $hub->longitude }}"
              data-network-fly-lat="{{ $hub->latitude }}"
              data-network-fly-zoom="9"
              data-network-fly-layer="hubs"
              aria-label="{{ __('Focus :name on map', ['name' => $hub->name]) }}"
              class="min-h-[44px] sm:min-h-[32px] inline-flex items-center gap-1 rounded-full border border-slate-400/20 bg-[#111B33] px-2.5 py-1 text-[11px] font-semibold text-sky-300 hover:border-sky-400/45 hover:text-white transition cursor-pointer whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
            >
              <x-icon name="crosshair" :size="12" />
              <span>{{ __('Focus') }}</span>
            </button>
          @endif

          @if($hub->approval_status === 'APPROVED')
            <form
              method="POST"
              action="{{ route('admin.hubs.toggle', $hub->id) }}"
              class="inline-block"
              onsubmit="return confirm({{ json_encode($hub->is_active ? __('Deactivate hub [:id] :name?', ['id' => $hub->id, 'name' => $hub->name]) : __('Activate hub [:id] :name?', ['id' => $hub->id, 'name' => $hub->name])) }});"
            >
              @csrf
              <button
                type="submit"
                class="min-h-[44px] sm:min-h-[32px] inline-flex items-center justify-center rounded-full border px-3 py-1 text-[11px] font-semibold transition cursor-pointer whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 {{ $hub->is_active ? 'border-slate-400/25 bg-[#111B33] text-slate-100 hover:border-rose-400/50 hover:text-[#FDA4AF] hover:bg-rose-500/10' : 'border-emerald-400/45 bg-emerald-500/20 text-[#6EE7B7] hover:bg-emerald-500/30 hover:text-white' }}"
              >
                {{ $hub->is_active ? __('Deactivate') : __('Activate') }}
              </button>
            </form>
          @elseif($hub->approval_status === 'REJECTED')
            <span class="text-[11px] font-medium text-[#FDA4AF]">{{ __('Rejected') }}</span>
          @else
            <span class="text-[11px] font-medium text-amber-300">{{ __('Pending Approval') }}</span>
          @endif
        </div>
      </div>
    </article>
  @empty
    <div class="p-4">
      <x-ui.empty-state
        icon="ship"
        :title="__('No hubs found')"
        :description="__('No hubs found for the selected filter.')"
      />
    </div>
  @endforelse

  <div class="hidden p-4" data-hub-search-empty>
    <x-ui.empty-state
      icon="search"
      :title="__('No matching records found')"
      :description="__('Try adjusting your search query.')"
    />
  </div>
</div>
