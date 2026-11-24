<?php

namespace Tests\Feature;

use App\Modules\Customer\Livewire\BookingWizard;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\Route;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\ExchangeRateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerDashboardCockpitAndProfileTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->customer = User::factory()->create(['user_type' => 'RETAIL_CUSTOMER', 'status' => 'ACTIVE']);
        $this->actingAs($this->customer, 'customer');
    }

    private function booking(string $status, string $tier = 'REGULAR'): OpsCargoBooking
    {
        return OpsCargoBooking::create([
            'shipper_id' => $this->customer->id, 'tracking_number' => 'FC-'.Str::random(10),
            'origin_hub_id' => 'IDJKT', 'destination_hub_id' => 'SGSIN',
            'route_id' => Route::where('origin_port_id', 'IDJKT')->where('destination_port_id', 'SGSIN')->firstOrFail()->id,
            'total_weight_kg' => 80, 'total_volume_cbm' => 2, 'declared_goods_value' => 10000,
            'cargo_status' => $status, 'cargo_type' => 'GENERAL_CARGO', 'service_tier' => $tier,
        ]);
    }

    private function invoice(OpsCargoBooking $booking, string $status, int $amount): AdmInvoice
    {
        return AdmInvoice::create(['invoice_number' => 'INV-'.Str::random(10),
            'cargo_booking_id' => $booking->id, 'payment_status' => $status,
            'due_date' => now()->addDay(), 'total_invoice_amount' => $amount, 'currency' => 'IDR']);
    }

    public function test_empty_cockpit_distinguishes_missing_history_and_pending_actions(): void
    {
        $response = $this->get(route('customer.dashboard'))->assertOk()
            ->assertSee('customerCockpitMap')->assertSee(__('dashboard.no_bookings'))
            ->assertSee(__('dashboard.no_history'))->assertSee('—')->assertSee(__('dashboard.all_clear'))
            ->assertSee(__('dashboard.no_activity'));
        $data = $response->viewData('dashboard');
        $this->assertNull($data['mode_sla']['sla']['on_time_pct']);
        $this->assertSame([], $data['next_actions']);
        foreach ($data['traffic']['ranges'] as $points) {
            $this->assertEquals(0, array_sum(array_column($points, 'volume')));
            $this->assertEquals(0, array_sum(array_column($points, 'spend_idr')));
        }
    }

    public function test_owned_metrics_waybills_feed_and_kpi_destinations(): void
    {
        $this->travelTo(now()->startOfMonth()->addDays(8)->setTime(12, 0));
        $this->withSession(['currency' => 'SGD']);
        $moving = $this->booking('IN_TRANSIT', 'EXPRESS');
        $moving->shipmentLegs()->create(['sequence_order' => 1, 'leg_type' => 'INTERNATIONAL_LINEHAUL', 'transport_mode' => 'AIR',
            'from_hub_id' => 'IDJKT', 'to_hub_id' => 'SGSIN', 'status' => 'IN_TRANSIT']);
        $hold = $this->booking('BOOKED');
        $hold->update(['customs_channel' => 'RED']);
        $done = $this->booking('DELIVERED');
        $done->shipmentLegs()->create(['sequence_order' => 1, 'leg_type' => 'LAST_MILE', 'transport_mode' => 'TRUCK', 'sla_status' => 'BREACHED']);
        $this->booking('DELIVERED')->update(['customs_channel' => 'RED']);
        foreach (range(1, 18) as $i) {
            $this->booking('CANCELLED');
        }
        $paid = $this->invoice($moving, 'PAID_SETTLED', 120000);
        $previous = $this->invoice($moving, 'PAID_SETTLED', 60000);
        $previous->update(['paid_at' => now()->subMonth()]);
        $unpaid = $this->invoice($hold, 'OVERDUE', 20000);
        $partial = $this->invoice($moving, 'PARTIALLY_PAID', 10000);
        $moving->trackingEvents()->create(['event_name' => 'Cleared for departure', 'current_status' => 'IN_TRANSIT',
            'event_timestamp' => now()->subMinutes(3), 'latitude' => 1.26, 'longitude' => 103.82]);
        $this->customer->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'invoice',
            'data' => ['title' => 'Invoice ready', 'message' => $unpaid->invoice_number, 'url' => route('customer.invoices.show', $unpaid)]]);
        $response = $this->get(route('customer.dashboard'))->assertOk()->assertSee('Express')->assertSee('Regular')
            ->assertSee('Live consignment deck')->assertSee('Transport &amp; SLA', false)->assertSee('On-Time SLA')
            ->assertSee('Next action')->assertSee('Recent activity')->assertSee('Invoice ready')->assertSee('Cleared for departure')
            ->assertSee('+100% vs last month')->assertSee('1 overdue')
            ->assertSee('100%')->assertSee('data-no-matches', false);
        $d = $response->viewData('dashboard');
        foreach ($d['kpis'] as $kpi) {
            $response->assertSee($kpi['href']);
        }
        $this->assertEquals(2, $d['kpis']['active']['count']);
        $this->assertEquals(1, $d['kpis']['active']['in_transit_count']);
        $this->assertEquals(1, $d['kpis']['on_hold']['count']);
        $this->assertEquals(120000, $d['kpis']['monthly_spend']['amount_idr']);
        $this->assertEquals(100, $d['kpis']['monthly_spend']['delta_pct']);
        $this->assertEquals(30000, $d['kpis']['unpaid']['amount_idr']);
        $response->assertSee(app(ExchangeRateService::class)->convertFromIdr(120000, 'SGD')['formatted']);
        $this->assertSame(['7d' => 7, '30d' => 6, '6m' => 6], array_map('count', $d['traffic']['ranges']));
        $this->assertEquals(4, array_sum(array_column($d['traffic']['ranges']['7d'], 'volume')));
        $this->assertEquals(120000, array_sum(array_column($d['traffic']['ranges']['7d'], 'spend_idr')));
        $this->assertEquals(25, $d['traffic']['tier_split']['express_pct']);
        $this->assertCount(20, $d['consignments']);
        $this->assertEqualsCanonicalizing([$hold->id, $moving->id], array_column(array_slice($d['consignments'], 0, 2), 'id'));
        $row = collect($d['consignments'])->firstWhere('id', $moving->id);
        $this->assertSame('To Singapore - Singapore', $row['realtime_location']);
        $this->assertDoesNotMatchRegularExpression('/\b(ID|SG)\b/', $row['corridor']);
        $this->assertEquals(50, $d['mode_sla']['sla']['on_time_pct']);
        $this->assertSame(1, $d['mode_sla']['modes']['AIR']['count']);
        $this->assertSame(1, $d['mode_sla']['modes']['TRUCK']['count']);
        $this->assertSame(['invoice', 'customs'], array_column($d['next_actions'], 'kind'));
        $this->assertSame(['notification', 'milestone'], array_column($d['activity_feed'], 'source'));
        $this->assertSame(1, $d['unread_notification_count']);
        $this->withHeader('Sec-Fetch-Site', 'same-origin')->postJson(route('customer.notifications.read-all'))->assertOk()->assertJsonPath('unread_count', 0);

        $this->get($d['kpis']['on_hold']['href'])->assertOk()->assertViewHas('bookings', fn ($page) => $page->pluck('id')->all() === [$hold->id]);
        $this->get($d['kpis']['unpaid']['href'])->assertOk()->assertSee($partial->invoice_number)->assertSee($unpaid->invoice_number)->assertDontSee($paid->invoice_number);
        $this->get($d['kpis']['monthly_spend']['href'])->assertOk()->assertSee($paid->invoice_number)->assertDontSee($partial->invoice_number);
        $unpaid->update(['payment_status' => 'PAID_SETTLED']);
        $data = $this->get(route('customer.dashboard'))->assertOk()->viewData('dashboard');
        $this->assertSame(['customs', 'rating'], array_column($data['next_actions'], 'kind'));
    }

    public function test_wizard_reuses_pin_geometry_and_only_shows_available_departures(): void
    {
        config(['services.routing.osrm_url' => 'https://routing.example']);
        Http::fake(['routing.example/*' => Http::response(['routes' => [['distance' => 1000, 'geometry' => ['coordinates' => [[106.8, -6.1], [106.9, -6.2]]]]]])]);
        OpsManifest::query()->update(['status' => 'ARRIVED']);
        $wizard = Livewire::actingAs($this->customer, 'customer')->test(BookingWizard::class)->assertDontSee('Upcoming Departures');
        OpsManifest::create(['manifest_number' => 'FC-DEPARTURE', 'origin_port_id' => 'IDJKT', 'destination_port_id' => 'SGSIN',
            'vessel_or_vehicle_name' => 'Voyager', 'voyage_number' => 'FC-008', 'departure_eta' => now()->addDay(), 'arrival_eta' => now()->addDays(3)]);
        $wizard->call('$refresh')->assertSee('Upcoming Departures')->assertSee('Jakarta - Indonesia')->assertSee('Singapore - Singapore');
        $wizard->call('setOriginCoordinates', -6.1204, 106.8507, 'Pickup', 'ID')
            ->call('setDestinationCoordinates', 1.3092, 103.8341, 'Delivery', 'SG')->assertHasNoErrors();
        $sent = Http::recorded()->count();
        $this->assertGreaterThanOrEqual(2, $sent);
        $wizard->set('serviceTier', 'REGULAR')->assertHasNoErrors()->set('serviceTier', 'EXPRESS')->assertHasNoErrors()->set('serviceTier', 'REGULAR')->assertHasNoErrors();
        Http::assertSentCount($sent);
    }

    public function test_profiles_render_the_stretched_grid_for_all_four_roles(): void
    {
        $hub = OpsOperatorProfile::where('scope_level', OpsOperatorProfile::SCOPE_HUB_OPERATOR)->firstOrFail()->user;
        $country = OpsOperatorProfile::where('scope_level', OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR)->firstOrFail()->user;
        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();
        foreach ([[$this->customer, 'customer', 'customer'], [$hub, 'operator', 'operator'],
            [$country, 'operator', 'operator.country'], [$admin, 'admin', 'admin']] as [$user, $guard, $prefix]) {
            $this->actingAs($user, $guard)->get(route($prefix.'.profile.show'))->assertOk()
                ->assertSee('items-stretch')->assertSee('lg:col-span-7')->assertSee('lg:col-span-5')->assertSee('Update Password');
        }
    }
}
