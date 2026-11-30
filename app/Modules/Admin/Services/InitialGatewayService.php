<?php

namespace App\Modules\Admin\Services;

use App\Modules\Shared\Models\AdmOperatorInvitation;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\CountryDirectoryService;
use App\Modules\Shared\Services\Geo\AseanGazetteerService;
use App\Modules\Shared\Services\Geo\IslandReachabilityService;
use App\Modules\Shared\Services\Routing\CorridorGraphResolver;
use Illuminate\Validation\ValidationException;

class InitialGatewayService
{
    public function assign(AdmOperatorInvitation $invitation, string $country, ?string $hubId, bool $initialize): ?string
    {
        if ($hubId) {
            if (! Port::activeApproved()->where('country_code', $country)->whereKey($hubId)->exists()) {
                throw ValidationException::withMessages(['assigned_hub_id' => __('Choose an approved operating hub in the selected country.')]);
            }

            return $hubId;
        }
        if (! $initialize) {
            return null;
        }

        $existing = Port::where('country_code', $country);
        if ((clone $existing)->exists()) {
            return $existing->activeApproved()->orderBy('id')->value('id')
                ?? throw ValidationException::withMessages(['assigned_hub_id' => __('The selected country already has a hub awaiting activation.')]);
        }

        $countryName = app(CountryDirectoryService::class)->countryName($country, 'en');
        $query = $invitation->city.(! str_contains($invitation->city, ',') ? ', '.$countryName : '');
        $result = app(AseanGazetteerService::class)->search($query, 'world_operator_apply', 'en');
        $polygons = app(IslandReachabilityService::class);
        foreach ($result['items'] as $item) {
            if ($item['country_code'] === $country && $item['lat'] !== null
                && $polygons->locateCountry($item['lat'], $item['lng']) === $country) {
                $portType = $this->resolvePortType(
                    $country,
                    (float) $item['lat'],
                    (float) $item['lng'],
                    (string) $invitation->hub_name,
                    $polygons
                );

                return Port::firstOrCreate(['id' => $country.'GW01'], [
                    'name' => $invitation->hub_name,
                    'city' => $item['title'],
                    'country_code' => $country,
                    'hub_tier' => Port::TIER_GATEWAY,
                    'port_type' => $portType,
                    'latitude' => $item['lat'],
                    'longitude' => $item['lng'],
                    'service_radius_km' => 50,
                    'approval_status' => Port::APPROVAL_APPROVED,
                    'is_active' => true,
                    'approved_by_user_id' => auth('admin')->id(),
                ])->id;
            }
        }

        throw ValidationException::withMessages(['assigned_hub_id' => __('The operating city could not be located in the selected country.')]);
    }

    private function resolvePortType(
        string $country,
        float $lat,
        float $lng,
        string $hubName,
        IslandReachabilityService $polygons
    ): string {
        if (preg_match('/\b(airport|bandara|air\s*cargo|air\s*hub|aviation)\b/i', $hubName)) {
            return 'AIRPORT';
        }

        $upper = strtoupper($country);
        $landmass = $polygons->resolveLandmassGroup($upper, $lat, $lng);
        $isMainlandLandConnected = isset(CorridorGraphResolver::LAND_NEIGHBORS[$upper]) && $landmass !== 'MY_BORNEO';

        if (! $isMainlandLandConnected) {
            return 'SEAPORT';
        }

        if (preg_match('/\b(seaport|maritime|pelabuhan|harbou?r|port)\b/i', $hubName)) {
            return 'SEAPORT';
        }

        return 'LAND_HUB';
    }
}
