<?php

namespace Tests\Feature;

use App\Modules\Shared\Models\User;
use Database\Seeders\AseanCountryOperatorSeeder;
use Database\Seeders\PortSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocaleSwitchingCoverageTest extends TestCase
{
    use RefreshDatabase;

    public function test_en_and_id_dictionaries_have_full_key_parity_and_clean_indonesian_json(): void
    {
        $enFiles = glob(lang_path('en/*.php')) ?: [];
        $this->assertNotEmpty($enFiles);

        foreach ($enFiles as $enFile) {
            $name = basename($enFile);
            $idFile = lang_path("id/{$name}");
            $this->assertFileExists($idFile, "Missing Indonesian lang file: {$name}");

            $enArr = require $enFile;
            $idArr = require $idFile;
            $enKeys = array_keys($this->flattenArray($enArr));
            $idKeys = array_keys($this->flattenArray($idArr));

            $this->assertSame([], array_values(array_diff($enKeys, $idKeys)), "Missing keys in lang/id/{$name}");
            $this->assertSame([], array_values(array_diff($idKeys, $enKeys)), "Extra keys in lang/id/{$name}");
        }

        $jsonPath = lang_path('id.json');
        $this->assertFileExists($jsonPath);
        $decoded = json_decode((string) file_get_contents($jsonPath), true);
        $this->assertIsArray($decoded);
        $this->assertGreaterThan(1500, count($decoded));

        foreach ($decoded as $key => $val) {
            $this->assertIsString($val, "Non-string value for {$key}");
            $this->assertNotSame('', trim($val), "Empty translation for {$key}");
            $this->assertStringNotContainsString("\u{2014}", $val, "Em dash found in Indonesian translation for {$key}");
        }
    }

    public function test_locale_switcher_renders_indonesian_across_landing_customer_operator_and_admin(): void
    {
        $this->seed(PortSeeder::class);
        $this->seed(UserSeeder::class);
        $this->seed(AseanCountryOperatorSeeder::class);

        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $countryOp = User::where('email', 'operator.id@fastcargo.com')->firstOrFail();
        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();

        // 1. Landing Portal
        $this->withSession(['locale' => 'id'])
            ->get('http://fastcargo.local/')
            ->assertStatus(200)
            ->assertSee('<html lang="id"', false)
            ->assertSee('Pusat Bantuan');

        // 2. Customer Portal (switch via POST /locale/id then inspect Overview, Bookings, Invoices, Profile)
        $this->actingAs($customer, 'customer')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://customer.fastcargo.local/locale/id')
            ->assertRedirect();

        $this->assertSame('id', $customer->fresh()->locale);

        $this->actingAs($customer->fresh(), 'customer')
            ->withSession(['locale' => 'id'])
            ->get('http://customer.fastcargo.local/')
            ->assertStatus(200)
            ->assertSee('<html lang="id"', false)
            ->assertSee('Pengiriman Baru')
            ->assertSee('Pemesanan Saya');

        $this->actingAs($customer->fresh(), 'customer')
            ->withSession(['locale' => 'id'])
            ->get('http://customer.fastcargo.local/bookings')
            ->assertStatus(200)
            ->assertSee('<html lang="id"', false);

        $this->actingAs($customer->fresh(), 'customer')
            ->withSession(['locale' => 'id'])
            ->get('http://customer.fastcargo.local/invoices')
            ->assertStatus(200)
            ->assertSee('<html lang="id"', false);

        $this->actingAs($customer->fresh(), 'customer')
            ->withSession(['locale' => 'id'])
            ->get('http://customer.fastcargo.local/profile')
            ->assertStatus(200)
            ->assertSee('<html lang="id"', false);

        // Switch Customer back to EN
        $this->actingAs($customer->fresh(), 'customer')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://customer.fastcargo.local/locale/en')
            ->assertRedirect();
        $this->assertSame('en', $customer->fresh()->locale);

        $this->actingAs($customer->fresh(), 'customer')
            ->withSession(['locale' => 'en'])
            ->get('http://customer.fastcargo.local/')
            ->assertStatus(200)
            ->assertSee('<html lang="en"', false)
            ->assertSee('New Shipment');

        // 3. Operator Portal (Unified Country Operator)
        $this->actingAs($countryOp, 'operator')
            ->withSession(['locale' => 'id'])
            ->get('http://operator.fastcargo.local/')
            ->assertStatus(200)
            ->assertSee('<html lang="id"', false)
            ->assertSee('Pendapatan &amp; Pencairan', false);

        $this->actingAs($countryOp, 'operator')
            ->withSession(['locale' => 'id'])
            ->get('http://operator.fastcargo.local/maps/hubs')
            ->assertStatus(200)
            ->assertSee('<html lang="id"', false);

        // 4. Admin Portal
        $this->actingAs($admin, 'admin')
            ->withSession(['locale' => 'id'])
            ->get('http://admin.fastcargo.local/dashboard')
            ->assertStatus(200)
            ->assertSee('<html lang="id"', false)
            ->assertSee('Kokpit Tata Kelola');

        $this->actingAs($admin, 'admin')
            ->withSession(['locale' => 'id'])
            ->get('http://admin.fastcargo.local/users')
            ->assertStatus(200)
            ->assertSee('<html lang="id"', false);
    }

    /**
     * @param  array<string, mixed>  $array
     * @return array<string, mixed>
     */
    private function flattenArray(array $array, string $prefix = ''): array
    {
        $flat = [];
        foreach ($array as $key => $value) {
            $full = $prefix === '' ? (string) $key : "{$prefix}.{$key}";
            if (is_array($value)) {
                $flat += $this->flattenArray($value, $full);
            } else {
                $flat[$full] = $value;
            }
        }

        return $flat;
    }
}
