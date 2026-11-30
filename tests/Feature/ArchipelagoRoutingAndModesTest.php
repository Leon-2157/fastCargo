<?php

namespace Tests\Feature;

use App\Modules\Customer\Services\BookingOrderService;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\Route;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\Geo\IslandReachabilityService;
use App\Modules\Shared\Services\RoutingEngineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ArchipelagoRoutingAndModesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response([], 503)]);
        $this->seed();
    }

    public function test_archipelago_routes_connect_the_correct_seaports_and_airports(): void
    {
        $islands = app(IslandReachabilityService::class);
        $this->assertSame('ID_KALIMANTAN', $islands->resolveLandmassGroup('ID', 1.20, 118.15));
        $this->assertSame('ID_SUMATRA', $islands->resolveLandmassGroup('ID', -0.90, 103.53));
        $this->assertStringContainsString('Juanda', Port::findOrFail('APSUB')->name);
        $this->assertStringContainsString('Ngurah Rai', Port::findOrFail('APDPS')->name);
        $this->assertDatabaseMissing('ports', ['id' => 'APKDI']);
        $this->assertDatabaseMissing('ports', ['id' => 'APKNO']);

        foreach ([
            ['IDBPN', 'APBPN'],
            ['IDDJJ', 'APDJJ'],
            ['IDAMQ', 'APAMQ'],
            ['IDLOM', 'APLOP'],
            ['IDKOE', 'APKOE'],
        ] as [$seaport, $airport]) {
            foreach (['REGULAR' => ['SEA', 'IDJKT', $seaport], 'EXPRESS' => ['AIR', 'APCGK', $airport]] as $tier => [$mode, $from, $to]) {
                $plan = $this->plan('IDJKT', $seaport, $tier);
                $linehaul = collect($plan['legs'])->sole('leg_type', OpsShipmentLeg::TYPE_DOMESTIC_LINEHAUL);
                $this->assertSame([$mode, $from, $to], [$linehaul['transport_mode'], $linehaul['from_hub_id'], $linehaul['to_hub_id']]);
            }
        }
    }

    public function test_regular_changi_snaps_to_seaport_and_honors_corridor_hours_and_availability(): void
    {
        $corridor = Route::updateOrCreate([
            'origin_port_id' => 'IDJKT',
            'destination_port_id' => 'SGSIN',
            'transport_mode' => 'SEA',
        ], [
            'is_active' => true,
            'transit_days' => 3,
            'estimated_transit_hours' => 54,
            'base_rate_idr' => 50000,
        ]);

        $plan = $this->plan('IDJKT', 'APSIN', 'REGULAR');
        $this->assertSame('SGSIN', $plan['effective_destination_hub']);
        $linehaul = collect($plan['legs'])->sole('leg_type', OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL);
        $this->assertSame(['SEA', 'IDJKT', 'SGSIN'], [$linehaul['transport_mode'], $linehaul['from_hub_id'], $linehaul['to_hub_id']]);
        $this->assertNotContains('APSIN', array_column($plan['legs'], 'to_hub_id'));
        $this->assertGreaterThanOrEqual(54, $plan['estimated_transit_hours']);
        $corridor->update(['estimated_transit_hours' => 78]);
        $this->assertEqualsWithDelta(24, $this->plan('IDJKT', 'APSIN', 'REGULAR')['estimated_transit_hours'] - $plan['estimated_transit_hours'], 0.01);

        $corridor->update(['is_active' => false]);
        try {
            $this->plan('IDJKT', 'APSIN', 'REGULAR');
            $this->fail('The deactivated corridor accepted a booking plan.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('IDJKT -> SGSIN via SEA', $exception->errors()['serviceTier'][0]);
        }
    }

    public function test_off_duty_desk_keeps_hubs_bookable_and_leaves_work_unassigned(): void
    {
        OpsOperatorProfile::where('country_code', 'ID')->update(['is_on_duty' => false]);
        $engine = app(RoutingEngineService::class);
        $resolved = $engine->resolveNearestHub(-6.1050, 106.8847, 'ID');
        $this->assertSame('IDJKT', $resolved['hub']->id);

        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        [$booking, $invoice] = app(BookingOrderService::class)->create(
            $customer,
            $resolved['hub'],
            Port::findOrFail('APSIN'),
            $this->plan('IDJKT', 'APSIN', 'REGULAR'),
            ['hs_code' => '8471.30', 'cargo_type' => 'GENERAL_CARGO', 'total_weight_kg' => 20, 'total_volume_cbm' => 0.2, 'declared_goods_value' => 100000],
            [],
        );

        $this->assertSame('BOOKED', $booking->cargo_status);
        $this->assertSame('SGSIN', $booking->destination_hub_id);
        $this->assertSame('SGSIN', $booking->route->destination_port_id);
        $this->assertNull($booking->assigned_operator_id);
        $firstLeg = $booking->shipmentLegs()->firstOrFail();
        $this->assertSame(OpsShipmentLeg::STATUS_PENDING, $firstLeg->status);
        $this->assertNull($firstLeg->assigned_operator_id);
        $this->assertSame($booking->id, $invoice->cargo_booking_id);
    }

    private function plan(string $origin, string $destination, string $tier): array
    {
        return app(RoutingEngineService::class)->planRoute(
            Port::findOrFail($origin),
            Port::findOrFail($destination),
            $tier,
            'GENERAL_CARGO',
            20,
            0.2,
        );
    }
}
