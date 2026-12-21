<?php

namespace Tests\Feature;

use App\Modules\Customer\Livewire\BookingWizard;
use App\Modules\Shared\Models\CargoInspectionPhoto;
use App\Modules\Shared\Models\ExchangeRate;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\ShipmentGps;
use App\Notifications\ShipmentStatusNotification;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\CreatesPaidBookingWithLegs;
use Tests\TestCase;

class Stage3CoreOpsAndFieldToolsTest extends TestCase
{
    use CreatesPaidBookingWithLegs;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withHeaders(['Sec-Fetch-Site' => 'same-origin']);
    }

    public function test_bilingual_locale_fx_sync_and_public_rate_estimator(): void
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();

        $this->post('http://fastcargo.local/locale/id')->assertRedirect();
        $this->actingAs($customer, 'customer')
            ->post('http://customer.fastcargo.local/locale/id')
            ->assertRedirect();
        $this->assertSame('id', $customer->fresh()->locale);
        $this->withSession(['locale' => 'id'])
            ->get('http://fastcargo.local/')
            ->assertOk()
            ->assertSee('Lacak Pengiriman');

        ExchangeRate::where('currency_code', 'SGD')->update(['is_manual_override' => true, 'rate_to_idr' => 12000.0]);
        Http::fake(['*' => Http::response(['rates' => ['IDR' => 1, 'USD' => 0.0000625, 'SGD' => 0.00009, 'MYR' => 0.00028, 'THB' => 0.0022]], 200)]);
        Artisan::call('fx:sync-rates');
        $this->assertEquals(16000.0, (float) ExchangeRate::where('currency_code', 'USD')->value('rate_to_idr'));
        $this->assertEquals(12000.0, (float) ExchangeRate::where('currency_code', 'SGD')->value('rate_to_idr'));

        $this->postJson('http://fastcargo.local/estimate-rate', [
            'origin_hub_id' => 'IDJKT',
            'destination_hub_id' => 'SGSIN',
            'weight_kg' => 50,
            'service_tier' => 'REGULAR',
            'currency' => 'USD',
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('display_currency', 'USD')
            ->assertJsonStructure(['total_idr', 'display_amount', 'eta_days', 'eta_hours', 'book_url']);

        Livewire::actingAs($customer, 'customer')
            ->withQueryParams(['origin' => 'IDJKT', 'destination' => 'SGSIN', 'tier' => 'REGULAR'])
            ->test(BookingWizard::class)
            ->assertSet('originPortId', 'IDJKT')
            ->assertSet('destinationPortId', 'SGSIN')
            ->assertSet('serviceTier', 'REGULAR');
    }

    public function test_notifications_scanner_lookup_and_atomic_bulk_leg_actions(): void
    {
        Queue::fake();
        [$booking, , $customer] = $this->createPaidBookingWithLegs('RPN-STG3-OPS', 'INV-STG3-OPS');
        $jktOp = User::where('email', 'operator.id@fastcargo.com')->firstOrFail();

        $customer->notify(new ShipmentStatusNotification($booking->tracking_number, 'BOOKED', 'Booked', 'Created', '/bookings/'.$booking->id));
        $notifId = (string) $customer->notifications()->firstOrFail()->id;

        config([
            'broadcasting.default' => 'pusher',
            'broadcasting.connections.pusher.key' => 'fc-test-key',
            'broadcasting.connections.pusher.secret' => 'fc-test-secret',
        ]);
        app(BroadcastManager::class)->forgetDrivers();
        require base_path('routes/channels.php');

        $this->actingAs($customer, 'customer')
            ->postJson('http://customer.fastcargo.local/broadcasting/auth', [
                'socket_id' => '12345.67890',
                'channel_name' => 'private-App.User.'.$customer->id,
            ])->assertOk()->assertJsonStructure(['auth']);

        $this->actingAs($jktOp, 'operator')
            ->postJson('http://operator.fastcargo.local/broadcasting/auth', [
                'socket_id' => '12345.67890',
                'channel_name' => 'private-App.User.'.$customer->id,
            ])->assertStatus(403);

        $this->postJson('http://operator.fastcargo.local/broadcasting/auth', [
            'socket_id' => '12345.67890',
            'channel_name' => 'private-cargo-fleet.country.ID',
        ])->assertOk()->assertJsonStructure(['auth']);
        $this->postJson('http://operator.fastcargo.local/broadcasting/auth', [
            'socket_id' => '12345.67890',
            'channel_name' => 'private-cargo-fleet.country.SG',
        ])->assertForbidden();
        $this->postJson('http://operator.fastcargo.local/broadcasting/auth', [
            'socket_id' => '12345.67890',
            'channel_name' => 'private-cargo-fleet.admin',
        ])->assertForbidden();

        $this->actingAs($customer, 'customer')
            ->postJson('http://customer.fastcargo.local/broadcasting/auth', [
                'socket_id' => '12345.67890',
                'channel_name' => 'private-cargo-fleet.booking.'.$booking->id,
            ])->assertOk()->assertJsonStructure(['auth']);

        $this->actingAs($customer, 'customer')
            ->getJson('http://customer.fastcargo.local/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 1);

        $this->actingAs($customer, 'customer')
            ->postJson("http://customer.fastcargo.local/notifications/{$notifId}/read")
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        $this->actingAs($jktOp, 'operator')
            ->putJson('http://operator.fastcargo.local/notifications/preferences', ['in_app' => true, 'email' => false, 'whatsapp' => true])
            ->assertOk()
            ->assertJsonPath('notification_preferences.email', false);

        $this->actingAs($jktOp, 'operator')
            ->getJson('http://operator.fastcargo.local/scanner/lookup?code='.urlencode('http://fastcargo.local/track/'.$booking->tracking_number))
            ->assertOk()
            ->assertJsonPath('booking.tracking_number', $booking->tracking_number);

        $leg1 = $booking->shipmentLegs()->orderBy('sequence_order')->firstOrFail();
        $this->postJson('http://operator.fastcargo.local/legs/bulk-action', [
            'action' => 'dispatch_batch',
            'leg_ids' => [$leg1->id],
        ])->assertUnprocessable();
        $this->assertNull($leg1->fresh()->departed_at);
        $this->confirmTestPickup($booking, $jktOp);
        $this->actingAs($jktOp, 'operator')
            ->postJson('http://operator.fastcargo.local/legs/bulk-action', [
                'action' => 'dispatch_batch',
                'leg_ids' => [$leg1->id],
            ])->assertOk()->assertJsonPath('processed', 1);
        $this->assertSame(OpsShipmentLeg::STATUS_IN_TRANSIT, $leg1->fresh()->status);

        $sgsinLeg = $booking->shipmentLegs()->where('from_hub_id', 'SGSIN')->firstOrFail();
        [$booking2] = $this->createPaidBookingWithLegs('RPN-STG3-ATOM', 'INV-STG3-ATOM');
        $b2Leg1 = $booking2->shipmentLegs()->where('sequence_order', 1)->firstOrFail();
        $this->confirmTestPickup($booking2, $jktOp);

        $this->actingAs($jktOp, 'operator')
            ->postJson('http://operator.fastcargo.local/legs/bulk-action', [
                'action' => 'dispatch_batch',
                'leg_ids' => [$b2Leg1->id, $sgsinLeg->id],
            ])->assertStatus(403);
        $this->assertSame(OpsShipmentLeg::STATUS_ASSIGNED, $b2Leg1->fresh()->status);
    }

    public function test_cargo_photo_compression_auth_stream_gps_push_and_sla_watchdog(): void
    {
        Storage::fake('local');
        Queue::fake();
        [$booking, , $customer] = $this->createPaidBookingWithLegs('RPN-STG3-FIELD', 'INV-STG3-FIELD');
        $jktOp = User::where('email', 'operator.id@fastcargo.com')->firstOrFail();
        $stranger = User::factory()->create(['user_type' => 'RETAIL_CUSTOMER', 'status' => 'ACTIVE', 'email_verified_at' => now()]);

        $img = imagecreatetruecolor(80, 60);
        ob_start();
        imagepng($img);
        $pngBytes = (string) ob_get_clean();
        imagedestroy($img);
        $tmpPath = sys_get_temp_dir().'/stg3-test-photo.png';
        file_put_contents($tmpPath, $pngBytes);
        $upload = new UploadedFile($tmpPath, 'cargo.png', 'image/png', null, true);

        $this->actingAs($jktOp, 'operator')
            ->post("http://operator.fastcargo.local/bookings/{$booking->id}/photos", [
                'photo' => $upload,
                'stage' => 'RECEIVE_HUB',
                'caption' => 'Intact seal',
            ])->assertRedirect();

        $photo = CargoInspectionPhoto::where('cargo_booking_id', $booking->id)->firstOrFail();
        Storage::disk('local')->assertExists($photo->storage_path);
        $this->actingAs($customer, 'customer')->get("http://customer.fastcargo.local/photos/{$photo->id}")->assertOk();
        $this->flushSession()->actingAs($stranger, 'customer')->get("http://customer.fastcargo.local/photos/{$photo->id}")->assertStatus(403);

        $leg1 = $booking->shipmentLegs()->orderBy('sequence_order')->firstOrFail();
        $leg1->update(['status' => OpsShipmentLeg::STATUS_IN_TRANSIT, 'departed_at' => now()->subHours(10), 'sla_due_at' => now()->subMinute()]);
        $this->freezeTime();
        $measurement = now()->subSeconds(119)->getTimestampMs();
        $this->actingAs($jktOp, 'operator')
            ->postJson("http://operator.fastcargo.local/legs/{$leg1->id}/gps-push", [
                'measured_at_ms' => $measurement,
                'latitude' => -6.1051,
                'longitude' => 106.8849,
                'speed_knots' => 24.5,
                'heading_degrees' => 95,
            ])->assertOk()->assertJsonPath('success', true);

        $gps = app(ShipmentGps::class);
        $this->assertFalse($gps->evidence($booking->fresh())['stale']);
        $this->travel(1)->second();
        $this->postJson("http://operator.fastcargo.local/legs/{$leg1->id}/gps-push", [
            'measured_at_ms' => $measurement, 'latitude' => 0, 'longitude' => 0,
        ])->assertOk()->assertJsonPath('unchanged', true);
        $this->postJson("http://operator.fastcargo.local/legs/{$leg1->id}/gps-push", [
            'latitude' => 0, 'longitude' => 0,
        ])->assertOk();
        $evidence = $gps->evidence($booking->fresh());
        $this->assertSame(120, $evidence['age_seconds']);
        $this->assertTrue($evidence['stale']);
        $this->assertSame(-6.1051, $evidence['latitude']);
        $this->postJson("http://operator.fastcargo.local/legs/{$leg1->id}/gps-push", [
            'measured_at_ms' => now()->addSecond()->getTimestampMs(), 'latitude' => 0, 'longitude' => 0,
        ])->assertUnprocessable();

        Artisan::call('ops:check-sla-breaches');
        $this->assertSame('BREACHED', $leg1->fresh()->sla_status);
        $this->assertNotNull($leg1->fresh()->sla_escalated_at);
    }
}
