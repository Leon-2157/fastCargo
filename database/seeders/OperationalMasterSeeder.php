<?php

namespace Database\Seeders;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\Route;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OperationalMasterSeeder extends Seeder
{
    public function run(): void
    {
        $adminUserId = '019445a1-0001-7000-8000-000000000001';
        $operatorUserId = '019445a1-0002-7000-8000-000000000002';
        $customerUserId = '019445a1-0003-7000-8000-000000000003';

        // 1. Seed Operator Profile for Head Operator
        $operatorProfileId = '019445a1-0002-7000-9000-000000000001';
        OpsOperatorProfile::updateOrCreate(
            ['id' => $operatorProfileId],
            [
                'user_id' => $operatorUserId,
                'employee_id' => 'OPS-JKT-001',
                'scope_level' => OpsOperatorProfile::SCOPE_HUB_OPERATOR,
                'country_code' => 'ID',
                'assigned_hub_id' => 'IDJKT',
                'role_tier' => 'OPERATOR_INTERNATIONAL',
                'kpi_rating' => 4.95,
                'is_on_duty' => true,
            ]
        );

        // 2. Ensure Reference Data (HS codes, Exchange rates, Base routes)
        $this->call(ReferenceDataSeeder::class);

        // 3. Seed Demo Bookings for Immediate UI Richness
        $jktSinRouteId = Route::where('origin_port_id', 'IDJKT')->where('destination_port_id', 'SGSIN')->value('id');

        if ($jktSinRouteId) {
            // Demo Booking 1: RPN-20261106-001 (In Transit / Sailing)
            $booking1Id = '019445a1-0010-7000-9000-000000000001';
            $booking1 = OpsCargoBooking::updateOrCreate(
                ['id' => $booking1Id],
                [
                    'tracking_number' => 'RPN-20261106-001',
                    'shipper_id' => $customerUserId,
                    'route_id' => $jktSinRouteId,
                    'hs_code' => '8471.30',
                    'booking_type' => 'RETAIL_LCL',
                    'cargo_type' => 'GENERAL_CARGO',
                    'total_weight_kg' => 4500.00,
                    'total_volume_cbm' => 18.50,
                    'declared_goods_value' => 850000000.00,
                    'currency' => 'IDR',
                    'cargo_status' => 'SAILING',
                    'customs_channel' => 'GREEN_CHANNEL',
                    'assigned_operator_id' => $operatorProfileId,
                ]
            );

            // Item for Booking 1
            DB::table('ops_cargo_items')->updateOrInsert(
                ['cargo_booking_id' => $booking1Id, 'item_name' => 'High-Precision Microcontroller Units (Palletized)'],
                [
                    'hs_code' => '8471.30',
                    'package_type' => 'PALLET',
                    'quantity' => 12,
                    'weight_kg' => 4500.00,
                    'length_cm' => 120.00,
                    'width_cm' => 100.00,
                    'height_cm' => 150.00,
                    'volume_cbm' => 18.50,
                    'is_dangerous_good' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );

            // Tracking Events for Booking 1
            $events1 = [
                ['event_name' => 'Booking Confirmed & Export Clearance Registered', 'current_status' => 'BOOKED', 'latitude' => -6.1050, 'longitude' => 106.8847, 'minutes_ago' => 2880],
                ['event_name' => 'Gate-In Tanjung Priok International Terminal (CY-04)', 'current_status' => 'GATE_IN', 'latitude' => -6.1050, 'longitude' => 106.8847, 'minutes_ago' => 1440],
                ['event_name' => 'Customs Green Channel Verified & Seal Affixed', 'current_status' => 'CUSTOMS_INSPECTION', 'latitude' => -6.1050, 'longitude' => 106.8847, 'minutes_ago' => 720],
                ['event_name' => 'Loaded aboard MV Nusantara Express Voy 408E - Sailing to Singapore', 'current_status' => 'SAILING', 'latitude' => -3.2000, 'longitude' => 105.8000, 'minutes_ago' => 120],
            ];

            foreach ($events1 as $ev) {
                DB::table('ops_tracking_events')->updateOrInsert(
                    ['cargo_booking_id' => $booking1Id, 'event_name' => $ev['event_name']],
                    [
                        'current_status' => $ev['current_status'],
                        'latitude' => $ev['latitude'],
                        'longitude' => $ev['longitude'],
                        'operator_id' => $operatorProfileId,
                        'event_timestamp' => now()->subMinutes($ev['minutes_ago']),
                        'created_at' => now()->subMinutes($ev['minutes_ago']),
                    ]
                );
            }

            // Manifest for Booking 1
            $manifestId = '019445a1-0020-7000-9000-000000000001';
            OpsManifest::updateOrCreate(
                ['id' => $manifestId],
                [
                    'manifest_number' => 'MMK-JKT-SIN-20261106',
                    'origin_port_id' => 'IDJKT',
                    'destination_port_id' => 'SGSIN',
                    'vessel_or_vehicle_name' => 'MV Nusantara Express',
                    'voyage_number' => 'VOY-408E',
                    'departure_eta' => now()->subHours(2),
                    'arrival_eta' => now()->addHours(46),
                    'status' => 'SAILING',
                ]
            );

            // Manifest Item
            DB::table('ops_manifest_items')->updateOrInsert(
                ['manifest_id' => $manifestId, 'cargo_booking_id' => $booking1Id],
                [
                    'container_serial_number' => 'FCGU-892104-7',
                    'container_type' => 'DRY_40FT',
                    'seal_number' => 'ID-JKT-SEAL-99812',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );

            // Invoice for Booking 1
            $invoice1Id = '019445a1-0030-7000-9000-000000000001';
            DB::table('adm_invoices')->updateOrInsert(
                ['id' => $invoice1Id],
                [
                    'invoice_number' => 'INV-B2B-20261106-001',
                    'user_id' => $customerUserId,
                    'cargo_booking_id' => $booking1Id,
                    'total_invoice_amount' => 14500000.00,
                    'currency' => 'IDR',
                    'exchange_rate_locked' => 1.0000,
                    'due_date' => now()->addDays(14)->toDateString(),
                    'payment_status' => 'PAID_SETTLED',
                    'paid_at' => now()->subDays(1),
                    'created_at' => now()->subDays(2),
                    'updated_at' => now()->subDays(1),
                ]
            );

            // Payment Transaction for Booking 1
            DB::table('payment_transactions')->updateOrInsert(
                ['id' => '019445a1-0040-7000-9000-000000000001'],
                [
                    'invoice_id' => $invoice1Id,
                    'payer_user_id' => $customerUserId,
                    'payment_gateway' => 'SGPAY',
                    'payment_channel' => 'QRIS',
                    'transaction_ref' => 'SGPAY-TX-992819028',
                    'amount' => 14500000.00,
                    'payment_status' => 'SETTLEMENT',
                    'paid_at' => now()->subDays(1),
                    'created_at' => now()->subDays(1),
                    'updated_at' => now()->subDays(1),
                ]
            );

            // Demo Booking 2: RPN-20261110-002 (Retail LCL - Booked / Pending Manifest)
            $booking2Id = '019445a1-0010-7000-9000-000000000002';
            OpsCargoBooking::updateOrCreate(
                ['id' => $booking2Id],
                [
                    'tracking_number' => 'RPN-20261110-002',
                    'shipper_id' => $customerUserId,
                    'route_id' => $jktSinRouteId,
                    'hs_code' => '0901.11',
                    'booking_type' => 'RETAIL_LCL',
                    'cargo_type' => 'GENERAL_CARGO',
                    'total_weight_kg' => 650.00,
                    'total_volume_cbm' => 2.40,
                    'declared_goods_value' => 85000000.00,
                    'currency' => 'IDR',
                    'cargo_status' => 'BOOKED',
                    'customs_channel' => 'GREEN_CHANNEL',
                    'assigned_operator_id' => $operatorProfileId,
                ]
            );

            DB::table('ops_cargo_items')->updateOrInsert(
                ['cargo_booking_id' => $booking2Id, 'item_name' => 'Specialty Arabica Gayo Green Coffee Beans (Jute Bags)'],
                [
                    'hs_code' => '0901.11',
                    'package_type' => 'BUNDLE',
                    'quantity' => 10,
                    'weight_kg' => 650.00,
                    'length_cm' => 80.00,
                    'width_cm' => 60.00,
                    'height_cm' => 50.00,
                    'volume_cbm' => 2.40,
                    'is_dangerous_good' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );

            DB::table('ops_tracking_events')->updateOrInsert(
                ['cargo_booking_id' => $booking2Id, 'event_name' => 'Order Placed & Awaiting Consignment Drop-off'],
                [
                    'current_status' => 'BOOKED',
                    'latitude' => -6.1050,
                    'longitude' => 106.8847,
                    'operator_id' => $operatorProfileId,
                    'event_timestamp' => now()->subHours(5),
                    'created_at' => now()->subHours(5),
                ]
            );

            DB::table('adm_invoices')->updateOrInsert(
                ['id' => '019445a1-0030-7000-9000-000000000002'],
                [
                    'invoice_number' => 'INV-LCL-20261110-002',
                    'user_id' => $customerUserId,
                    'cargo_booking_id' => $booking2Id,
                    'total_invoice_amount' => 3650000.00,
                    'currency' => 'IDR',
                    'exchange_rate_locked' => 1.0000,
                    'due_date' => now()->addDays(7)->toDateString(),
                    'payment_status' => 'UNPAID',
                    'paid_at' => null,
                    'created_at' => now()->subHours(5),
                    'updated_at' => now()->subHours(5),
                ]
            );
        }
    }
}
