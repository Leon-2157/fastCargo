<?php

namespace Database\Seeders;

use App\Modules\Shared\Models\ComplianceRule;
use App\Modules\Shared\Models\CountryTaxProfile;
use Illuminate\Database\Seeder;

class Stage5CustomsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['explosive', 'bahan peledak', 'narcotics', 'narkotika'] as $keyword) {
            ComplianceRule::updateOrCreate(
                ['keyword' => $keyword, 'transport_mode' => 'ALL', 'country_code' => null],
                ['action' => 'BLOCK', 'reason' => 'Explosives and narcotics are prohibited for FastCargo carriage.'],
            );
        }

        foreach (['lithium', 'litium'] as $keyword) {
            ComplianceRule::updateOrCreate(
                ['keyword' => $keyword, 'transport_mode' => 'AIR', 'country_code' => null],
                ['action' => 'WARN_REQUIRE_DOC', 'required_doc_type' => 'MSDS', 'reason' => 'Air carriage of lithium batteries requires an MSDS.'],
            );
        }

        foreach ([
            'ID' => [11, 7.5], 'SG' => [9, 0], 'MY' => [10, 5], 'TH' => [7, 5],
            'VN' => [10, 5], 'PH' => [12, 5], 'MM' => [5, 5], 'KH' => [10, 7],
            'LA' => [10, 8], 'BN' => [0, 0],
        ] as $country => [$tax, $duty]) {
            $existing = CountryTaxProfile::find($country);
            CountryTaxProfile::updateOrCreate(['country_code' => $country], $existing ? [] : [
                'vat_gst_rate_pct' => $tax,
                'default_duty_rate_pct' => $duty,
                'de_minimis_usd' => 0,
                'atiga_preferential_duty_pct' => 0,
                'notes' => 'Planning assumptions. Confirm the product tariff, import taxes, and applicable thresholds with the destination customs authority.',
            ]);
        }
    }
}
