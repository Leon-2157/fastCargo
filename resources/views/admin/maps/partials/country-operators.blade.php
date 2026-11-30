<div class="flex-1 min-h-0 overflow-y-auto divide-y divide-slate-400/10 adm-thin-scroll">
  @forelse($countryOperators as $on)
    @php
      $cc = strtoupper((string) $on->country_code);
      $opCountryName = $countryDirectory->countryName($cc);
      $opMarker = $countryOpsMarkersByCode->get($cc);
    @endphp
    <article class="px-3.5 py-2.5 hover:bg-sky-400/[0.04] transition space-y-2 min-w-0">
      <div class="flex items-start justify-between gap-2 min-w-0">
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-1.5 min-w-0">
            <x-ui.badge tone="slate" size="xs" class="font-mono shrink-0">{{ $opCountryName }}</x-ui.badge>
            <span class="text-xs font-semibold text-slate-50 truncate">{{ $on->user?->name ?? __('Unlinked User') }}</span>
          </div>
          <p class="mt-0.5 text-[11px] text-slate-400 truncate">
            <span class="font-mono tabular-nums text-slate-300">{{ $on->employee_id }}</span>
            @if($on->user?->email)
              &middot; {{ $on->user->email }}
            @endif
          </p>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-1 shrink-0">
          <x-ui.badge :tone="$on->is_on_duty ? 'emerald' : 'slate'" size="xs" dot>
            {{ $on->is_on_duty ? __('ON_DUTY') : __('OFF_DUTY') }}
          </x-ui.badge>
          <x-ui.badge :status="$on->user?->status === 'ACTIVE' ? 'active' : 'rejected'" size="xs">
            {{ $on->user?->status ?? __('UNKNOWN') }}
          </x-ui.badge>
        </div>
      </div>

      <div class="flex flex-wrap items-center justify-end gap-2 min-w-0">
        @if($opMarker && isset($opMarker['lng'], $opMarker['lat']))
          <button
            type="button"
            data-network-fly-lng="{{ $opMarker['lng'] }}"
            data-network-fly-lat="{{ $opMarker['lat'] }}"
            data-network-fly-zoom="{{ $opMarker['drill_zoom'] ?? 6 }}"
            data-network-fly-layer="country_ops"
            aria-label="{{ __('Focus :name on map', ['name' => $opCountryName]) }}"
            class="min-h-[44px] sm:min-h-[32px] inline-flex items-center gap-1 rounded-full border border-slate-400/20 bg-[#111B33] px-2.5 py-1 text-[11px] font-semibold text-sky-300 hover:border-sky-400/45 hover:text-white transition cursor-pointer whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
          >
            <x-icon name="crosshair" :size="12" />
            <span>{{ __('Focus') }}</span>
          </button>
        @endif

        <a
          href="{{ route('admin.maps.network', ['country' => $on->country_code]) }}"
          class="min-h-[44px] sm:min-h-[32px] inline-flex items-center gap-1 rounded-full border border-slate-400/20 bg-[#111B33] px-3 py-1 text-[11px] font-semibold text-slate-100 hover:border-sky-400/45 hover:text-white transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
        >
          <x-icon name="search" :size="12" />
          <span>{{ __('Drill Down') }}</span>
        </a>

        @if($on->user_id)
          <a
            href="{{ route('admin.users.show', $on->user_id) }}"
            class="min-h-[44px] sm:min-h-[32px] inline-flex items-center rounded-full border border-slate-400/15 bg-transparent px-3 py-1 text-[11px] font-semibold text-slate-200 hover:bg-[#172542] hover:border-sky-400/35 hover:text-white transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
          >
            {{ __('User') }}
          </a>
        @endif
      </div>
    </article>
  @empty
    <div class="p-4">
      <x-ui.empty-state
        icon="users"
        :title="__('No Country Operators registered')"
        :description="__('No Country Operators registered yet.')"
      />
    </div>
  @endforelse
</div>
