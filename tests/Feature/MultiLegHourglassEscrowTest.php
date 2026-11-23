<?php

namespace Tests\Feature;

use App\Jobs\DispatchLegTelemetryJob;
use App\Jobs\SendWhatsAppNotification;
use App\Modules\Operator\Services\LegExecutionService;
use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\AdmLegPayout;
use App\Modules\Shared\Models\AdmRevenueSplit;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\EscrowSettlementService;
use App\Modules\Shared\Services\PayGPaymentGatewayService;
use App\Modules\Shared\Services\RoutingEngineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MultiLegHourglassEscrowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_routing_engine_builds_topologies_safety_rules_and_radius_fallback(): void
    {
        $engine = app(RoutingEngineService::class);
        $jkt = Port::findOrFail('IDJKT');
        $btj = Port::findOrFail('IDBTJ');
        $thbkk = Port::findOrFail('THBKK');

        // 1. Same-Hub creates only 2 local legs without Provincial/Gateway escalation
        $sameHub = $engine->planRoute($jkt, $jkt, 'REGULAR', 'GENERAL_CARGO', 50, 0.4);
        $this->assertSame('SAME_HUB', $sameHub['scope']);
        $this->assertCount(2, $sameHub['legs']);
        $this->assertSame('FIRST_MILE', $sameHub['legs'][0]['leg_type']);
        $this->assertSame('LAST_MILE', $sameHub['legs'][1]['leg_type']);

        // 2. Cross-Border REGULAR routes IDBTJ -> IDMED (feeder) -> THBKK (SEA) -> last mile
        $crossRegular = $engine->planRoute($btj, $thbkk, 'REGULAR', 'GENERAL_CARGO', 120, 1.0);
        $this->assertSame('CROSS_BORDER', $crossRegular['scope']);
        $this->assertSame('SEA', $crossRegular['linehaul_mode']);
        $legTypes = array_column($crossRegular['legs'], 'leg_type');
        $this->assertSame(['FIRST_MILE', 'FEEDER', 'INTERNATIONAL_LINEHAUL', 'LAST_MILE'], $legTypes);
        $this->assertSame('IDMED', $crossRegular['legs'][2]['from_hub_id']);
        $this->assertSame('THBKK', $crossRegular['legs'][2]['to_hub_id']);
        $this->assertSame('EXPORT', $crossRegular['legs'][2]['customs_type']);

        // 3. Cross-Border EXPRESS routes via AIR gateways APMED -> APBKK with higher fee
        $crossExpress = $engine->planRoute($btj, $thbkk, 'EXPRESS', 'GENERAL_CARGO', 120, 1.0);
        $this->assertSame('AIR', $crossExpress['linehaul_mode']);
        $this->assertSame('APMED', $crossExpress['legs'][2]['from_hub_id']);
        $this->assertSame('APBKK', $crossExpress['legs'][2]['to_hub_id']);
        $this->assertGreaterThan($crossRegular['total_fee_idr'], $crossExpress['total_fee_idr']);

        // 4. Safety rules block EXPRESS + DANGEROUS_GOODS, EXPRESS > 2000kg, and cross-sea LAND
        try {
            $engine->planRoute($btj, $thbkk, 'EXPRESS', 'DANGEROUS_GOODS', 50, 0.2);
            $this->fail('Expected DANGEROUS_GOODS EXPRESS rejection');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('serviceTier', $e->errors());
        }

        try {
            $engine->planRoute($btj, $thbkk, 'EXPRESS', 'GENERAL_CARGO', 2500, 5.0);
            $this->fail('Expected overweight EXPRESS rejection');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('totalWeightKg', $e->errors());
        }

        try {
            $engine->validateSafety('REGULAR', 'GENERAL_CARGO', 100, $btj, $thbkk, 'LAND');
            $this->fail('Expected cross-sea LAND rejection between ID and TH');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('serviceTier', $e->errors());
        }

        // 5. Out-of-radius pin still snaps to closest serviceable hub and computes distance surcharge
        $takengon = $engine->resolveNearestHub(4.6319, 96.8472, 'ID');
        $this->assertSame('IDBTJ', $takengon['hub']->id);
        $this->assertTrue($takengon['exceeds_radius']);
        $this->assertGreaterThan(0.0, $takengon['surcharge_idr']);
    }

    public function test_hourglass_consolidation_merges_distinct_bookings_onto_shared_segment_manifest(): void
    {
        $engine = app(RoutingEngineService::class);
        $customer = User::where('email', 'customer@example.com')->firstOrFail();

        $medUser = User::create([
            'name' => 'Medan Hub Officer',
            'email' => 'pjh.idmed@fastcargo.local',
            'password' => Hash::make('password'),
            'user_type' => 'OPERATOR_USER',
            'status' => 'ACTIVE',
        ]);
        OpsOperatorProfile::create([
            'user_id' => $medUser->id,
            'employee_id' => 'OPS-MED-001',
            'scope_level' => OpsOperatorProfile::SCOPE_HUB_OPERATOR,
            'country_code' => 'ID',
            'assigned_hub_id' => 'IDMED',
            'role_tier' => 'OPERATOR_INTERNATIONAL',
            'is_on_duty' => true,
        ]);

        $idbtj = Port::findOrFail('IDBTJ');
        $idmed = Port::findOrFail('IDMED');
        $thbkk = Port::findOrFail('THBKK');
        $mypkg = Port::findOrFail('MYPKG');

        // Booking A: Banda Aceh -> Bangkok (feeder passes through IDBTJ -> IDMED)
        $planA = $engine->planRoute($idbtj, $thbkk, 'REGULAR', 'GENERAL_CARGO', 80, 0.5);
        $bookingA = OpsCargoBooking::create([
            'tracking_number' => 'RPN-HG-A01',
            'shipper_id' => $customer->id,
            'service_tier' => 'REGULAR',
            'origin_hub_id' => 'IDBTJ',
            'destination_hub_id' => 'THBKK',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 80,
            'total_volume_cbm' => 0.5,
            'declared_goods_value' => 10000000,
            'cargo_status' => 'BOOKED',
        ]);
        $legsA = $engine->persistLegsForBooking($bookingA, $planA['legs']);
        $feederA = $legsA->firstWhere('leg_type', OpsShipmentLeg::TYPE_FEEDER);
        $linehaulA = $legsA->firstWhere('leg_type', OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL);
        $this->assertNotNull($feederA);
        $this->assertNotNull($linehaulA);

        // Booking B: Banda Aceh -> Port Klang (shares IDBTJ -> IDMED feeder corridor despite different country/destination!)
        $planB = $engine->planRoute($idbtj, $mypkg, 'REGULAR', 'GENERAL_CARGO', 60, 0.4);
        $bookingB = OpsCargoBooking::create([
            'tracking_number' => 'RPN-HG-B02',
            'shipper_id' => $customer->id,
            'service_tier' => 'REGULAR',
            'origin_hub_id' => 'IDBTJ',
            'destination_hub_id' => 'MYPKG',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 60,
            'total_volume_cbm' => 0.4,
            'declared_goods_value' => 8000000,
            'cargo_status' => 'BOOKED',
        ]);
        $legsB = $engine->persistLegsForBooking($bookingB, $planB['legs']);
        $feederB = $legsB->firstWhere('leg_type', OpsShipmentLeg::TYPE_FEEDER);
        $this->assertSame('IDBTJ', $feederB->from_hub_id);
        $this->assertSame('IDMED', $feederB->to_hub_id);

        // Single shared feeder manifest IDBTJ -> IDMED consolidates BOTH distinct bookings
        $feederManifest = OpsManifest::create([
            'id' => Str::uuid()->toString(),
            'manifest_number' => 'MMK-BTJ-MED-HG1',
            'origin_port_id' => 'IDBTJ',
            'destination_port_id' => 'IDMED',
            'vessel_or_vehicle_name' => 'Sumatra Consolidation Truck 01',
            'voyage_number' => 'TRK-HG-01',
            'departure_eta' => now()->addHours(2),
            'arrival_eta' => now()->addHours(12),
            'status' => 'PREPARING',
        ]);

        foreach ([$feederA, $feederB] as $idx => $legItem) {
            $this->actingAs($medUser, 'operator')
                ->withSession(['operator_two_factor_verified' => true])
                ->withHeader('Sec-Fetch-Site', 'same-origin')
                ->post("http://operator.fastcargo.local/manifests/{$feederManifest->id}/assign-leg", [
                    'shipment_leg_id' => $legItem->id,
                    'container_serial_number' => 'FCGU-10000'.$idx.'-1',
                    'container_type' => 'DRY_20FT',
                ])
                ->assertRedirect();
        }

        $this->actingAs($medUser, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://operator.fastcargo.local/manifests/{$feederManifest->id}/seal", ['origin_seal_number' => 'SEAL-FC-9371'])
            ->assertRedirect();

        $this->assertSame(2, $feederManifest->manifestItems()->count());
        $this->assertSame($feederManifest->id, $feederA->fresh()->manifest_id);
        $this->assertSame($feederManifest->id, $feederB->fresh()->manifest_id);
        $this->assertSame('GATE_IN', $bookingA->fresh()->cargo_status);
        $this->assertSame('GATE_IN', $bookingB->fresh()->cargo_status);
    }

    public function test_paid_settled_gate_pre_alert_excludes_transit_and_mode_a_telemetry_5s_10s(): void
    {
        Queue::fake();

        $engine = app(RoutingEngineService::class);
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $idOn = OpsOperatorProfile::with('user')->where('scope_level', OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR)->where('country_code', 'ID')->firstOrFail();
        $thOn = OpsOperatorProfile::with('user')->where('scope_level', OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR)->where('country_code', 'TH')->firstOrFail();
        $myOn = OpsOperatorProfile::with('user')->where('scope_level', OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR)->where('country_code', 'MY')->firstOrFail();

        // Give distinct country ON phones so Queue assertion accurately identifies recipients
        $idOn->user->update(['phone' => '+628111000001']);
        $thOn->user->update(['phone' => '+668111000002']);
        $myOn->user->update(['phone' => '+608111000003']);

        $idmed = Port::findOrFail('IDMED');
        $thbkk = Port::findOrFail('THBKK');
        $plan = $engine->planRoute($idmed, $thbkk, 'REGULAR', 'GENERAL_CARGO', 150, 1.2);

        $booking = OpsCargoBooking::create([
            'tracking_number' => 'RPN-M2-PREALERT',
            'shipper_id' => $customer->id,
            'service_tier' => 'REGULAR',
            'origin_hub_id' => 'IDMED',
            'destination_hub_id' => 'THBKK',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 150,
            'total_volume_cbm' => 1.2,
            'declared_goods_value' => 15000000,
            'cargo_status' => 'DRAFT',
        ]);
        $legs = $engine->persistLegsForBooking($booking, $plan['legs']);
        $leg1 = $legs->first();
        $leg2 = $legs->get(1);

        $invoice = AdmInvoice::create([
            'invoice_number' => 'INV-M2-001',
            'user_id' => $customer->id,
            'cargo_booking_id' => $booking->id,
            'total_invoice_amount' => $plan['total_fee_idr'],
            'currency' => 'IDR',
            'due_date' => now()->addDays(3)->toDateString(),
            'payment_status' => AdmInvoice::STATUS_UNPAID,
        ]);

        // Unpaid booking dispatch MUST be rejected (PAID_SETTLED gate)
        $this->actingAs($idOn->user, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://operator.fastcargo.local/country/fallback/legs/{$leg1->id}/dispatch")
            ->assertSessionHasErrors('payment_status');

        // Settle invoice via PayG -> fires pre-alert to ID & TH ONs ONLY (NOT MY!)
        $tx = PaymentTransaction::create([
            'id' => Str::uuid()->toString(),
            'invoice_id' => $invoice->id,
            'payer_user_id' => $customer->id,
            'payment_gateway' => 'DIRECT_QRIS',
            'payment_channel' => 'QRIS',
            'transaction_ref' => 'QRIS-M2-TEST01',
            'amount' => $invoice->total_invoice_amount,
            'payment_status' => 'PENDING',
        ]);
        app(PayGPaymentGatewayService::class)->processSettlement($tx->transaction_ref);

        $this->assertNotNull($booking->fresh()->pre_alert_sent_at);

        Queue::assertPushed(SendWhatsAppNotification::class, fn ($job): bool => $job->contextTag === 'country_pre_alert' && $job->phone === '628111000001');
        Queue::assertPushed(SendWhatsAppNotification::class, fn ($job): bool => $job->contextTag === 'country_pre_alert' && $job->phone === '668111000002');
        Queue::assertNotPushed(SendWhatsAppNotification::class, fn ($job): bool => $job->contextTag === 'country_pre_alert' && $job->phone === '608111000003');

        // Payment settlement automatically starts Leg 1 (FIRST_MILE, TRUCK = 6 steps / 7.5s)
        $this->assertSame(OpsShipmentLeg::STATUS_IN_TRANSIT, $leg1->fresh()->status);
        Queue::assertPushed(DispatchLegTelemetryJob::class, fn (DispatchLegTelemetryJob $j): bool => $j->legId === $leg1->id && $j->totalSteps === 6);

        // Final step of Leg 1 stops at ARRIVED_HUB (Strict Manual Handover) without auto-starting Leg 2
        (new DispatchLegTelemetryJob($leg1->id, 6, 6))->handle();
        $this->assertSame(OpsShipmentLeg::STATUS_ARRIVED_HUB, $leg1->fresh()->status);
        $this->assertSame(OpsShipmentLeg::STATUS_ASSIGNED, $leg2->fresh()->status);

        // Destination operator confirms handover -> completes Leg 1 & releases Milestone 1, then dispatches Leg 2 (SEA = 10 steps)
        $legService = app(LegExecutionService::class);
        $legService->confirmHandover($leg1->fresh(), $idOn);
        $this->assertSame(OpsShipmentLeg::STATUS_COMPLETED, $leg1->fresh()->status);

        $escrow = AdmEscrowLedger::where('cargo_booking_id', $booking->id)->firstOrFail();
        $this->assertNotNull($escrow->milestone_1_released_at);

        $legService->dispatchLeg($leg2->fresh(), $idOn);
        $this->assertSame(OpsShipmentLeg::STATUS_IN_TRANSIT, $leg2->fresh()->status);
        $this->assertNotNull($escrow->fresh()->milestone_2_released_at);

        Queue::assertPushed(SendWhatsAppNotification::class, fn ($job): bool => $job->contextTag === 'leg_completion_report');
        Queue::assertPushed(DispatchLegTelemetryJob::class, fn (DispatchLegTelemetryJob $j): bool => $j->legId === $leg2->id && $j->totalSteps === 10);

        // Complete all remaining legs through Strict Manual Handover until final delivery
        foreach ($legs->skip(1) as $idx => $remainingLeg) {
            $freshLeg = $remainingLeg->fresh();
            if ($freshLeg->status === OpsShipmentLeg::STATUS_ASSIGNED) {
                $actor = $freshLeg->fromHub?->country_code === 'TH' ? $thOn : $idOn;
                $legService->dispatchLeg($freshLeg, $actor);
            }
            $mode = strtoupper((string) $freshLeg->transport_mode);
            $steps = (int) config("telemetry.mode_steps.{$mode}", 10);
            (new DispatchLegTelemetryJob($freshLeg->id, $steps, $steps))->handle();
            $handoverActor = $freshLeg->toHub?->country_code === 'TH' ? $thOn : $idOn;
            $legService->confirmHandover($freshLeg->fresh(), $handoverActor);
        }

        $this->assertSame(OpsCargoBooking::STATUS_DELIVERED, $booking->fresh()->cargo_status);
        $this->assertSame(AdmEscrowLedger::STATUS_FULLY_SETTLED, $escrow->fresh()->escrow_status);

        // Country Operator Dashboard shows Automated Leg Completion Reports for completed segments
        $this->actingAs($idOn->user, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->get('http://operator.fastcargo.local/country/dashboard')
            ->assertStatus(200)
            ->assertSee('Automated Leg Completion Reports')
            ->assertSee($booking->tracking_number);
    }

    public function test_same_hub_escrow_releases_all_milestones_and_epod_distributes_exact_78_percent_payouts(): void
    {
        $engine = app(RoutingEngineService::class);
        $escrowService = app(EscrowSettlementService::class);
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $jktOperator = User::where('email', 'operator@fastcargo.com')->firstOrFail();
        $jktProfile = $jktOperator->operatorProfile;

        $jkt = Port::findOrFail('IDJKT');
        $booking = OpsCargoBooking::create([
            'tracking_number' => 'RPN-SAMEHUB-78',
            'shipper_id' => $customer->id,
            'service_tier' => 'REGULAR',
            'origin_hub_id' => 'IDJKT',
            'destination_hub_id' => 'IDJKT',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 25,
            'total_volume_cbm' => 0.2,
            'declared_goods_value' => 3000000,
            'cargo_status' => 'BOOKED',
            'assigned_operator_id' => $jktProfile->id,
        ]);

        // Odd prime total amount to stress-test exact last-leg rounding adjustment (78% of 1,000,003 = 780,002.34)
        $invoice = AdmInvoice::create([
            'invoice_number' => 'INV-SAMEHUB-003',
            'user_id' => $customer->id,
            'cargo_booking_id' => $booking->id,
            'total_invoice_amount' => 1000003.00,
            'currency' => 'IDR',
            'due_date' => now()->addDays(3)->toDateString(),
            'payment_status' => AdmInvoice::STATUS_PAID_SETTLED,
            'paid_at' => now(),
        ]);

        $escrow = $escrowService->fundEscrowFromPaidInvoice($invoice);

        // Create 3 uneven legs so rounding error would happen without last-leg remainder adjustment
        $leg1 = OpsShipmentLeg::create([
            'cargo_booking_id' => $booking->id,
            'sequence_order' => 1,
            'leg_type' => OpsShipmentLeg::TYPE_FIRST_MILE,
            'from_hub_id' => 'IDJKT',
            'to_hub_id' => 'IDJKT',
            'transport_mode' => OpsShipmentLeg::MODE_TRUCK,
            'assigned_operator_id' => $jktProfile->id,
            'leg_fee_idr' => 333333.00,
            'status' => OpsShipmentLeg::STATUS_ARRIVED_HUB,
        ]);
        $leg2 = OpsShipmentLeg::create([
            'cargo_booking_id' => $booking->id,
            'sequence_order' => 2,
            'leg_type' => OpsShipmentLeg::TYPE_LAST_MILE,
            'from_hub_id' => 'IDJKT',
            'to_hub_id' => 'IDJKT',
            'transport_mode' => OpsShipmentLeg::MODE_TRUCK,
            'assigned_operator_id' => $jktProfile->id,
            'leg_fee_idr' => 666670.00,
            'status' => OpsShipmentLeg::STATUS_ASSIGNED,
        ]);

        // Complete Leg 1 -> releases Milestone 1 (30%)
        $this->actingAs($jktOperator, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://operator.fastcargo.local/legs/{$leg1->id}/handover")
            ->assertRedirect();

        $this->assertNotNull($escrow->fresh()->milestone_1_released_at);
        $this->assertNull($escrow->fresh()->milestone_2_released_at);

        // Dispatch Leg 2 (LAST_MILE on Same-Hub with NO ship SAILING leg!) -> MUST release Milestone 2 (40%)
        $this->actingAs($jktOperator, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://operator.fastcargo.local/legs/{$leg2->id}/dispatch")
            ->assertRedirect();

        $this->assertNotNull($escrow->fresh()->milestone_2_released_at);

        // Sign ePOD -> releases Milestone 3 (30%), settles escrow, and splits exact 78% across legs
        $this->actingAs($jktOperator, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://operator.fastcargo.local/epod/{$booking->id}", [
                'recipient_name' => 'Rina Kusuma',
                'recipient_phone' => '+6281299988877',
                'latitude' => -6.1200,
                'longitude' => 106.9000,
            ])
            ->assertRedirect();

        $escrow->refresh();
        $this->assertNotNull($escrow->milestone_3_released_at);
        $this->assertSame(AdmEscrowLedger::STATUS_FULLY_SETTLED, $escrow->escrow_status);

        $split = AdmRevenueSplit::where('cargo_booking_id', $booking->id)->firstOrFail();
        $payouts = AdmLegPayout::where('cargo_booking_id', $booking->id)->get();
        $this->assertCount(2, $payouts);
        $this->assertSame(
            round((float) $split->operator_share_amount, 2),
            round((float) $payouts->sum('payout_amount_idr'), 2)
        );
    }

    public function test_country_operator_sees_only_paid_cross_border_bookings_and_streams_live_telemetry(): void
    {
        Queue::fake();

        $engine = app(RoutingEngineService::class);
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $idOn = OpsOperatorProfile::with('user')->where('scope_level', OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR)->where('country_code', 'ID')->firstOrFail();
        $thOn = OpsOperatorProfile::with('user')->where('scope_level', OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR)->where('country_code', 'TH')->firstOrFail();

        $idmed = Port::findOrFail('IDMED');
        $thbkk = Port::findOrFail('THBKK');
        $plan = $engine->planRoute($idmed, $thbkk, 'REGULAR', 'GENERAL_CARGO', 80, 0.5);

        // Unpaid cross-border booking must stay invisible in every Country Operator view.
        $unpaidBooking = OpsCargoBooking::create([
            'tracking_number' => 'RPN-UNPAID-VIS01',
            'shipper_id' => $customer->id,
            'service_tier' => 'REGULAR',
            'origin_hub_id' => 'IDMED',
            'destination_hub_id' => 'THBKK',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 80,
            'total_volume_cbm' => 0.5,
            'declared_goods_value' => 5000000,
            'cargo_status' => OpsCargoBooking::STATUS_BOOKED,
            'assigned_operator_id' => $idOn->id,
        ]);
        $engine->persistLegsForBooking($unpaidBooking, $plan['legs']);
        AdmInvoice::create([
            'invoice_number' => 'INV-UNPAID-VIS01',
            'user_id' => $customer->id,
            'cargo_booking_id' => $unpaidBooking->id,
            'total_invoice_amount' => $plan['total_fee_idr'],
            'currency' => 'IDR',
            'due_date' => now()->addDays(3)->toDateString(),
            'payment_status' => AdmInvoice::STATUS_UNPAID,
        ]);

        // Paid cross-border booking appears in both ID (origin) & TH (destination) Country desks.
        $paidBooking = OpsCargoBooking::create([
            'tracking_number' => 'RPN-PAID-VIS02',
            'shipper_id' => $customer->id,
            'service_tier' => 'REGULAR',
            'origin_address' => 'Private Doorstep Medan 99',
            'origin_lat' => 3.5897,
            'origin_lng' => 98.6739,
            'origin_hub_id' => 'IDMED',
            'destination_address' => 'Bangkok Drop 88',
            'destination_lat' => 13.7111,
            'destination_lng' => 100.5888,
            'destination_hub_id' => 'THBKK',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 80,
            'total_volume_cbm' => 0.5,
            'declared_goods_value' => 8000000,
            'cargo_status' => OpsCargoBooking::STATUS_BOOKED,
            'assigned_operator_id' => $idOn->id,
        ]);
        $legs = $engine->persistLegsForBooking($paidBooking, $plan['legs']);
        $firstLeg = $legs->first();
        AdmInvoice::create([
            'invoice_number' => 'INV-PAID-VIS02',
            'user_id' => $customer->id,
            'cargo_booking_id' => $paidBooking->id,
            'total_invoice_amount' => $plan['total_fee_idr'],
            'currency' => 'IDR',
            'due_date' => now()->addDays(3)->toDateString(),
            'payment_status' => AdmInvoice::STATUS_PAID_SETTLED,
            'paid_at' => now(),
        ]);

        foreach (['/country/dashboard', '/country/bookings', '/country/fallback'] as $path) {
            $this->actingAs($idOn->user, 'operator')
                ->withSession(['operator_two_factor_verified' => true])
                ->get("http://operator.fastcargo.local{$path}")
                ->assertStatus(200)
                ->assertSee('RPN-PAID-VIS02')
                ->assertDontSee('RPN-UNPAID-VIS01');
        }

        // Destination Country Operator (TH) also sees the paid cross-border booking cleanly.
        $this->flushSession()->actingAs($thOn->user, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->get('http://operator.fastcargo.local/country/bookings')
            ->assertStatus(200)
            ->assertSee('RPN-PAID-VIS02')
            ->assertDontSee('RPN-UNPAID-VIS01');

        $this->actingAs($idOn->user, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->get("http://operator.fastcargo.local/country/bookings/{$unpaidBooking->id}")
            ->assertStatus(404);

        // Dispatch Leg #1 via Country Bookings route -> queues 6-step TRUCK job (7.5s) & streams cached live coordinates.
        $this->actingAs($idOn->user, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://operator.fastcargo.local/country/bookings/legs/{$firstLeg->id}/dispatch")
            ->assertRedirect();

        Queue::assertPushed(DispatchLegTelemetryJob::class, fn (DispatchLegTelemetryJob $j): bool => $j->legId === $firstLeg->id && $j->totalSteps === 6);

        (new DispatchLegTelemetryJob($firstLeg->id, 2, 6))->handle();

        // Operator & authenticated customer endpoints see exact mid-route step + TRUCK mode.
        $this->actingAs($idOn->user, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->getJson("http://operator.fastcargo.local/country/bookings/{$paidBooking->id}/live")
            ->assertStatus(200)
            ->assertJsonPath('live.step', 2)
            ->assertJsonPath('live.total_steps', 6)
            ->assertJsonPath('live.transport_mode', OpsShipmentLeg::MODE_TRUCK);

        $this->actingAs($customer, 'customer')
            ->withSession(['customer_two_factor_verified' => true])
            ->getJson("http://customer.fastcargo.local/tracking/{$paidBooking->id}/live")
            ->assertStatus(200)
            ->assertJsonPath('live.step', 2)
            ->assertJsonPath('live.transport_mode', OpsShipmentLeg::MODE_TRUCK);

        // Public tracking live endpoint masks FIRST_MILE residential coords strictly to hub coords.
        $publicLive = $this->getJson("http://fastcargo.local/track/{$paidBooking->tracking_number}/live");
        $publicLive->assertStatus(200)
            ->assertJsonPath('live.step', 2)
            ->assertJsonPath('live.transport_mode', OpsShipmentLeg::MODE_TRUCK);
        $this->assertEqualsWithDelta((float) $idmed->latitude, (float) $publicLive->json('live.latitude'), 0.001);

        // CockpitMap payload marks active cargo moving with TRUCK transport mode.
        $mapPayload = $this->actingAs($idOn->user, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->getJson('http://operator.fastcargo.local/country/maps/routes/data')
            ->assertStatus(200)
            ->json('layers.cargo.items');

        $paidPin = collect($mapPayload)->firstWhere('id', $paidBooking->id);
        $this->assertNotNull($paidPin);
        $this->assertTrue((bool) ($paidPin['is_moving'] ?? false));
        $this->assertSame(OpsShipmentLeg::MODE_TRUCK, $paidPin['transport_mode'] ?? null);
        $this->assertNull(collect($mapPayload)->firstWhere('id', $unpaidBooking->id));
    }

    public function test_unpaid_booking_and_invoice_auto_cancel_after_24_hours_without_whatsapp_spam(): void
    {
        Queue::fake();

        $customer = User::where('email', 'customer@example.com')->firstOrFail();

        $expiredBooking = OpsCargoBooking::create([
            'tracking_number' => 'RPN-EXP-25H',
            'shipper_id' => $customer->id,
            'service_tier' => 'REGULAR',
            'origin_hub_id' => 'IDJKT',
            'destination_hub_id' => 'SGSIN',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 50,
            'total_volume_cbm' => 0.3,
            'declared_goods_value' => 2500000,
            'cargo_status' => OpsCargoBooking::STATUS_BOOKED,
        ]);
        $expiredInvoice = AdmInvoice::create([
            'invoice_number' => 'INV-EXP-25H',
            'user_id' => $customer->id,
            'cargo_booking_id' => $expiredBooking->id,
            'total_invoice_amount' => 1200000,
            'currency' => 'IDR',
            'due_date' => now()->addDays(7)->toDateString(),
            'payment_status' => AdmInvoice::STATUS_UNPAID,
        ]);
        AdmInvoice::whereKey($expiredInvoice->id)->update(['created_at' => now()->subHours(25)]);
        $expiredTx = PaymentTransaction::create([
            'id' => Str::uuid()->toString(),
            'invoice_id' => $expiredInvoice->id,
            'payer_user_id' => $customer->id,
            'payment_gateway' => 'DIRECT_QRIS',
            'payment_channel' => 'QRIS',
            'transaction_ref' => 'QRIS-EXP-25H',
            'amount' => 1200001,
            'payment_status' => PaymentTransaction::STATUS_PENDING,
        ]);

        $freshBooking = OpsCargoBooking::create([
            'tracking_number' => 'RPN-FRESH-2H',
            'shipper_id' => $customer->id,
            'service_tier' => 'REGULAR',
            'origin_hub_id' => 'IDJKT',
            'destination_hub_id' => 'SGSIN',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 30,
            'total_volume_cbm' => 0.2,
            'declared_goods_value' => 1500000,
            'cargo_status' => OpsCargoBooking::STATUS_BOOKED,
        ]);
        $freshInvoice = AdmInvoice::create([
            'invoice_number' => 'INV-FRESH-2H',
            'user_id' => $customer->id,
            'cargo_booking_id' => $freshBooking->id,
            'total_invoice_amount' => 950000,
            'currency' => 'IDR',
            'due_date' => now()->addDays(7)->toDateString(),
            'payment_status' => AdmInvoice::STATUS_UNPAID,
        ]);
        AdmInvoice::whereKey($freshInvoice->id)->update(['created_at' => now()->subHours(2)]);

        Artisan::call('bookings:cancel-expired-unpaid');

        $this->assertSame(OpsCargoBooking::STATUS_CANCELLED, $expiredBooking->fresh()->cargo_status);
        $this->assertSame(AdmInvoice::STATUS_CANCELLED, $expiredInvoice->fresh()->payment_status);
        $this->assertSame(PaymentTransaction::STATUS_EXPIRED, $expiredTx->fresh()->payment_status);
        $this->assertTrue(
            OpsTrackingEvent::where('cargo_booking_id', $expiredBooking->id)
                ->where('current_status', OpsCargoBooking::STATUS_CANCELLED)
                ->exists()
        );

        // Fresh (< 24h) booking stays active awaiting payment.
        $this->assertSame(OpsCargoBooking::STATUS_BOOKED, $freshBooking->fresh()->cargo_status);
        $this->assertSame(AdmInvoice::STATUS_UNPAID, $freshInvoice->fresh()->payment_status);

        // No mass WhatsApp notifications on auto-cancel.
        Queue::assertNotPushed(SendWhatsAppNotification::class);

        // Late settlement on expired invoice must be rejected cleanly.
        $lateSettle = app(PayGPaymentGatewayService::class)->processSettlement($expiredTx->transaction_ref);
        $this->assertFalse($lateSettle['success']);
    }

    /**
     * Test incident creation guards against terminal bookings and Admin approval resumes transit (D03-02).
     */
    public function test_incident_filing_guards_and_admin_approval_transit_resumption(): void
    {
        Queue::fake();

        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();
        $operatorUser = User::where('username', 'pjh_id')->firstOrFail();
        $operatorProfile = $operatorUser->operatorProfile;

        $jkt = Port::findOrFail('IDJKT');
        $sin = Port::findOrFail('SGSIN');
        $plan = app(RoutingEngineService::class)->planRoute($jkt, $sin, 'REGULAR', 'GENERAL_CARGO', 100, 0.5);

        // 1. Create a DELIVERED booking
        $deliveredBooking = OpsCargoBooking::create([
            'tracking_number' => 'RPN-DELIV-TEST-01',
            'shipper_id' => $customer->id,
            'assigned_operator_id' => $operatorProfile->id,
            'service_tier' => 'REGULAR',
            'origin_hub_id' => 'IDJKT',
            'destination_hub_id' => 'SGSIN',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 100,
            'total_volume_cbm' => 0.5,
            'declared_goods_value' => 5000000,
            'cargo_status' => OpsCargoBooking::STATUS_DELIVERED,
        ]);

        // Filing incident on DELIVERED booking must be rejected
        $this->actingAs($operatorUser, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->from("http://operator.fastcargo.local/incidents/create/{$deliveredBooking->id}")
            ->post('http://operator.fastcargo.local/incidents', [
                'cargo_booking_id' => $deliveredBooking->id,
                'incident_type' => 'WEATHER_HOLD',
                'description' => 'Late monsoon delay',
            ])
            ->assertRedirect("http://operator.fastcargo.local/incidents/create/{$deliveredBooking->id}")
            ->assertSessionHasErrors(['cargo_booking_id']);

        // 2. Create an IN_TRANSIT booking with active legs
        $activeBooking = OpsCargoBooking::create([
            'tracking_number' => 'RPN-HOLD-RESUME-01',
            'shipper_id' => $customer->id,
            'assigned_operator_id' => $operatorProfile->id,
            'service_tier' => 'REGULAR',
            'origin_hub_id' => 'IDJKT',
            'destination_hub_id' => 'SGSIN',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 100,
            'total_volume_cbm' => 0.5,
            'declared_goods_value' => 5000000,
            'cargo_status' => OpsCargoBooking::STATUS_SAILING,
        ]);

        $invoice = AdmInvoice::create([
            'id' => (string) Str::uuid(),
            'cargo_booking_id' => $activeBooking->id,
            'user_id' => $customer->id,
            'invoice_number' => 'INV-TEST-HOLD-01',
            'total_invoice_amount' => 5600000,
            'currency' => 'IDR',
            'due_date' => now()->addDays(3)->toDateString(),
            'payment_status' => AdmInvoice::STATUS_PAID_SETTLED,
            'paid_at' => now(),
        ]);

        $escrow = AdmEscrowLedger::create([
            'id' => (string) Str::uuid(),
            'cargo_booking_id' => $activeBooking->id,
            'total_paid_amount' => 5000000,
            'milestone_1_pickup_amount' => 1500000,
            'milestone_2_sailing_amount' => 2000000,
            'milestone_3_delivered_amount' => 1500000,
            'escrow_status' => AdmEscrowLedger::STATUS_HELD_IN_ESCROW,
        ]);

        $leg1 = OpsShipmentLeg::create([
            'cargo_booking_id' => $activeBooking->id,
            'sequence_order' => 1,
            'leg_type' => OpsShipmentLeg::TYPE_FIRST_MILE,
            'transport_mode' => 'TRUCK',
            'from_hub_id' => 'IDJKT',
            'to_hub_id' => 'IDJKT',
            'status' => OpsShipmentLeg::STATUS_COMPLETED,
            'completed_at' => now()->subHours(1),
        ]);

        $leg2 = OpsShipmentLeg::create([
            'cargo_booking_id' => $activeBooking->id,
            'sequence_order' => 2,
            'leg_type' => OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL,
            'transport_mode' => 'SEA',
            'from_hub_id' => 'IDJKT',
            'to_hub_id' => 'SGSIN',
            'status' => OpsShipmentLeg::STATUS_IN_TRANSIT,
            'departed_at' => now()->subMinutes(30),
        ]);

        // 3. Operator files WEATHER_HOLD incident
        $this->actingAs($operatorUser, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://operator.fastcargo.local/incidents', [
                'cargo_booking_id' => $activeBooking->id,
                'incident_type' => 'WEATHER_HOLD',
                'description' => 'Severe tropical depression in Malacca Strait',
            ])
            ->assertRedirect();

        $activeBooking->refresh();
        $this->assertSame(OpsCargoBooking::STATUS_WEATHER_HOLD, $activeBooking->cargo_status);

        $incident = OpsIncidentEscalation::where('cargo_booking_id', $activeBooking->id)->firstOrFail();
        $this->assertSame('PENDING_REVIEW', $incident->approval_status);

        // 4. Admin approves incident -> triggers resumeHaltedBooking()
        $this->actingAs($admin, 'admin')
            ->withSession(['admin_two_factor_verified' => true])
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://admin.fastcargo.local/incidents/{$incident->id}/approve", [
                'admin_notes' => 'Weather cleared, resume sailing immediately.',
            ])
            ->assertRedirect();

        $incident->refresh();
        $activeBooking->refresh();

        $this->assertSame('APPROVED_BY_ADMIN', $incident->approval_status);
        $this->assertSame(OpsCargoBooking::STATUS_SAILING, $activeBooking->cargo_status);

        // Telemetry job must be re-queued for the in-transit linehaul leg
        Queue::assertPushed(DispatchLegTelemetryJob::class, function ($job) use ($leg2) {
            return $job->legId === $leg2->id && $job->step === 1;
        });

        $this->assertTrue(
            OpsTrackingEvent::where('cargo_booking_id', $activeBooking->id)
                ->where('current_status', OpsCargoBooking::STATUS_SAILING)
                ->where('event_name', 'like', '%Transit Resumed%')
                ->exists()
        );
    }
}
