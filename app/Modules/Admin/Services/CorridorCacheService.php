<?php

namespace App\Modules\Admin\Services;

use App\Modules\Shared\Services\Routing\RouteTariffCalculator;
use Illuminate\Support\Facades\Cache;

class CorridorCacheService
{
    /**
     * Corridor read caches written by landing, cockpit and public portal.
     *
     * @var list<string>
     */
    public const CACHE_KEYS = ['landing:corridors', 'cockpit:routes', 'tariff:corridors', RouteTariffCalculator::CORRIDOR_CACHE_KEY, 'tariff:settings', 'portal:active_hubs', 'cockpit:active_hubs'];

    public function forgetAll(): void
    {
        foreach (self::CACHE_KEYS as $key) {
            Cache::forget($key);
        }
    }
}
