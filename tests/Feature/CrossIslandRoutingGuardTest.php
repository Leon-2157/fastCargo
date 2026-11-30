<?php

namespace Tests\Feature;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\RouteGeometryCache;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\Geo\IslandReachabilityService;
use App\Modules\Shared\Services\Maps\BaseMapBuilder;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
use App\Modules\Shared\Services\Routing\CorridorGraphResolver;
use App\Modules\Shared\Services\RoutingEngineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CrossIslandRoutingGuardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_archipelagic_domestic_routes_never_produce_cross_island_truck_legs(): void
    {
        Http::fake(['*' => Http::response([], 503)]);

        $resolver = app(CorridorGraphResolver::class);
        $engine = app(RoutingEngineService::class);

        $pairs = [
            ['APDPS', 'IDSUB', 'REGULAR'],
            ['IDSUB', 'APDPS', 'REGULAR'],
            ['APDPS', 'APSUB', 'EXPRESS'],
            ['LHBMP', 'APMED', 'REGULAR'],
            ['LHBMP', 'APMED', 'EXPRESS'],
            ['IDMAK', 'IDJKT', 'REGULAR'],
            ['IDMAK', 'IDJKT', 'EXPRESS'],
            ['IDBPN', 'IDJKT', 'REGULAR'],
            ['IDBPN', 'IDJKT', 'EXPRESS'],
            ['IDDJJ', 'IDSUB', 'REGULAR'],
            ['IDDJJ', 'IDSUB', 'EXPRESS'],
            ['IDLOM', 'IDAMQ', 'REGULAR'],
            ['IDKOE', 'IDPGK', 'EXPRESS'],
            ['MYKCH', 'MYPKG', 'REGULAR'],
            ['MYBKI', 'APKUL', 'EXPRESS'],
            ['PHCEB', 'PHDVO', 'REGULAR'],
            ['PHCEB', 'PHDVO', 'EXPRESS'],
        ];

        foreach ($pairs as [$fromId, $toId, $tier]) {
            $from = Port::findOrFail($fromId);
            $to = Port::findOrFail($toId);
            $plan = $engine->planRoute($from, $to, $tier, 'GENERAL_CARGO', 50, 0.5);

            foreach ($plan['legs'] as $leg) {
                $legFrom = Port::findOrFail($leg['from_hub_id']);
                $legTo = Port::findOrFail($leg['to_hub_id']);
                if ($leg['transport_mode'] === OpsShipmentLeg::MODE_TRUCK) {
                    $this->assertTrue(
                        $resolver->areHubsLandConnected($legFrom, $legTo),
                        "Cross-island TRUCK leg generated for {$fromId} -> {$toId} ({$tier}): {$legFrom->id} -> {$legTo->id}"
                    );
                }
            }
        }

        $baliToSby = $engine->planRoute(Port::findOrFail('APDPS'), Port::findOrFail('IDSUB'), 'REGULAR', 'GENERAL_CARGO', 50, 0.5);
        $this->assertContains('SEA', array_column($baliToSby['legs'], 'transport_mode'));

        $baliToSub = $engine->planRoute(Port::findOrFail('APDPS'), Port::findOrFail('APSUB'), 'EXPRESS', 'GENERAL_CARGO', 50, 0.5);
        $this->assertContains('AIR', array_column($baliToSub['legs'], 'transport_mode'));
    }

    public function test_same_island_gateway_is_preferred_over_cross_island_direct_parent(): void
    {
        $resolver = app(CorridorGraphResolver::class);

        $baliLocalHub = Port::create([
            'id' => 'WHBAL',
            'name' => 'Bali Local Warehouse',
            'city' => 'Denpasar',
            'country_code' => 'ID',
            'port_type' => 'LAND_HUB',
            'hub_tier' => Port::TIER_LOCAL_HUB,
            'parent_sea_gateway_id' => 'IDSUB',
            'parent_air_gateway_id' => 'APSUB',
            'latitude' => -8.6705,
            'longitude' => 115.2126,
            'service_radius_km' => 50,
            'approval_status' => Port::APPROVAL_APPROVED,
            'is_active' => true,
        ]);

        $resolved = $resolver->resolveGatewayForHub($baliLocalHub, OpsShipmentLeg::MODE_SEA);
        $this->assertSame('IDBEN', $resolved->id);

        $resolvedAir = $resolver->resolveGatewayForHub($baliLocalHub, OpsShipmentLeg::MODE_AIR);
        $this->assertSame('APDPS', $resolvedAir->id);
    }

    public function test_mainland_asean_uses_truck_while_peninsular_to_borneo_blocks_truck(): void
    {
        Http::fake(['*' => Http::response([], 503)]);

        $resolver = app(CorridorGraphResolver::class);
        $engine = app(RoutingEngineService::class);

        $sgsin = Port::findOrFail('SGSIN');
        $mypkg = Port::findOrFail('MYPKG');
        $thbkk = Port::findOrFail('THBKK');

        $this->assertTrue($resolver->areHubsLandConnected($sgsin, $mypkg));
        $this->assertTrue($resolver->areHubsLandConnected($mypkg, $thbkk));
        $this->assertTrue($resolver->areHubsLandConnected($sgsin, $thbkk));

        $sgToTh = $engine->planRoute($sgsin, $thbkk, 'REGULAR', 'GENERAL_CARGO', 100, 0.8);
        $this->assertSame(OpsShipmentLeg::MODE_TRUCK, $sgToTh['linehaul_mode']);
        $this->assertContains(OpsShipmentLeg::MODE_TRUCK, array_column($sgToTh['legs'], 'transport_mode'));

        $mykch = Port::findOrFail('MYKCH');

        $this->assertFalse($resolver->areHubsLandConnected($mypkg, $mykch));
        $this->assertFalse($resolver->areHubsLandConnected($sgsin, $mykch));

        $peninsularToBorneo = $engine->planRoute($mypkg, $mykch, 'REGULAR', 'GENERAL_CARGO', 100, 0.8);
        $this->assertSame(OpsShipmentLeg::MODE_SEA, $peninsularToBorneo['linehaul_mode']);
        foreach ($peninsularToBorneo['legs'] as $leg) {
            if ($leg['from_hub_id'] !== $leg['to_hub_id']) {
                $this->assertNotSame(OpsShipmentLeg::MODE_TRUCK, $leg['transport_mode']);
            }
        }

        $sgToBorneo = $engine->planRoute($sgsin, $mykch, 'REGULAR', 'GENERAL_CARGO', 100, 0.8);
        $this->assertSame(OpsShipmentLeg::MODE_SEA, $sgToBorneo['linehaul_mode']);
    }

    public function test_route_geometry_service_never_caches_fallback_over_50km_and_redirects_cross_sea_truck(): void
    {
        Http::fake(['*' => Http::response([], 503)]);
        RouteGeometryCache::query()->delete();

        $geom = app(RouteGeometryService::class);

        // Long mainland Sumatra route (IDBTJ -> IDMED ~460 km) returns FALLBACK on OSRM 503 without persisting.
        $longTruck = $geom->resolveSegment('TRUCK', 5.5483, 95.3238, 3.7940, 98.6872);
        $this->assertSame('FALLBACK', $longTruck['provider']);
        $this->assertGreaterThan(50.0, $longTruck['distance_km']);

        $longCacheKey = 'TRUCK:5.5483,95.3238:3.7940,98.6872';
        $this->assertDatabaseMissing('route_geometry_caches', ['cache_key' => $longCacheKey]);
        $this->assertNull(Cache::get('route_geom:'.$longCacheKey));

        // Short <= 50 km route (APMED -> IDMED ~37 km) still caches FALLBACK normally.
        $shortTruck = $geom->resolveSegment('TRUCK', 3.6422, 98.8853, 3.7940, 98.6872);
        $this->assertSame('FALLBACK', $shortTruck['provider']);
        $this->assertLessThanOrEqual(50.0, $shortTruck['distance_km']);
        $this->assertDatabaseHas('route_geometry_caches', ['cache_key' => 'TRUCK:3.6422,98.8853:3.7940,98.6872']);

        // Cross-sea TRUCK geometry request (APDPS Bali -> IDSUB Java) redirects to MARITIME_CATALOG.
        $apdps = Port::findOrFail('APDPS');
        $idsub = Port::findOrFail('IDSUB');
        $crossSea = $geom->resolveSegment('TRUCK', $apdps->latitude, $apdps->longitude, $idsub->latitude, $idsub->longitude);
        $this->assertSame('MARITIME_CATALOG', $crossSea['provider']);
    }

    public function test_fix_cross_sea_truck_legs_command_is_idempotent_and_cleans_legacy_rows(): void
    {
        Http::fake(['*' => Http::response([], 503)]);

        $customer = User::where('email', 'customer@example.com')->firstOrFail();

        $regularBooking = OpsCargoBooking::create([
            'tracking_number' => 'RPN-CROSS-REG',
            'shipper_id' => $customer->id,
            'service_tier' => OpsCargoBooking::SERVICE_TIER_REGULAR,
            'origin_hub_id' => 'APDPS',
            'destination_hub_id' => 'IDSUB',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 50,
            'total_volume_cbm' => 0.5,
            'declared_goods_value' => 1000000,
            'cargo_status' => OpsCargoBooking::STATUS_BOOKED,
        ]);

        $expressBooking = OpsCargoBooking::create([
            'tracking_number' => 'RPN-CROSS-EXP',
            'shipper_id' => $customer->id,
            'service_tier' => OpsCargoBooking::SERVICE_TIER_EXPRESS,
            'origin_hub_id' => 'APDPS',
            'destination_hub_id' => 'APSUB',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 25,
            'total_volume_cbm' => 0.2,
            'declared_goods_value' => 2000000,
            'cargo_status' => OpsCargoBooking::STATUS_BOOKED,
        ]);

        $legacySeaLeg = OpsShipmentLeg::create([
            'cargo_booking_id' => $regularBooking->id,
            'sequence_order' => 2,
            'leg_type' => OpsShipmentLeg::TYPE_FEEDER,
            'from_hub_id' => 'APDPS',
            'to_hub_id' => 'IDSUB',
            'transport_mode' => OpsShipmentLeg::MODE_TRUCK,
            'distance_km' => null,
            'leg_fee_idr' => 150000,
            'status' => OpsShipmentLeg::STATUS_ASSIGNED,
        ]);

        $legacyAirLeg = OpsShipmentLeg::create([
            'cargo_booking_id' => $expressBooking->id,
            'sequence_order' => 2,
            'leg_type' => OpsShipmentLeg::TYPE_FEEDER,
            'from_hub_id' => 'APDPS',
            'to_hub_id' => 'APSUB',
            'transport_mode' => OpsShipmentLeg::MODE_TRUCK,
            'distance_km' => null,
            'leg_fee_idr' => 250000,
            'status' => OpsShipmentLeg::STATUS_ASSIGNED,
        ]);

        $validLandLeg = OpsShipmentLeg::create([
            'cargo_booking_id' => $regularBooking->id,
            'sequence_order' => 3,
            'leg_type' => OpsShipmentLeg::TYPE_FEEDER,
            'from_hub_id' => 'WHSBY',
            'to_hub_id' => 'IDSUB',
            'transport_mode' => OpsShipmentLeg::MODE_TRUCK,
            'distance_km' => 18.5,
            'leg_fee_idr' => 50000,
            'status' => OpsShipmentLeg::STATUS_ASSIGNED,
        ]);

        $staleCacheKey = 'TRUCK:5.5483,95.3238:3.7940,98.6872';
        RouteGeometryCache::updateOrCreate(
            ['cache_key' => $staleCacheKey],
            [
                'transport_mode' => OpsShipmentLeg::MODE_TRUCK,
                'provider' => 'FALLBACK',
                'coordinates_json' => [[95.3238, 5.5483], [98.6872, 3.7940]],
                'distance_km' => 460.0,
            ]
        );
        Cache::put('route_geom:'.$staleCacheKey, ['provider' => 'FALLBACK', 'distance_km' => 460.0, 'coordinates' => [[95.3238, 5.5483], [98.6872, 3.7940]]], 900);

        $shortCacheKey = 'TRUCK:3.6422,98.8853:3.7940,98.6872';
        RouteGeometryCache::updateOrCreate(
            ['cache_key' => $shortCacheKey],
            [
                'transport_mode' => OpsShipmentLeg::MODE_TRUCK,
                'provider' => 'FALLBACK',
                'coordinates_json' => [[98.8853, 3.6422], [98.6872, 3.7940]],
                'distance_km' => 37.02,
            ]
        );

        $this->assertSame(0, Artisan::call('fastcargo:fix-cross-sea-truck-legs'));

        $this->assertSame(OpsShipmentLeg::MODE_SEA, $legacySeaLeg->fresh()->transport_mode);
        $this->assertGreaterThan(0, (float) $legacySeaLeg->fresh()->distance_km);
        $this->assertSame(OpsShipmentLeg::MODE_AIR, $legacyAirLeg->fresh()->transport_mode);
        $this->assertGreaterThan(0, (float) $legacyAirLeg->fresh()->distance_km);
        $this->assertSame(OpsShipmentLeg::MODE_TRUCK, $validLandLeg->fresh()->transport_mode);

        $this->assertDatabaseMissing('route_geometry_caches', ['cache_key' => $staleCacheKey]);
        $this->assertNull(Cache::get('route_geom:'.$staleCacheKey));
        $this->assertDatabaseHas('route_geometry_caches', ['cache_key' => $shortCacheKey]);

        // Second run is idempotent with 0 remaining cross-island TRUCK legs.
        $this->assertSame(0, Artisan::call('fastcargo:fix-cross-sea-truck-legs'));
        $output = Artisan::output();
        $this->assertStringContainsString('Fixed cross-island TRUCK legs: 0', $output);
        $this->assertStringContainsString('Remaining cross-island TRUCK legs: 0', $output);
    }

    public function test_archipelago_boundaries_hubs_and_country_centers_resolve_accurately(): void
    {
        $islands = app(IslandReachabilityService::class);
        $resolver = app(CorridorGraphResolver::class);

        $this->assertSame('ID_KALIMANTAN', $islands->resolveLandmassGroup('ID', 0.99, 118.01));
        $this->assertSame('ID_KALIMANTAN', $islands->resolveLandmassGroup('ID', 2.25, 118.61));
        $this->assertSame('ID_SULAWESI', $islands->resolveLandmassGroup('ID', -5.1130, 119.4094));

        $this->assertSame('ID_SUMATRA', $islands->resolveLandmassGroup('ID', -0.35, 103.60));
        $this->assertSame('ID_SUMATRA', $islands->resolveLandmassGroup('ID', -0.82, 103.47));
        $this->assertSame('ID_SUMATRA', $islands->resolveLandmassGroup('ID', 1.00, 102.90));
        $this->assertSame('ID_KEPRI_BATAM', $islands->resolveLandmassGroup('ID', 1.1206, 104.0147));

        $vnCenter = BaseMapBuilder::COUNTRY_CENTERS['VN'];
        $phCenter = BaseMapBuilder::COUNTRY_CENTERS['PH'];
        $this->assertSame('VN', $islands->locateCountry($vnCenter['lat'], $vnCenter['lng']));
        $this->assertSame('PH', $islands->locateCountry($phCenter['lat'], $phCenter['lng']));

        $eastKaltim = $resolver->resolveNearestHub(0.99, 118.01, 'ID');
        $this->assertContains($eastKaltim['hub']->id, ['IDBPN', 'APBPN', 'IDPNK', 'APPNK', 'IDBDJ', 'APBDJ']);

        $this->assertDatabaseMissing('ports', ['id' => 'APKDI']);
        $this->assertDatabaseMissing('ports', ['id' => 'APKNO']);
        $this->assertDatabaseHas('ports', ['id' => 'APSUB', 'city' => 'Surabaya', 'port_type' => 'AIRPORT']);
        $this->assertDatabaseHas('ports', ['id' => 'APDPS', 'city' => 'Denpasar', 'port_type' => 'AIRPORT']);

        foreach (['IDBPN', 'APBPN', 'IDPNK', 'APPNK', 'IDBDJ', 'APBDJ', 'IDDJJ', 'APDJJ', 'IDSOQ', 'APSOQ', 'IDAMQ', 'APAMQ', 'IDLOM', 'APLOP', 'IDKOE', 'APKOE', 'IDPGK', 'APPGK', 'IDBEN', 'APUPG', 'APBTH', 'MYKCH', 'APKCH', 'MYBKI', 'APBKI', 'PHCEB', 'APCEB', 'PHDVO', 'APDVO'] as $hubId) {
            $this->assertDatabaseHas('ports', ['id' => $hubId, 'approval_status' => Port::APPROVAL_APPROVED, 'is_active' => true]);
        }
    }
}
