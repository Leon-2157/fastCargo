<?php

namespace Tests\Feature;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\Route;
use App\Modules\Shared\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class CorporateRemovalMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_corporate_and_kyc_tables_and_columns_are_removed_and_invoice_uses_user_id(): void
    {
        $this->assertFalse(Schema::hasTable('companies'));
        $this->assertFalse(Schema::hasTable('adm_corporate_credits'));
        $this->assertFalse(Schema::hasColumn('ops_cargo_bookings', 'company_id'));
        $this->assertFalse(Schema::hasColumn('adm_invoices', 'company_id'));
        $this->assertFalse(Schema::hasColumn('users', 'kyc_aml_status'));
        $this->assertFalse(Schema::hasColumn('users', 'business_type'));
        $this->assertTrue(Schema::hasColumn('adm_invoices', 'user_id'));
    }

    public function test_removed_corporate_and_kyc_routes_return_404(): void
    {
        $this->seed();

        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();
        $customer = User::where('email', 'customer@example.com')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_two_factor_verified' => true])
            ->get('http://admin.fastcargo.local/kyc')
            ->assertStatus(404);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_two_factor_verified' => true])
            ->get('http://admin.fastcargo.local/credits')
            ->assertStatus(404);

        $this->actingAs($customer, 'customer')
            ->withSession(['customer_two_factor_verified' => true])
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://customer.fastcargo.local/profile/upgrade-corporate', [
                'company_name' => 'Legacy Corp',
            ])
            ->assertStatus(404);
    }

    public function test_customer_invoice_show_and_pdf_render_real_shipper_without_nib_npwp_placeholders(): void
    {
        $this->seed();

        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $invoice = AdmInvoice::where('user_id', $customer->id)->firstOrFail();

        $response = $this->actingAs($customer, 'customer')
            ->withSession(['customer_two_factor_verified' => true])
            ->get("http://customer.fastcargo.local/invoices/{$invoice->id}");

        $response->assertStatus(200)
            ->assertSee($customer->name)
            ->assertSee($customer->email)
            ->assertDontSee('01.234.567.8-012.000')
            ->assertDontSee('1234567890123')
            ->assertDontSee('NPWP:')
            ->assertDontSee('NIB:');

        $pdfHtml = view('customer.invoices.pdf', [
            'invoice' => $invoice->load(['user.addresses', 'booking.shipper', 'booking.route', 'booking.items']),
        ])->render();

        $this->assertStringContainsString($customer->name, $pdfHtml);
        $this->assertStringNotContainsString('01.234.567.8-012.000', $pdfHtml);
        $this->assertStringNotContainsString('1234567890123', $pdfHtml);
        $this->assertStringNotContainsString('NPWP:', $pdfHtml);
        $this->assertStringNotContainsString('NIB:', $pdfHtml);
    }

    public function test_destructive_migration_backfills_invoice_user_id_and_converts_legacy_types(): void
    {
        $migration = require database_path('migrations/2026_01_03_000001_remove_corporate_kyc_and_company_tables.php');

        $migration->down();

        $this->assertTrue(Schema::hasTable('companies'));
        $this->assertTrue(Schema::hasTable('adm_corporate_credits'));
        $this->assertTrue(Schema::hasColumn('adm_invoices', 'company_id'));

        $origin = Port::firstOrCreate(
            ['id' => 'IDJKT'],
            ['name' => 'Tanjung Priok', 'city' => 'Jakarta', 'country_code' => 'ID', 'port_type' => 'SEAPORT', 'latitude' => -6.10, 'longitude' => 106.88]
        );
        $dest = Port::firstOrCreate(
            ['id' => 'SGSIN'],
            ['name' => 'Singapore PSA', 'city' => 'Singapore', 'country_code' => 'SG', 'port_type' => 'SEAPORT', 'latitude' => 1.26, 'longitude' => 103.82]
        );
        $route = Route::create([
            'id' => Str::uuid()->toString(),
            'origin_port_id' => $origin->id,
            'destination_port_id' => $dest->id,
            'transport_mode' => 'SEA',
            'transit_days' => 2,
            'base_rate_idr' => 4500000,
            'is_active' => true,
        ]);

        $corpUserId = Str::uuid()->toString();
        DB::table('users')->insert([
            'id' => $corpUserId,
            'name' => 'Legacy Corp User',
            'email' => 'legacy.corp@example.test',
            'password' => Hash::make('password'),
            'user_type' => 'CORPORATE_USER',
            'status' => 'ACTIVE',
            'kyc_aml_status' => 'VERIFIED',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $corpCustId = Str::uuid()->toString();
        DB::table('users')->insert([
            'id' => $corpCustId,
            'name' => 'Legacy Corp Customer',
            'email' => 'legacy.cust@example.test',
            'password' => Hash::make('password'),
            'user_type' => 'CORPORATE_CUSTOMER',
            'status' => 'ACTIVE',
            'kyc_aml_status' => 'PENDING',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $companyId = Str::uuid()->toString();
        DB::table('companies')->insert([
            'id' => $companyId,
            'user_id' => $corpUserId,
            'company_name' => 'Legacy Logistics Ltd',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $fclBookingId = Str::uuid()->toString();
        DB::table('ops_cargo_bookings')->insert([
            'id' => $fclBookingId,
            'tracking_number' => 'RPN-LEG-001',
            'shipper_id' => $corpUserId,
            'company_id' => $companyId,
            'route_id' => $route->id,
            'booking_type' => 'CORPORATE_FCL',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 500,
            'total_volume_cbm' => 5,
            'declared_goods_value' => 10000000,
            'currency' => 'IDR',
            'cargo_status' => 'BOOKED',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $charterBookingId = Str::uuid()->toString();
        DB::table('ops_cargo_bookings')->insert([
            'id' => $charterBookingId,
            'tracking_number' => 'RPN-LEG-002',
            'shipper_id' => $corpCustId,
            'company_id' => null,
            'route_id' => $route->id,
            'booking_type' => 'CHARTER_TRUCK',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 300,
            'total_volume_cbm' => 2,
            'declared_goods_value' => 5000000,
            'currency' => 'IDR',
            'cargo_status' => 'BOOKED',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $invViaCompanyId = Str::uuid()->toString();
        DB::table('adm_invoices')->insert([
            'id' => $invViaCompanyId,
            'invoice_number' => 'INV-LEG-001',
            'company_id' => $companyId,
            'cargo_booking_id' => $fclBookingId,
            'total_invoice_amount' => 4500000,
            'currency' => 'IDR',
            'due_date' => now()->addDays(7)->toDateString(),
            'payment_status' => 'UNPAID',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $invViaBookingId = Str::uuid()->toString();
        DB::table('adm_invoices')->insert([
            'id' => $invViaBookingId,
            'invoice_number' => 'INV-LEG-002',
            'company_id' => null,
            'cargo_booking_id' => $charterBookingId,
            'total_invoice_amount' => 2500000,
            'currency' => 'IDR',
            'due_date' => now()->addDays(7)->toDateString(),
            'payment_status' => 'UNPAID',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration->up();

        $this->assertFalse(Schema::hasTable('companies'));
        $this->assertFalse(Schema::hasTable('adm_corporate_credits'));
        $this->assertSame('RETAIL_CUSTOMER', DB::table('users')->where('id', $corpUserId)->value('user_type'));
        $this->assertSame('RETAIL_CUSTOMER', DB::table('users')->where('id', $corpCustId)->value('user_type'));
        $this->assertSame('RETAIL_LCL', DB::table('ops_cargo_bookings')->where('id', $fclBookingId)->value('booking_type'));
        $this->assertSame('RETAIL_LCL', DB::table('ops_cargo_bookings')->where('id', $charterBookingId)->value('booking_type'));
        $this->assertSame($corpUserId, DB::table('adm_invoices')->where('id', $invViaCompanyId)->value('user_id'));
        $this->assertSame($corpCustId, DB::table('adm_invoices')->where('id', $invViaBookingId)->value('user_id'));

        // Clean up committed rows caused by MySQL DDL implicit commit in migration verification.
        DB::table('adm_invoices')->whereIn('id', [$invViaCompanyId, $invViaBookingId])->delete();
        DB::table('ops_cargo_bookings')->whereIn('id', [$fclBookingId, $charterBookingId])->delete();
        DB::table('routes')->where('id', $route->id)->delete();
        DB::table('users')->whereIn('id', [$corpUserId, $corpCustId])->delete();
    }
}
