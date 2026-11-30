<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\Geo\IslandReachabilityService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class HubInput
{
    public function validate(Request $request, string $countryCode): array
    {
        if (is_string($request->input('id'))) {
            $request->merge(['id' => strtoupper(trim($request->input('id')))]);
        }

        $validated = $request->validate([
            'id' => ['required', 'string', 'regex:/^[A-Za-z0-9]{4,10}$/', 'unique:ports,id'],
            'name' => ['required', 'string', 'max:150'],
            'city' => ['required', 'string', 'max:100'],
            'hub_tier' => ['required', 'in:GATEWAY,PROVINCIAL_HUB,LOCAL_HUB'],
            'port_type' => ['nullable', 'in:SEAPORT,AIRPORT,LAND_HUB'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'service_radius_km' => ['required', 'numeric', 'min:5', 'max:500'],
            'parent_hub_id' => ['nullable', 'string', 'exists:ports,id'],
            'parent_sea_gateway_id' => ['nullable', 'string', 'exists:ports,id'],
            'parent_air_gateway_id' => ['nullable', 'string', 'exists:ports,id'],
            'parent_land_gateway_id' => ['nullable', 'string', 'exists:ports,id'],
        ]);

        foreach (['parent_hub_id' => null, 'parent_sea_gateway_id' => 'SEAPORT', 'parent_air_gateway_id' => 'AIRPORT', 'parent_land_gateway_id' => 'LAND_HUB'] as $relField => $type) {
            $relId = $validated[$relField] ?? null;
            if ($relId && Port::activeApproved()->whereKey($relId)->where('country_code', $countryCode)
                ->when($type, fn ($hub) => $hub->where('port_type', $type)->where('hub_tier', Port::TIER_GATEWAY))->doesntExist()) {
                throw ValidationException::withMessages([$relField => __('Select an active approved hub of the matching type in your country.')]);
            }
        }

        if (app(IslandReachabilityService::class)->locateCountry((float) $validated['latitude'], (float) $validated['longitude']) !== $countryCode) {
            throw ValidationException::withMessages(['latitude' => __('Choose a land location in your operating country.')]);
        }

        return $validated;
    }
}
