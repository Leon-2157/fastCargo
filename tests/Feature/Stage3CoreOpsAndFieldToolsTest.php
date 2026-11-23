<?php

namespace Tests\Feature;

use App\Jobs\SendSettledShipmentDocumentsJob;
use App\Jobs\SendWhatsAppNotification;
use App\Mail\SettledShipmentDocumentsMail;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\CargoInspectionPhoto;
use App\Modules\Shared\Models\ExchangeRate;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\Documents\ShipmentDocumentGenerator;
use App\Modules\Shared\Services\RoutingEngineService;
use App\Notifications\ShipmentStatusNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Stage3CoreOpsAndFieldToolsTest extends TestCase
{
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
            ->withSession(['customer_two_factor_verified' => true])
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
    }

    public function test_dompdf_commercial_invoice_a6_qr_label_and_settled_dispatch(): void
    {
        Mail::fake();
        Queue::fake();

        [$booking, $invoice, $customer] = $this->createPaidBookingWithLegs('RPN-STG3-PDF', 'INV-STG3-PDF');
        $generator = app(ShipmentDocumentGenerator::class);

        $invoiceBinary = $generator->renderCommercialInvoicePdf($invoice);
        $labelBinary = $generator->renderShippingLabelPdf($booking);
        $this->assertStringStartsWith('%PDF-', $invoiceBinary);
        $this->assertStringStartsWith('%PDF-', $labelBinary);

        $this->actingAs($customer, 'customer')
            ->withSession(['customer_two_factor_verified' => true])
            ->get("http://customer.fastcargo.local/bookings/{$booking->id}/label")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        (new SendSettledShipmentDocumentsJob($invoice->id))->handle($generator);
        Mail::assertSent(SettledShipmentDocumentsMail::class, fn (SettledShipmentDocumentsMail $mail): bool => count($mail->attachments()) === 2);
        Queue::assertPushed(SendWhatsAppNotification::class);
    }

    public function test_notifications_scanner_lookup_and_atomic_bulk_leg_actions(): void
    {
        Queue::fake();
        [$booking, , $customer] = $this->createPaidBookingWithLegs('RPN-STG3-OPS', 'INV-STG3-OPS');
        $jktOp = User::where('email', 'operator@fastcargo.com')->firstOrFail();

        $customer->notify(new ShipmentStatusNotification($booking->tracking_number, 'BOOKED', 'Booked', 'Created', '/bookings/'.$booking->id));
        $notifId = (string) $customer->notifications()->firstOrFail()->id;

        $this->actingAs($customer, 'customer')
            ->withSession(['customer_two_factor_verified' => true])
            ->getJson('http://customer.fastcargo.local/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 1);

        $this->actingAs($customer, 'customer')
            ->withSession(['customer_two_factor_verified' => true])
            ->postJson("http://customer.fastcargo.local/notifications/{$notifId}/read")
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        $this->actingAs($jktOp, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->putJson('http://operator.fastcargo.local/notifications/preferences', ['in_app' => true, 'email' => false, 'whatsapp' => true])
            ->assertOk()
            ->assertJsonPath('notification_preferences.email', false);

        $this->actingAs($jktOp, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->getJson('http://operator.fastcargo.local/scanner/lookup?code='.urlencode('http://fastcargo.local/track/'.$booking->tracking_number))
            ->assertOk()
            ->assertJsonPath('booking.tracking_number', $booking->tracking_number);

        $leg1 = $booking->shipmentLegs()->orderBy('sequence_order')->firstOrFail();
        $this->actingAs($jktOp, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->postJson('http://operator.fastcargo.local/legs/bulk-action', [
                'action' => 'dispatch_batch',
                'leg_ids' => [$leg1->id],
            ])->assertOk()->assertJsonPath('processed', 1);
        $this->assertSame(OpsShipmentLeg::STATUS_IN_TRANSIT, $leg1->fresh()->status);

        $sgsinLeg = $booking->shipmentLegs()->where('from_hub_id', 'SGSIN')->firstOrFail();
        [$booking2] = $this->createPaidBookingWithLegs('RPN-STG3-ATOM', 'INV-STG3-ATOM');
        $b2Leg1 = $booking2->shipmentLegs()->where('sequence_order', 1)->firstOrFail();

        $this->actingAs($jktOp, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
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
        $jktOp = User::where('email', 'operator@fastcargo.com')->firstOrFail();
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
            ->withSession(['operator_two_factor_verified' => true])
            ->post("http://operator.fastcargo.local/bookings/{$booking->id}/photos", [
                'photo' => $upload,
                'stage' => 'RECEIVE_HUB',
                'caption' => 'Intact seal',
            ])->assertRedirect();

        $photo = CargoInspectionPhoto::where('cargo_booking_id', $booking->id)->firstOrFail();
        Storage::disk('local')->assertExists($photo->storage_path);
        $this->actingAs($customer, 'customer')->withSession(['customer_two_factor_verified' => true])->get("http://customer.fastcargo.local/photos/{$photo->id}")->assertOk();
        $this->flushSession()->actingAs($stranger, 'customer')->withSession(['customer_two_factor_verified' => true])->get("http://customer.fastcargo.local/photos/{$photo->id}")->assertStatus(403);

        $leg1 = $booking->shipmentLegs()->orderBy('sequence_order')->firstOrFail();
        $leg1->update(['status' => OpsShipmentLeg::STATUS_IN_TRANSIT, 'departed_at' => now()->subHours(10), 'sla_due_at' => now()->subMinute()]);
        $this->actingAs($jktOp, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->postJson("http://operator.fastcargo.local/legs/{$leg1->id}/gps-push", [
                'latitude' => -6.1051,
                'longitude' => 106.8849,
                'speed_knots' => 24.5,
                'heading_degrees' => 95,
            ])->assertOk()->assertJsonPath('success', true);

        Artisan::call('ops:check-sla-breaches');
        $this->assertSame('BREACHED', $leg1->fresh()->sla_status);
        $this->assertNotNull($leg1->fresh()->sla_escalated_at);
    }

    /**
     * @return array{0: OpsCargoBooking, 1: AdmInvoice, 2: User}
     */
    private function createPaidBookingWithLegs(string $tracking, string $invoiceNo): array
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $plan = app(RoutingEngineService::class)->planRoute(Port::findOrFail('IDJKT'), Port::findOrFail('SGSIN'), 'REGULAR', 'GENERAL_CARGO', 50, 0.4);
        $booking = OpsCargoBooking::create([
            'tracking_number' => $tracking,
            'shipper_id' => $customer->id,
            'service_tier' => 'REGULAR',
            'origin_hub_id' => 'IDJKT',
            'destination_hub_id' => 'SGSIN',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 50,
            'total_volume_cbm' => 0.4,
            'declared_goods_value' => 5000000,
            'cargo_status' => OpsCargoBooking::STATUS_BOOKED,
        ]);
        app(RoutingEngineService::class)->persistLegsForBooking($booking, $plan['legs']);
        $invoice = AdmInvoice::create([
            'invoice_number' => $invoiceNo,
            'user_id' => $customer->id,
            'cargo_booking_id' => $booking->id,
            'total_invoice_amount' => $plan['total_fee_idr'],
            'currency' => 'IDR',
            'currency_code' => 'IDR',
            'exchange_rate_snapshot' => 1.0,
            'due_date' => now()->addDays(3)->toDateString(),
            'payment_status' => AdmInvoice::STATUS_PAID_SETTLED,
            'paid_at' => now(),
        ]);

        return [$booking, $invoice, $customer];
    }
}
