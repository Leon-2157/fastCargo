<?php

namespace Tests\Feature;

use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\AdmRevenueSplit;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\Route;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\EscrowSettlementService;
use App\Modules\Shared\Services\PayGPaymentGatewayService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PayGEscrowAndEpodTest extends TestCase
{
    use DatabaseTransactions;

    protected User $customer;

    protected User $operator;

    protected OpsCargoBooking $booking;

    protected AdmInvoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureTestMerchant();

        Storage::fake('public');

        $this->customer = User::create([
            'id' => Str::uuid()->toString(),
            'name' => 'PayG Customer',
            'email' => 'customer_payg_'.Str::random(6).'@example.com',
            'email_verified_at' => now(),
            'password' => bcrypt('password123'),
            'role' => 'CUSTOMER',
            'phone' => '628123456789',
        ]);

        $this->operator = User::create([
            'id' => Str::uuid()->toString(),
            'name' => 'PayG Operator',
            'email' => 'operator_payg_'.Str::random(6).'@example.com',
            'password' => bcrypt('password123'),
            'role' => 'OPERATOR',
        ]);

        $origin = Port::firstOrCreate(
            ['id' => 'SGSIN'],
            ['name' => 'Port of Singapore', 'city' => 'Singapore', 'country_code' => 'SG', 'port_type' => 'SEA', 'latitude' => 1.2654, 'longitude' => 103.8198]
        );

        $dest = Port::firstOrCreate(
            ['id' => 'IDTPP'],
            ['name' => 'Tanjung Priok', 'city' => 'Jakarta', 'country_code' => 'ID', 'port_type' => 'SEA', 'latitude' => -6.1025, 'longitude' => 106.8825]
        );

        OpsOperatorProfile::updateOrCreate(
            ['country_code' => 'ID'],
            [
                'user_id' => $this->operator->id,
                'employee_id' => 'EMP-PAYG-01',
                'scope_level' => OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR,
                'assigned_hub_id' => null,
                'is_on_duty' => true,
            ]
        );

        $route = Route::firstOrCreate(
            ['origin_port_id' => $origin->id, 'destination_port_id' => $dest->id],
            ['id' => Str::uuid()->toString(), 'transport_mode' => 'SEA', 'transit_time_days' => 2, 'base_rate' => 10000000]
        );

        $this->booking = OpsCargoBooking::create([
            'id' => Str::uuid()->toString(),
            'tracking_number' => 'RPN-20261112-PAYG',
            'shipper_id' => $this->customer->id,
            'route_id' => $route->id,
            'booking_type' => 'RETAIL_LCL',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 100,
            'total_volume_cbm' => 1,
            'declared_goods_value' => 10000000,
            'currency' => 'IDR',
            'cargo_status' => 'BOOKED',
        ]);

        $this->invoice = AdmInvoice::create([
            'id' => Str::uuid()->toString(),
            'invoice_number' => 'INV-20261112-PAYG',
            'user_id' => $this->customer->id,
            'cargo_booking_id' => $this->booking->id,
            'total_invoice_amount' => 10000000,
            'payment_status' => 'UNPAID',
            'due_date' => now()->addDays(7),
        ]);
    }

    public function test_payg_service_generates_valid_qris_svg_and_pending_transaction(): void
    {
        $service = app(PayGPaymentGatewayService::class);
        $qris = $service->generateCheckout($this->invoice, $this->customer);

        $this->assertArrayHasKey('transaction_ref', $qris);
        $this->assertArrayHasKey('qr_svg', $qris);
        $this->assertStringContainsString('<svg', $qris['qr_svg']);
        $this->assertEquals(10000000, $qris['amount']);

        $this->assertDatabaseHas('payment_transactions', [
            'invoice_id' => $this->invoice->id,
            'payment_gateway' => 'DIRECT_QRIS',
            'payment_status' => 'PENDING',
            'transaction_ref' => $qris['transaction_ref'],
        ]);
    }

    public function test_payg_webhook_settlement_updates_invoice_and_funds_escrow(): void
    {
        $service = app(PayGPaymentGatewayService::class);
        $qris = $service->generateCheckout($this->invoice, $this->customer);

        $content = json_encode([
            'event' => 'payment.settled',
            'transaction_ref' => $qris['transaction_ref'],
            'status' => 'SETTLEMENT',
            'amount' => 10000000,
            'currency' => 'IDR',
        ]);

        $response = $this->call(
            'POST',
            'http://fastcargo.local/api/internal/payg/webhook',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_PAYG_SIGNATURE' => 'sha256='.hash_hmac('sha256', $content, config('payg.secret')),
                'HTTP_X_PAYG_TIMESTAMP' => now()->toIso8601String(),
            ],
            $content
        );

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'transaction_ref' => $qris['transaction_ref'],
            'settlement_status' => 'PAID_SETTLED',
        ]);

        $this->invoice->refresh();
        $this->assertEquals('PAID_SETTLED', $this->invoice->payment_status);
        $this->assertNotNull($this->invoice->paid_at);

        // Verify Escrow Ledger is funded with 30/40/30 breakdown
        $escrow = AdmEscrowLedger::where('cargo_booking_id', $this->booking->id)->first();
        $this->assertNotNull($escrow);
        $this->assertEquals(10000000, (float) $escrow->total_paid_amount);
        $this->assertEquals(3000000, (float) $escrow->milestone_1_pickup_amount);
        $this->assertEquals(4000000, (float) $escrow->milestone_2_sailing_amount);
        $this->assertEquals(3000000, (float) $escrow->milestone_3_delivered_amount);
        $this->assertEquals(AdmEscrowLedger::STATUS_HELD_IN_ESCROW, $escrow->escrow_status);
    }

    public function test_escrow_milestone_releases_and_revenue_split(): void
    {
        $service = app(PayGPaymentGatewayService::class);
        $escrowService = app(EscrowSettlementService::class);

        $qris = $service->generateCheckout($this->invoice, $this->customer);
        $service->processSettlement($qris['transaction_ref']);

        // Milestone 1: GATE_IN (30%)
        $escrow = $escrowService->checkAndReleaseMilestone($this->booking, 'GATE_IN');
        $this->assertNotNull($escrow->milestone_1_released_at);
        $this->assertEquals(AdmEscrowLedger::STATUS_PARTIALLY_RELEASED, $escrow->escrow_status);

        // Milestone 2: SAILING (40%)
        $escrow = $escrowService->checkAndReleaseMilestone($this->booking, 'SAILING');
        $this->assertNotNull($escrow->milestone_2_released_at);
        $this->assertEquals(AdmEscrowLedger::STATUS_PARTIALLY_RELEASED, $escrow->escrow_status);

        // Milestone 3: DELIVERED (30%) -> triggers Revenue Split
        $escrow = $escrowService->checkAndReleaseMilestone($this->booking, 'DELIVERED');
        $this->assertNotNull($escrow->milestone_3_released_at);
        $this->assertEquals(AdmEscrowLedger::STATUS_FULLY_SETTLED, $escrow->escrow_status);

        // Verify Revenue Split record
        $split = AdmRevenueSplit::where('cargo_booking_id', $this->booking->id)->first();
        $this->assertNotNull($split);
        $this->assertEquals(1200000, (float) $split->platform_fee_amount); // 12%
        $this->assertEquals(1000000, (float) $split->tax_and_port_dues); // 10%
        $this->assertEquals(7800000, (float) $split->operator_share_amount); // 78%
    }

    public function test_customer_invoice_show_displays_qris_and_simulation_works(): void
    {
        $response = $this->actingAs($this->customer, 'customer')
            ->get("http://customer.fastcargo.local/invoices/{$this->invoice->id}");

        $response->assertStatus(200);
        $response->assertSee('Direct QRIS Gateway');
        $response->assertSee('TOKO MAJU JAYA');
        $response->assertSee('3-Stage Escrow Protection');
        $response->assertDontSee('SociaBuzz');
        $response->assertDontSee('Simulate Instant Pay');

        // Settle active pending QRIS transaction via PayG gateway
        $pendingTx = PaymentTransaction::where('invoice_id', $this->invoice->id)->latest('created_at')->firstOrFail();
        $result = app(PayGPaymentGatewayService::class)->processSettlement($pendingTx->transaction_ref);
        $this->assertTrue($result['success']);

        $this->invoice->refresh();
        $this->assertEquals('PAID_SETTLED', $this->invoice->payment_status);
    }

    public function test_operator_epod_submission_finalizes_delivery_and_releases_escrow(): void
    {
        Storage::fake('local');
        // First fund escrow
        $service = app(PayGPaymentGatewayService::class);
        $qris = $service->generateCheckout($this->invoice, $this->customer);
        $service->processSettlement($qris['transaction_ref']);

        $this->booking->shipmentLegs()->create([
            'sequence_order' => 1, 'leg_type' => 'LAST_MILE', 'transport_mode' => 'TRUCK',
            'from_hub_id' => 'IDTPP', 'to_hub_id' => 'IDTPP', 'status' => 'ARRIVED_HUB',
            'departed_at' => now()->subHour(), 'arrived_at' => now(),
        ]);
        $this->assertNull($this->booking->fresh()->actual_pickup_at);

        $signature = imagecreatetruecolor(24, 12);
        imagefill($signature, 0, 0, imagecolorallocate($signature, 255, 255, 255));
        imageline($signature, 2, 7, 21, 3, imagecolorallocate($signature, 15, 23, 42));
        ob_start();
        imagepng($signature);
        $signatureData = 'data:image/png;base64,'.base64_encode(ob_get_clean());

        $payload = [
            'recipient_name' => 'Ahmad Suhendra',
            'recipient_relation' => 'WAREHOUSE',
            'recipient_phone' => '6281987654321',
            'latitude' => -6.1025,
            'longitude' => 106.8825,
            'signature_data' => $signatureData,
        ];
        $url = "http://operator.fastcargo.local/epod/{$this->booking->id}";
        $this->actingAs($this->operator, 'operator')->withHeader('Sec-Fetch-Site', 'same-origin');
        $this->post($url, ['latitude' => 1.3644, 'longitude' => 103.9915] + $payload)
            ->assertSessionHasErrors('latitude');
        $this->assertDatabaseMissing('ops_epods', ['cargo_booking_id' => $this->booking->id]);
        $this->assertSame(AdmEscrowLedger::STATUS_HELD_IN_ESCROW, $this->booking->escrowLedger()->sole()->escrow_status);

        $response = $this->post($url, $payload);

        $response->assertRedirect("http://operator.fastcargo.local/bookings/{$this->booking->id}");

        $this->booking->refresh();
        $this->assertEquals('DELIVERED', $this->booking->cargo_status);

        $event = $this->booking->trackingEvents()->where('event_type', 'epod_signed')->sole();
        $this->assertSame('epod', $event->location_source);
        $this->assertSame($this->operator->id, $event->actor_user_id);
        $this->assertTrue($event->hasPositionEvidence());
        $this->assertStringNotContainsString('Ahmad Suhendra', $event->description());

        $this->assertDatabaseHas('ops_epods', [
            'cargo_booking_id' => $this->booking->id,
            'recipient_name' => 'Ahmad Suhendra',
            'recipient_relation' => 'WAREHOUSE',
            'recipient_phone' => '6281987654321',
        ]);

        $escrow = AdmEscrowLedger::where('cargo_booking_id', $this->booking->id)->first();
        $this->assertEquals(AdmEscrowLedger::STATUS_FULLY_SETTLED, $escrow->escrow_status);

        $signatureUrl = route('customer.bookings.epod.signature', $this->booking);
        $bookingUrl = route('customer.bookings.show', $this->booking);
        $this->actingAs($this->customer, 'customer')->withSession(['locale' => 'en']);
        $this->get($signatureUrl)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get($bookingUrl)->assertOk()->assertSee($signatureUrl, false);

        Storage::disk('local')->delete($this->booking->epod()->sole()->signature_image_path);
        $this->get($bookingUrl)->assertOk()->assertDontSee($signatureUrl, false)->assertSee('No signature image attached.');
    }
}
