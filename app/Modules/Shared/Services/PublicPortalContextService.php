<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\Route;
use App\Modules\Shared\WhatsApp\WaGatewayClient;
use Database\Seeders\AseanCountryOperatorSeeder;
use Illuminate\Support\Facades\Cache;
use Throwable;

// Resolve dynamic public portal support contact, demo tracking, and ASEAN hub/corridor metadata without hardcoded values.
class PublicPortalContextService
{
    private const ASEAN_COUNTRY_ORDER = ['ID', 'SG', 'MY', 'TH', 'VN', 'PH', 'MM', 'KH', 'LA', 'BN'];

    public static function waSupportPhone(): ?string
    {
        try {
            $configured = AdmSystemSetting::get('wa_support_phone')
                ?? AdmSystemSetting::get('wag_support_phone');

            if (is_string($configured)) {
                $digits = WaGatewayClient::normalizePhone($configured);
                if (strlen($digits) >= 8) {
                    return $digits;
                }
            }
        } catch (Throwable) {
        }

        try {
            $cached = Cache::get('wag_live_support_phone');
            if (is_string($cached)) {
                $digits = WaGatewayClient::normalizePhone($cached);
                if (strlen($digits) >= 8) {
                    return $digits;
                }
            }

            if (config('wagateway.enabled', true) && ! app()->runningUnitTests()) {
                $resolved = Cache::remember('wag_live_support_phone', 60, function (): ?string {
                    $status = app(WaGatewayClient::class)->status();
                    $raw = (string) ($status['user']['phone'] ?? '');
                    $digits = WaGatewayClient::normalizePhone($raw);

                    return strlen($digits) >= 8 ? $digits : null;
                });

                if (is_string($resolved) && strlen($resolved) >= 8) {
                    return $resolved;
                }
            }
        } catch (Throwable) {
        }

        return null;
    }

    public static function demoTrackingNumber(): ?string
    {
        try {
            $active = OpsCargoBooking::query()
                ->whereNotIn('cargo_status', [
                    OpsCargoBooking::STATUS_CANCELLED,
                    'EXPIRED',
                    OpsCargoBooking::STATUS_FAILED,
                    OpsCargoBooking::STATUS_DRAFT,
                ])
                ->latest('created_at')
                ->value('tracking_number');

            if (is_string($active) && trim($active) !== '') {
                return trim($active);
            }

            $latest = OpsCargoBooking::query()
                ->latest('created_at')
                ->value('tracking_number');

            return is_string($latest) && trim($latest) !== '' ? trim($latest) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return list<array{code: string, country: string, city: string, hub: string, name: string, modes: string, coords: array{0: float, 1: float}}>
     */
    public static function aseanGateways(): array
    {
        return Cache::remember('portal:active_hubs', 60, self::buildAseanGateways(...));
    }

    private static function buildAseanGateways(): array
    {
        try {
            $ports = CockpitMapService::activeHubs()->whereNotNull('latitude')->whereNotNull('longitude');

            if ($ports->isNotEmpty()) {
                $grouped = $ports->groupBy(fn (Port $p): string => strtoupper((string) $p->country_code));
                $orderedCountries = collect(self::ASEAN_COUNTRY_ORDER)
                    ->merge($grouped->keys())
                    ->unique()
                    ->values();

                $gateways = [];
                foreach ($orderedCountries as $cc) {
                    $countryPorts = $grouped->get($cc);
                    if (! $countryPorts || $countryPorts->isEmpty()) {
                        continue;
                    }

                    $preferredId = AseanCountryOperatorSeeder::PRIMARY_GATEWAYS[$cc] ?? null;
                    $primary = $preferredId ? $countryPorts->firstWhere('id', $preferredId) : null;
                    if (! $primary) {
                        $primary = $countryPorts->sortBy(function (Port $p): array {
                            $tierRank = $p->hub_tier === Port::TIER_GATEWAY ? 0 : 1;
                            $typeRank = match ($p->port_type) {
                                'SEAPORT' => 0,
                                'LAND_HUB' => 1,
                                default => 2,
                            };

                            return [$tierRank, $typeRank, (string) $p->id];
                        })->first();
                    }

                    $modes = $countryPorts->pluck('port_type')
                        ->map(fn (?string $type): string => match ($type) {
                            'SEAPORT' => 'SEA',
                            'AIRPORT' => 'AIR',
                            'LAND_HUB' => 'ROAD',
                            default => 'MULTI',
                        })
                        ->unique()
                        ->sortBy(fn (string $m): int => match ($m) {
                            'SEA' => 0,
                            'ROAD' => 1,
                            'AIR' => 2,
                            default => 3,
                        })
                        ->implode(' · ');

                    $gateways[] = [
                        'code' => (string) $primary->id,
                        'country' => $cc,
                        'city' => (string) $primary->city,
                        'hub' => (string) $primary->name,
                        'name' => (string) $primary->name,
                        'modes' => $modes !== '' ? $modes : 'MULTI',
                        'coords' => [(float) $primary->longitude, (float) $primary->latitude],
                    ];
                }

                return $gateways;
            }
            if (Port::exists()) {
                return [];
            }
        } catch (Throwable) {
        }

        return [
            ['code' => 'IDJKT', 'country' => 'ID', 'city' => 'Jakarta', 'hub' => 'Tanjung Priok Port', 'name' => 'Tanjung Priok Port', 'modes' => 'SEA · AIR', 'coords' => [106.8847, -6.1050]],
            ['code' => 'SGSIN', 'country' => 'SG', 'city' => 'Singapore', 'hub' => 'Port of Singapore (PSA)', 'name' => 'Port of Singapore (PSA)', 'modes' => 'SEA · AIR', 'coords' => [103.8198, 1.2654]],
        ];
    }

    /**
     * @return list<array{from: array{code: string, country: string, city: string, name: string, coords: array{0: float, 1: float}}, to: array{code: string, country: string, city: string, name: string, coords: array{0: float, 1: float}}, mode: string}>
     */
    public static function globeCorridors(): array
    {
        return Cache::remember('landing:corridors', 60, self::buildGlobeCorridors(...));
    }

    private static function buildGlobeCorridors(): array
    {
        try {
            $routes = CockpitMapService::activeCorridors();

            $corridors = [];
            foreach ($routes as $route) {
                $origin = $route->originPort;
                $dest = $route->destinationPort;
                if (! $origin || ! $dest || $origin->latitude === null || $origin->longitude === null || $dest->latitude === null || $dest->longitude === null) {
                    continue;
                }

                $corridors[] = [
                    'from' => [
                        'code' => (string) $origin->id,
                        'country' => (string) $origin->country_code,
                        'city' => (string) $origin->city,
                        'name' => (string) $origin->name,
                        'coords' => [(float) $origin->longitude, (float) $origin->latitude],
                    ],
                    'to' => [
                        'code' => (string) $dest->id,
                        'country' => (string) $dest->country_code,
                        'city' => (string) $dest->city,
                        'name' => (string) $dest->name,
                        'coords' => [(float) $dest->longitude, (float) $dest->latitude],
                    ],
                    'mode' => match (strtoupper((string) $route->transport_mode)) {
                        'AIR', 'EXPRESS' => 'AIR',
                        'LAND', 'TRUCK', 'ROAD' => 'TRUCK',
                        default => 'SEA',
                    },
                ];
            }

            if ($corridors !== [] || Route::exists()) {
                return $corridors;
            }
        } catch (Throwable) {
        }

        return [
            [
                'from' => ['code' => 'IDJKT', 'country' => 'ID', 'city' => 'Jakarta', 'name' => 'Tanjung Priok Port', 'coords' => [106.8847, -6.1050]],
                'to' => ['code' => 'SGSIN', 'country' => 'SG', 'city' => 'Singapore', 'name' => 'Port of Singapore (PSA)', 'coords' => [103.8198, 1.2654]],
                'mode' => 'SEA',
            ],
        ];
    }
}
