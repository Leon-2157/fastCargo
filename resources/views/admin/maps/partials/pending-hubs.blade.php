<div class="shrink-0 px-3.5 py-2 border-b border-slate-400/15 bg-[#070D1A] flex items-center justify-between gap-2 min-w-0">
  <x-ui.badge tone="amber" size="xs" class="truncate max-w-full">
    {{ __('Compare Coordinates & Radius Before Activating') }}
  </x-ui.badge>
</div>

<div class="flex-1 min-h-0 overflow-y-auto divide-y divide-slate-400/10 adm-thin-scroll">
  @forelse($pendingHubs as $pending)
    @php
      $cc = strtoupper((string) $pending->country_code);
      $pendingCountryName = $countryDirectory->countryName($cc);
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
    <article class="px-3.5 py-3 hover:bg-sky-400/[0.04] transition space-y-2 min-w-0">
      <div class="flex items-start justify-between gap-2 min-w-0">
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-1.5 min-w-0">
            <span class="font-mono text-xs font-bold text-sky-400 shrink-0">[{{ $pending->id }}]</span>
            <span class="text-xs font-semibold text-slate-50 truncate">{{ $pending->name }}</span>
          </div>
          <p class="mt-0.5 text-[11px] text-slate-400 truncate">
            {{ $pending->city }} &middot; {{ $pendingCountryName }}
            @if($pending->parentHub)
              &middot; <span class="font-mono text-slate-300">{{ __('Parent: :id', ['id' => $pending->parentHub->id]) }}</span>
            @endif
          </p>
        </div>

        <x-ui.badge tone="cyan" size="xs" class="shrink-0">{{ __(str_replace('_', ' ', (string) $pending->hub_tier)) }}</x-ui.badge>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5 text-[11px] rounded-xl bg-[#070D1A] border border-slate-400/12 px-2.5 py-2 min-w-0">
        <div class="min-w-0">
          <div class="font-mono tabular-nums text-slate-200 truncate">
            {{ number_format((float) $pending->latitude, 5) }}, {{ number_format((float) $pending->longitude, 5) }}
          </div>
          <div class="font-mono tabular-nums text-slate-400">
            {{ __('Radius: :km km', ['km' => number_format((float) $pending->service_radius_km, 0)]) }}
          </div>
        </div>

        <div class="min-w-0">
          @if($nearestHub)
            <div class="font-semibold text-slate-200 truncate">[{{ $nearestHub->id }}] {{ $nearestHub->name }}</div>
            <div class="tabular-nums {{ $nearestDist < 20 ? 'text-[#FDA4AF] font-semibold' : 'text-slate-400' }}">
              {{ __(':dist km away (existing radius :radius km)', ['dist' => number_format($nearestDist, 1), 'radius' => number_format((float) $nearestHub->service_radius_km, 0)]) }}
            </div>
          @else
            <div class="text-slate-400">
              {{ __('First hub in :country', ['country' => $pendingCountryName]) }}
            </div>
          @endif
        </div>
      </div>

      <div class="flex flex-wrap items-center justify-between gap-2 min-w-0 pt-0.5">
        <div class="min-w-0 text-[11px]">
          <span class="text-slate-400">{{ __('Proposed By') }}:</span>
          <span class="font-medium text-slate-200">{{ $pending->proposedBy?->name ?? __('Country Operator') }}</span>
          @if($pending->proposedBy?->email)
            <span class="block font-mono text-[10px] text-slate-400 truncate">{{ $pending->proposedBy->email }}</span>
          @endif
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2 shrink-0">
          @if($pending->latitude !== null && $pending->longitude !== null)
            <button
              type="button"
              data-network-fly-lng="{{ $pending->longitude }}"
              data-network-fly-lat="{{ $pending->latitude }}"
              data-network-fly-zoom="9"
              data-network-fly-layer="hubs"
              aria-label="{{ __('Focus :name on map', ['name' => $pending->name]) }}"
              class="min-h-[44px] sm:min-h-[34px] inline-flex items-center gap-1 rounded-full border border-slate-400/20 bg-[#111B33] px-2.5 py-1 text-[11px] font-semibold text-sky-300 hover:border-sky-400/45 hover:text-white transition cursor-pointer whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
            >
              <x-icon name="crosshair" :size="12" />
              <span>{{ __('Focus') }}</span>
            </button>
          @endif

          <form
            method="POST"
            action="{{ route('admin.hubs.approve', $pending->id) }}"
            class="inline-block"
            onsubmit="return confirm({{ json_encode(__('Approve and activate hub [:id] :name?', ['id' => $pending->id, 'name' => $pending->name])) }});"
          >
            @csrf
            <button
              type="submit"
              class="min-h-[44px] sm:min-h-[34px] inline-flex items-center gap-1 rounded-full border border-emerald-400/45 bg-emerald-500/20 px-3 py-1 text-[11px] font-semibold text-[#6EE7B7] hover:bg-emerald-500/30 hover:text-white transition cursor-pointer whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-400"
            >
              <x-icon name="check" :size="12" />
              <span>{{ __('Approve') }}</span>
            </button>
          </form>
        </div>
      </div>

      <form
        method="POST"
        action="{{ route('admin.hubs.reject', $pending->id) }}"
        class="flex items-center gap-1.5 pt-1 min-w-0"
        onsubmit="return confirm({{ json_encode(__('Reject hub proposal [:id] :name?', ['id' => $pending->id, 'name' => $pending->name])) }});"
      >
        @csrf
        <label for="reject_reason_{{ $pending->id }}" class="sr-only">{{ __('Rejection reason') }}</label>
        <input
          id="reject_reason_{{ $pending->id }}"
          type="text"
          name="rejection_reason"
          required
          minlength="3"
          maxlength="500"
          value="{{ old('_rejected_hub') === $pending->id ? old('rejection_reason') : '' }}"
          placeholder="{{ __('Rejection reason (required)...') }}"
          class="fc-input min-h-[40px] sm:min-h-[32px] flex-1 min-w-0 text-[11px] py-1 px-2.5"
        />
        <button
          type="submit"
          class="min-h-[40px] sm:min-h-[32px] shrink-0 inline-flex items-center gap-1 rounded-full border border-rose-400/45 bg-rose-500/15 px-3 py-1 text-[11px] font-semibold text-[#FDA4AF] hover:bg-rose-600 hover:border-rose-600 hover:text-white transition cursor-pointer whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-400"
        >
          <x-icon name="close" :size="12" />
          <span>{{ __('Reject') }}</span>
        </button>
      </form>
      @if(old('_rejected_hub') === $pending->id && $errors->has('rejection_reason'))
        <p role="alert" class="text-[11px] text-[#FDA4AF]">{{ $errors->first('rejection_reason') }}</p>
      @endif
    </article>
  @empty
    <div class="p-4">
      <x-ui.empty-state
        icon="map"
        :title="__('No pending hub proposals')"
        :description="__('No pending hub proposals awaiting Admin approval.')"
      />
    </div>
  @endforelse
</div>
