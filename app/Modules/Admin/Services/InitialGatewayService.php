<?php

namespace App\Modules\Admin\Services;

use App\Modules\Shared\Models\AdmOperatorInvitation;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\CountryDirectoryService;
use App\Modules\Shared\Services\Geo\AseanGazetteerService;
use App\Modules\Shared\Services\Geo\IslandReachabilityService;
use Illuminate\Validation\ValidationException;

class InitialGatewayService
{
    public function assign(AdmOperatorInvitation $invitation, string $country, ?string $hubId, bool $initialize): ?string
    {
        if ($hubId) {
            if (! Port::activeApproved()->where('country_code', $country)->whereKey($hubId)->exists()) {
                throw ValidationException::withMessages(['assigned_hub_id' => 'Choose an approved operating hub in the selected country.']);
            }

            return $hubId;
        }
        if (! $initialize) {
            return null;
        }

        $existing = Port::where('country_code', $country);
        if ((clone $existing)->exists()) {
            return $existing->activeApproved()->orderBy('id')->value('id')
                ?? throw ValidationException::withMessages(['assigned_hub_id' => 'The selected country already has a hub awaiting activation.']);
        }

        $countryName = app(CountryDirectoryService::class)->countryName($country, 'en');
        $query = $invitation->city.(! str_contains($invitation->city, ',') ? ', '.$countryName : '');
        $result = app(AseanGazetteerService::class)->search($query, 'world_operator_apply', 'en');
        $polygons = app(IslandReachabilityService::class);
        foreach ($result['items'] as $item) {
            if ($item['country_code'] === $country && $item['lat'] !== null
                && $polygons->locateCountry($item['lat'], $item['lng']) === $country) {
                return Port::firstOrCreate(['id' => $country.'GW01'], [
                    'name' => $invitation->hub_name,
                    'city' => $item['title'],
                    'country_code' => $country,
                    'hub_tier' => Port::TIER_GATEWAY,
                    'port_type' => 'LAND_HUB',
                    'latitude' => $item['lat'],
                    'longitude' => $item['lng'],
                    'service_radius_km' => 50,
                    'approval_status' => Port::APPROVAL_APPROVED,
                    'is_active' => true,
                    'approved_by_user_id' => auth('admin')->id(),
                ])->id;
            }
        }

        throw ValidationException::withMessages(['assigned_hub_id' => 'The operating city could not be located in the selected country.']);
    }
}
