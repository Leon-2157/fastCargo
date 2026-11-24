<x-ui.card
  id="propose-hub-panel"
  title="Propose New Hub in {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }}"
  subtitle="Requires Central Admin approval before serviceable activation."
  icon="map"
  class="bg-surface-1/90 backdrop-blur-xl"
>
  <x-slot:actions>
    <x-ui.badge tone="cyan" size="xs">Interactive Map Picker</x-ui.badge>
  </x-slot:actions>

  <div class="space-y-4">
    <x-maps.coordinate-picker
      :jurisdiction-country="$countryCode"
      id="proposeHubMapPicker"
      lat-input-id="propose_hub_lat"
      lng-input-id="propose_hub_lng"
      radius-input-id="propose_hub_radius"
      :center-lat="$countryCenter['lat']"
      :center-lng="$countryCenter['lng']"
      :center-zoom="$countryCenter['zoom']"
      height-class="min-h-[280px]"
      hint="Click on the map or drag the cyan pin to position the hub and preview its service radius."
    />

    <form method="POST" action="{{ route('operator.country.hubs.propose') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-3.5">
      @csrf

      <div class="sm:col-span-4 min-w-0">
        <label for="propose_hub_id" class="fc-label">Hub Code (4-10 chars) <span class="text-crimson-glow">*</span></label>
        <input
          id="propose_hub_id"
          type="text"
          name="id"
          maxlength="10"
          pattern="[A-Za-z0-9]{4,10}"
          class="fc-input min-h-[44px] uppercase font-mono text-xs"
          value="{{ old('id') }}"
          required
          placeholder="e.g. IDMLG"
        >
      </div>

      <div class="sm:col-span-4 min-w-0">
        <label for="propose_hub_name" class="fc-label">Hub Name <span class="text-crimson-glow">*</span></label>
        <input
          id="propose_hub_name"
          type="text"
          name="name"
          class="fc-input min-h-[44px] text-xs"
          value="{{ old('name') }}"
          required
          placeholder="e.g. Malang Inland Hub"
        >
      </div>

      <div class="sm:col-span-4 min-w-0">
        <label for="propose_hub_city" class="fc-label">City <span class="text-crimson-glow">*</span></label>
        <input
          id="propose_hub_city"
          type="text"
          name="city"
          class="fc-input min-h-[44px] text-xs"
          value="{{ old('city') }}"
          required
          placeholder="e.g. Malang"
        >
      </div>

      <div class="sm:col-span-3 min-w-0">
        <label for="propose_hub_tier" class="fc-label">Hub Tier <span class="text-crimson-glow">*</span></label>
        <select id="propose_hub_tier" name="hub_tier" class="fc-select min-h-[44px] text-xs" required>
          <option value="LOCAL_HUB" @selected(old('hub_tier', 'LOCAL_HUB') === 'LOCAL_HUB')>LOCAL_HUB</option>
          <option value="PROVINCIAL_HUB" @selected(old('hub_tier') === 'PROVINCIAL_HUB')>PROVINCIAL_HUB</option>
          <option value="GATEWAY" @selected(old('hub_tier') === 'GATEWAY')>GATEWAY</option>
        </select>
      </div>

      <div class="sm:col-span-3 min-w-0">
        <label for="propose_hub_lat" class="fc-label">Latitude <span class="text-crimson-glow">*</span></label>
        <input
          id="propose_hub_lat"
          type="number"
          step="0.000001"
          name="latitude"
          class="fc-input min-h-[44px] font-mono tabular-nums text-xs"
          value="{{ old('latitude', $countryCenter['lat']) }}"
          required
        >
      </div>

      <div class="sm:col-span-3 min-w-0">
        <label for="propose_hub_lng" class="fc-label">Longitude <span class="text-crimson-glow">*</span></label>
        <input
          id="propose_hub_lng"
          type="number"
          step="0.000001"
          name="longitude"
          class="fc-input min-h-[44px] font-mono tabular-nums text-xs"
          value="{{ old('longitude', $countryCenter['lng']) }}"
          required
        >
      </div>

      <div class="sm:col-span-3 min-w-0">
        <label for="propose_hub_radius" class="fc-label">Radius (km) <span class="text-crimson-glow">*</span></label>
        <input
          id="propose_hub_radius"
          type="number"
          step="1"
          min="5"
          max="500"
          name="service_radius_km"
          class="fc-input min-h-[44px] font-mono tabular-nums text-xs"
          value="{{ old('service_radius_km', 50) }}"
          required
        >
      </div>

      <div class="sm:col-span-6 min-w-0">
        <label for="propose_parent_hub_id" class="fc-label">Parent Provincial / Gateway Hub</label>
        <select id="propose_parent_hub_id" name="parent_hub_id" class="fc-select min-h-[44px] text-xs">
          <option value="">None / Top-level Gateway</option>
          @foreach($parentHubs as $pHub)
            <option value="{{ $pHub->id }}" @selected(old('parent_hub_id') === $pHub->id)>
              [{{ $pHub->id }}] {{ $pHub->name }} ({{ $pHub->hub_tier }})
            </option>
          @endforeach
        </select>
      </div>

      <div class="sm:col-span-6 min-w-0">
        <label for="propose_sea_gw" class="fc-label">Sea Gateway in {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }}</label>
        <select id="propose_sea_gw" name="parent_sea_gateway_id" class="fc-select min-h-[44px] text-xs">
          <option value="">Optional</option>
          @foreach($gateways as $gw)
            <option value="{{ $gw->id }}" @selected(old('parent_sea_gateway_id') === $gw->id)>[{{ $gw->id }}] {{ $gw->name }}</option>
          @endforeach
        </select>
      </div>

      <div class="sm:col-span-6 min-w-0">
        <label for="propose_air_gw" class="fc-label">Air Gateway in {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }}</label>
        <select id="propose_air_gw" name="parent_air_gateway_id" class="fc-select min-h-[44px] text-xs">
          <option value="">Optional</option>
          @foreach($gateways as $gw)
            <option value="{{ $gw->id }}" @selected(old('parent_air_gateway_id') === $gw->id)>[{{ $gw->id }}] {{ $gw->name }}</option>
          @endforeach
        </select>
      </div>

      <div class="sm:col-span-6 min-w-0">
        <label for="propose_land_gw" class="fc-label">Land Gateway in {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }}</label>
        <select id="propose_land_gw" name="parent_land_gateway_id" class="fc-select min-h-[44px] text-xs">
          <option value="">Optional</option>
          @foreach($gateways as $gw)
            <option value="{{ $gw->id }}" @selected(old('parent_land_gateway_id') === $gw->id)>[{{ $gw->id }}] {{ $gw->name }}</option>
          @endforeach
        </select>
      </div>

      <div class="sm:col-span-12 flex justify-end pt-1">
        <x-ui.button type="submit" variant="primary" size="md" icon="send">
          Submit Hub Proposal to Admin
        </x-ui.button>
      </div>
    </form>
  </div>
</x-ui.card>
