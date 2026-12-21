@php
  $proposeHubCountryName = app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode);
@endphp

<div
  id="propose-hub-panel"
  class="p-3.5 space-y-3.5 min-w-0"
  aria-label="{{ __('Propose New Hub in :country', ['country' => $proposeHubCountryName]) }}"
>
  <div class="rounded-xl bg-[#13161B] border border-white/[0.08] p-2.5 min-w-0">
    <label for="hubPlaceSearch" class="fc-label">{{ __('Find a place for the hub') }}</label>
    <input id="hubPlaceSearch" type="search" class="fc-input w-full" autocomplete="off">
    <div id="hubPlaceResults" class="hidden rounded-xl border border-border-subtle bg-surface-1"></div>
    <x-maps.coordinate-picker
      :jurisdiction-country="$countryCode"
      :preserve-coordinate-input="true"
      id="proposeHubMapPicker"
      lat-input-id="propose_hub_lat"
      lng-input-id="propose_hub_lng"
      radius-input-id="propose_hub_radius"
      :center-lat="$countryCenter['lat']"
      :center-lng="$countryCenter['lng']"
      :center-zoom="$countryCenter['zoom']"
      height-class="min-h-[210px]"
      :hint="__('Click on the map or drag the cyan pin to position the hub and preview its service radius.')"
    />
  </div>

  <form method="POST" action="{{ route('operator.hubs.propose') }}" class="grid grid-cols-1 sm:grid-cols-2 gap-3 min-w-0">
    @csrf

    <div class="min-w-0">
      <label for="propose_hub_id" class="fc-label">{{ __('Hub Code (4-10 chars)') }} <span class="text-[#F87171]">*</span></label>
      <input
        id="propose_hub_id"
        type="text"
        name="id"
        maxlength="10"
        pattern="[A-Za-z0-9]{4,10}"
        class="fc-input min-h-[40px] uppercase font-mono text-xs @error('id') is-invalid @enderror"
        value="{{ old('id') }}"
        required
        placeholder="{{ __('e.g. IDMLG') }}"
      >
      @error('id')
        <p class="mt-1 text-xs text-[#F87171]">{{ $message }}</p>
      @enderror
    </div>

    <div class="min-w-0">
      <label for="propose_hub_tier" class="fc-label">{{ __('Hub Tier') }} <span class="text-[#F87171]">*</span></label>
      <select id="propose_hub_tier" name="hub_tier" class="fc-select min-h-[40px] text-xs @error('hub_tier') is-invalid @enderror" required>
        <option value="LOCAL_HUB" @selected(old('hub_tier', 'LOCAL_HUB') === 'LOCAL_HUB')>{{ __('LOCAL HUB') }}</option>
        <option value="PROVINCIAL_HUB" @selected(old('hub_tier') === 'PROVINCIAL_HUB')>{{ __('PROVINCIAL HUB') }}</option>
        <option value="GATEWAY" @selected(old('hub_tier') === 'GATEWAY')>{{ __('GATEWAY') }}</option>
      </select>
      @error('hub_tier')
        <p class="mt-1 text-xs text-[#F87171]">{{ $message }}</p>
      @enderror
    </div>

    <x-ui.select name="port_type" :label="__('Hub type')"
      :options="['SEAPORT' => __('Seaport'), 'AIRPORT' => __('Airport'), 'LAND_HUB' => __('Land hub')]"
      :selected="old('port_type', 'SEAPORT')" :error="$errors->first('port_type')" required />

    <div class="sm:col-span-2 min-w-0">
      <label for="propose_hub_name" class="fc-label">{{ __('Hub Name') }} <span class="text-[#F87171]">*</span></label>
      <input
        id="propose_hub_name"
        type="text"
        name="name"
        class="fc-input min-h-[40px] text-xs @error('name') is-invalid @enderror"
        value="{{ old('name') }}"
        required
        placeholder="{{ __('e.g. Malang Inland Hub') }}"
      >
      @error('name')
        <p class="mt-1 text-xs text-[#F87171]">{{ $message }}</p>
      @enderror
    </div>

    <div class="min-w-0">
      <label for="propose_hub_city" class="fc-label">{{ __('City') }} <span class="text-[#F87171]">*</span></label>
      <input
        id="propose_hub_city"
        type="text"
        name="city"
        class="fc-input min-h-[40px] text-xs @error('city') is-invalid @enderror"
        value="{{ old('city') }}"
        required
        placeholder="{{ __('e.g. Malang') }}"
      >
      @error('city')
        <p class="mt-1 text-xs text-[#F87171]">{{ $message }}</p>
      @enderror
    </div>

    <div class="min-w-0">
      <label for="propose_hub_radius" class="fc-label">{{ __('Radius (km)') }} <span class="text-[#F87171]">*</span></label>
      <input
        id="propose_hub_radius"
        type="number"
        step="1"
        min="5"
        max="500"
        name="service_radius_km"
        class="fc-input min-h-[40px] font-mono tabular-nums text-xs @error('service_radius_km') is-invalid @enderror"
        value="{{ old('service_radius_km', 50) }}"
        required
      >
      @error('service_radius_km')
        <p class="mt-1 text-xs text-[#F87171]">{{ $message }}</p>
      @enderror
    </div>

    <div class="min-w-0">
      <label for="propose_hub_lat" class="fc-label">{{ __('Latitude') }} <span class="text-[#F87171]">*</span></label>
      <input
        id="propose_hub_lat"
        type="number"
        step="0.000001"
        name="latitude"
        class="fc-input min-h-[40px] font-mono tabular-nums text-xs @error('latitude') is-invalid @enderror"
        value="{{ old('latitude', $countryCenter['lat']) }}"
        required
      >
      @error('latitude')
        <p class="mt-1 text-xs text-[#F87171]">{{ $message }}</p>
      @enderror
    </div>

    <div class="min-w-0">
      <label for="propose_hub_lng" class="fc-label">{{ __('Longitude') }} <span class="text-[#F87171]">*</span></label>
      <input
        id="propose_hub_lng"
        type="number"
        step="0.000001"
        name="longitude"
        class="fc-input min-h-[40px] font-mono tabular-nums text-xs @error('longitude') is-invalid @enderror"
        value="{{ old('longitude', $countryCenter['lng']) }}"
        required
      >
      @error('longitude')
        <p class="mt-1 text-xs text-[#F87171]">{{ $message }}</p>
      @enderror
    </div>

    <div class="sm:col-span-2 min-w-0">
      <label for="propose_parent_hub_id" class="fc-label">{{ __('Parent Provincial / Gateway Hub') }}</label>
      <select id="propose_parent_hub_id" name="parent_hub_id" class="fc-select min-h-[40px] text-xs @error('parent_hub_id') is-invalid @enderror">
        <option value="">{{ __('None / Top-level Gateway') }}</option>
        @foreach($parentHubs as $pHub)
          <option value="{{ $pHub->id }}" @selected(old('parent_hub_id') === $pHub->id)>
            [{{ $pHub->id }}] {{ $pHub->name }} ({{ __(str_replace('_', ' ', (string) $pHub->hub_tier)) }})
          </option>
        @endforeach
      </select>
      @error('parent_hub_id')
        <p class="mt-1 text-xs text-[#F87171]">{{ $message }}</p>
      @enderror
    </div>

    <div class="min-w-0">
      <label for="propose_sea_gw" class="fc-label">{{ __('Sea Gateway in :country', ['country' => $proposeHubCountryName]) }}</label>
      <select id="propose_sea_gw" name="parent_sea_gateway_id" class="fc-select min-h-[40px] text-xs">
        <option value="">{{ __('Optional') }}</option>
        @foreach($gateways->where('port_type', 'SEAPORT') as $gw)
          <option value="{{ $gw->id }}" @selected(old('parent_sea_gateway_id') === $gw->id)>[{{ $gw->id }}] {{ $gw->name }}</option>
        @endforeach
      </select>
      @error('parent_sea_gateway_id')
        <p class="mt-1 text-xs text-crimson-glow">{{ $message }}</p>
      @enderror
    </div>

    <div class="min-w-0">
      <label for="propose_air_gw" class="fc-label">{{ __('Air Gateway in :country', ['country' => $proposeHubCountryName]) }}</label>
      <select id="propose_air_gw" name="parent_air_gateway_id" class="fc-select min-h-[40px] text-xs">
        <option value="">{{ __('Optional') }}</option>
        @foreach($gateways->where('port_type', 'AIRPORT') as $gw)
          <option value="{{ $gw->id }}" @selected(old('parent_air_gateway_id') === $gw->id)>[{{ $gw->id }}] {{ $gw->name }}</option>
        @endforeach
      </select>
      @error('parent_air_gateway_id')
        <p class="mt-1 text-xs text-crimson-glow">{{ $message }}</p>
      @enderror
    </div>

    <div class="sm:col-span-2 min-w-0">
      <label for="propose_land_gw" class="fc-label">{{ __('Land Gateway in :country', ['country' => $proposeHubCountryName]) }}</label>
      <select id="propose_land_gw" name="parent_land_gateway_id" class="fc-select min-h-[40px] text-xs">
        <option value="">{{ __('Optional') }}</option>
        @foreach($gateways->where('port_type', 'LAND_HUB') as $gw)
          <option value="{{ $gw->id }}" @selected(old('parent_land_gateway_id') === $gw->id)>[{{ $gw->id }}] {{ $gw->name }}</option>
        @endforeach
      </select>
      @error('parent_land_gateway_id')
        <p class="mt-1 text-xs text-crimson-glow">{{ $message }}</p>
      @enderror
    </div>

    <div class="sm:col-span-2 pt-1">
      <button
        type="submit"
        class="min-h-[42px] w-full inline-flex items-center justify-center gap-2 rounded-full bg-[#1A73FF] hover:bg-[#1461DB] px-5 py-2 text-xs font-semibold text-white shadow-[0_6px_18px_-6px_rgba(26,115,255,0.6)] transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
      >
        <x-icon name="send" :size="15" />
        <span>{{ __('Submit Hub Proposal to Admin') }}</span>
      </button>
    </div>
  </form>
</div>

@push('scripts')
<script>
  window.addEventListener('load', () => {
    window.FastCargoGeocoder?.attachGeocoderInput({
      inputEl: 'hubPlaceSearch',
      resultsEl: 'hubPlaceResults',
      countryCode: @js($countryCode),
      onSelect(place) {
        const lat = document.getElementById('propose_hub_lat');
        const lng = document.getElementById('propose_hub_lng');
        lat.value = place.lat;
        lng.value = place.lng;
        lat.dispatchEvent(new Event('change'));
      },
    });
  });
</script>
@endpush
