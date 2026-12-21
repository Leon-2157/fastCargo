<?php

namespace Tests\Feature;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\Route;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\PayGPaymentGatewayService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

trait CreatesDirectQrisWebhookFixtures
{
    private User $admin;

    private User $customer;

    private Route $route;

    private function createDirectQrisFixtures(): void
    {
        $this->admin = User::create([
            'id' => Str::uuid()->toString(),
            'name' => 'Finance Admin',
            'username' => 'finadmin_'.Str::random(5),
            'email' => 'finadmin_'.Str::random(5).'@fastcargo.test',
            'password' => Hash::make('AdminPass123!'),
            'user_type' => 'ADMIN_USER',
            'status' => 'ACTIVE',
        ]);

        $this->customer = User::create([
            'id' => Str::uuid()->toString(),
            'name' => 'PT Pelayaran Test',
            'username' => 'cust_'.Str::random(5),
            'email' => 'cust_'.Str::random(5).'@fastcargo.test',
            'password' => Hash::make('Secret123!'),
            'user_type' => 'RETAIL_CUSTOMER',
            'status' => 'ACTIVE',
            'phone' => '628111222333',
            'email_verified_at' => now(),
        ]);

        $origin = Port::firstOrCreate(
            ['id' => 'IDTPP'],
            ['name' => 'Tanjung Priok', 'city' => 'Jakarta', 'country_code' => 'ID', 'port_type' => 'SEA', 'latitude' => -6.10, 'longitude' => 106.88]
        );
        $dest = Port::firstOrCreate(
            ['id' => 'SGSIN'],
            ['name' => 'PSA Singapore', 'city' => 'Singapore', 'country_code' => 'SG', 'port_type' => 'SEA', 'latitude' => 1.26, 'longitude' => 103.82]
        );

        $this->route = Route::firstOrCreate(
            ['origin_port_id' => $origin->id, 'destination_port_id' => $dest->id],
            ['id' => Str::uuid()->toString(), 'transport_mode' => 'SEA', 'transit_time_days' => 2, 'base_rate' => 150000]
        );
    }

    private function createUnpaidInvoice(float $amount = 150000, ?User $owner = null): AdmInvoice
    {
        $resolvedUser = $owner ?? $this->customer;

        $booking = OpsCargoBooking::create([
            'id' => Str::uuid()->toString(),
            'tracking_number' => 'FC-'.strtoupper(Str::random(8)),
            'shipper_id' => $resolvedUser->id,
            'route_id' => $this->route->id,
            'booking_type' => 'RETAIL_LCL',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 100,
            'total_volume_cbm' => 1,
            'declared_goods_value' => $amount,
            'currency' => 'IDR',
            'cargo_status' => 'BOOKED',
        ]);

        return AdmInvoice::create([
            'id' => Str::uuid()->toString(),
            'invoice_number' => 'INV-QR-'.strtoupper(Str::random(6)),
            'user_id' => $resolvedUser->id,
            'cargo_booking_id' => $booking->id,
            'total_invoice_amount' => $amount,
            'currency' => 'IDR',
            'payment_status' => AdmInvoice::STATUS_UNPAID,
            'due_date' => now()->addDays(7),
        ]);
    }

    private function merchantPayload(int $amount): array
    {
        return ['qr_string' => app(PayGPaymentGatewayService::class)->injectDynamicAmountIntoStaticQris(self::VALID_GOPAY_STATIC_QRIS, $amount)];
    }
}
