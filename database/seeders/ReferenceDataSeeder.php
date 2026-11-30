<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Seed Comprehensive ASEAN HS Codes (General, Reefer, Dangerous Goods)
        $hsCodes = [
            // General Cargo
            ['code' => '8471.30', 'description' => 'Portable automatic data processing machines (Laptops, Tablets)', 'category' => 'Electronics', 'is_dangerous' => false],
            ['code' => '8517.13', 'description' => 'Smartphones and other telecommunication apparatus', 'category' => 'Telecommunications', 'is_dangerous' => false],
            ['code' => '0901.11', 'description' => 'Coffee, not roasted, not decaffeinated (Arabica & Robusta Beans)', 'category' => 'Agriculture', 'is_dangerous' => false],
            ['code' => '6109.10', 'description' => 'T-shirts, singlets and other vests, knitted or crocheted, of cotton', 'category' => 'Textiles & Apparel', 'is_dangerous' => false],
            ['code' => '8708.29', 'description' => 'Parts and accessories of the motor vehicles (Automotive components)', 'category' => 'Automotive', 'is_dangerous' => false],
            ['code' => '3923.10', 'description' => 'Boxes, cases, crates and similar articles of plastics', 'category' => 'Plastics & Packaging', 'is_dangerous' => false],
            ['code' => '9403.60', 'description' => 'Other wooden furniture for offices and residences', 'category' => 'Furniture & Woodcraft', 'is_dangerous' => false],
            ['code' => '6403.99', 'description' => 'Footwear with outer soles of rubber, plastics, leather', 'category' => 'Footwear', 'is_dangerous' => false],
            ['code' => '8431.49', 'description' => 'Parts for boring, earthmoving and construction machinery', 'category' => 'Heavy Machinery', 'is_dangerous' => false],

            // Reefer & Perishables
            ['code' => '0306.17', 'description' => 'Frozen cold-water shrimps and prawns (Reefer cargo)', 'category' => 'Fishery & Seafood (Reefer)', 'is_dangerous' => false],
            ['code' => '0302.14', 'description' => 'Fresh or chilled Atlantic salmon (Cold-chain required)', 'category' => 'Fishery & Seafood (Reefer)', 'is_dangerous' => false],
            ['code' => '0804.50', 'description' => 'Fresh or chilled mangoes, guavas, and mangosteens', 'category' => 'Fresh Produce (Reefer)', 'is_dangerous' => false],
            ['code' => '0709.60', 'description' => 'Fresh or chilled fruits of genus Capsicum / bell peppers', 'category' => 'Fresh Produce (Reefer)', 'is_dangerous' => false],
            ['code' => '0406.90', 'description' => 'Cheeses and dairy products (Temperature controlled)', 'category' => 'Dairy (Reefer)', 'is_dangerous' => false],

            // Dangerous Goods
            ['code' => '2905.11', 'description' => 'Methanol (methyl alcohol) - Industrial chemical flammable', 'category' => 'Chemicals (Hazardous)', 'is_dangerous' => true],
            ['code' => '8507.60', 'description' => 'Lithium-ion accumulators and battery cells (Class 9 Hazmat)', 'category' => 'Energy (Hazardous)', 'is_dangerous' => true],
            ['code' => '3208.10', 'description' => 'Paints and varnishes based on synthetic polymers (Flammable)', 'category' => 'Chemicals (Hazardous)', 'is_dangerous' => true],
            ['code' => '3808.91', 'description' => 'Insecticides and concentrated agricultural chemicals (Toxic)', 'category' => 'Agrochemicals (Hazardous)', 'is_dangerous' => true],
        ];

        foreach ($hsCodes as $item) {
            DB::table('hs_codes')->updateOrInsert(['code' => $item['code']], $item);
        }

        // 2. Seed Exchange Rates (preserve legacy currency_pair + universal currency_code)
        $rates = [
            ['currency_code' => 'IDR', 'currency_pair' => 'IDR_IDR', 'rate' => 1.0000, 'rate_to_idr' => 1.000000, 'source' => 'base', 'expires_at' => now()->addYears(10)],
            ['currency_code' => 'USD', 'currency_pair' => 'IDR_USD', 'rate' => 0.000063, 'rate_to_idr' => 15900.000000, 'source' => 'seed', 'expires_at' => now()->addDays(30)],
            ['currency_code' => 'SGD', 'currency_pair' => 'IDR_SGD', 'rate' => 0.000085, 'rate_to_idr' => 11850.000000, 'source' => 'seed', 'expires_at' => now()->addDays(30)],
            ['currency_code' => 'MYR', 'currency_pair' => 'IDR_MYR', 'rate' => 0.000280, 'rate_to_idr' => 3600.000000, 'source' => 'seed', 'expires_at' => now()->addDays(30)],
            ['currency_code' => 'THB', 'currency_pair' => 'IDR_THB', 'rate' => 0.002200, 'rate_to_idr' => 465.000000, 'source' => 'seed', 'expires_at' => now()->addDays(30)],
        ];

        foreach ($rates as $r) {
            DB::table('exchange_rates')->updateOrInsert(
                ['currency_pair' => $r['currency_pair']],
                array_merge($r, ['synced_at' => now(), 'updated_at' => now(), 'created_at' => now()])
            );
        }

        // 3. Seed ASEAN & Domestic Base Routes
        $routesData = [
            // Sea Routes
            ['origin_port_id' => 'IDJKT', 'destination_port_id' => 'SGSIN', 'transport_mode' => 'SEA', 'transit_days' => 2, 'base_rate_idr' => 4500000],
            ['origin_port_id' => 'SGSIN', 'destination_port_id' => 'IDJKT', 'transport_mode' => 'SEA', 'transit_days' => 2, 'base_rate_idr' => 4800000],
            ['origin_port_id' => 'IDJKT', 'destination_port_id' => 'IDSUB', 'transport_mode' => 'SEA', 'transit_days' => 2, 'base_rate_idr' => 2200000],
            ['origin_port_id' => 'IDSUB', 'destination_port_id' => 'IDJKT', 'transport_mode' => 'SEA', 'transit_days' => 2, 'base_rate_idr' => 2200000],
            ['origin_port_id' => 'IDJKT', 'destination_port_id' => 'MYPKG', 'transport_mode' => 'SEA', 'transit_days' => 3, 'base_rate_idr' => 5200000],
            ['origin_port_id' => 'MYPKG', 'destination_port_id' => 'SGSIN', 'transport_mode' => 'SEA', 'transit_days' => 1, 'base_rate_idr' => 3100000],
            ['origin_port_id' => 'SGSIN', 'destination_port_id' => 'THBKK', 'transport_mode' => 'SEA', 'transit_days' => 4, 'base_rate_idr' => 6000000],
            ['origin_port_id' => 'SGSIN', 'destination_port_id' => 'VNSGN', 'transport_mode' => 'SEA', 'transit_days' => 3, 'base_rate_idr' => 5500000],
            ['origin_port_id' => 'SGSIN', 'destination_port_id' => 'PHMNL', 'transport_mode' => 'SEA', 'transit_days' => 5, 'base_rate_idr' => 7200000],
            ['origin_port_id' => 'IDBTM', 'destination_port_id' => 'SGSIN', 'transport_mode' => 'SEA', 'transit_days' => 1, 'base_rate_idr' => 1800000],
            ['origin_port_id' => 'IDJKT', 'destination_port_id' => 'IDMAK', 'transport_mode' => 'SEA', 'transit_days' => 4, 'base_rate_idr' => 3800000],
            ['origin_port_id' => 'IDJKT', 'destination_port_id' => 'IDMED', 'transport_mode' => 'SEA', 'transit_days' => 3, 'base_rate_idr' => 3500000],

            // Air Routes
            ['origin_port_id' => 'APCGK', 'destination_port_id' => 'APSIN', 'transport_mode' => 'AIR', 'transit_days' => 1, 'base_rate_idr' => 8500000],
            ['origin_port_id' => 'APSIN', 'destination_port_id' => 'APCGK', 'transport_mode' => 'AIR', 'transit_days' => 1, 'base_rate_idr' => 8900000],
            ['origin_port_id' => 'APCGK', 'destination_port_id' => 'APKUL', 'transport_mode' => 'AIR', 'transit_days' => 1, 'base_rate_idr' => 7800000],
            ['origin_port_id' => 'APCGK', 'destination_port_id' => 'APBKK', 'transport_mode' => 'AIR', 'transit_days' => 1, 'base_rate_idr' => 9200000],
            ['origin_port_id' => 'APSIN', 'destination_port_id' => 'APSGN', 'transport_mode' => 'AIR', 'transit_days' => 1, 'base_rate_idr' => 8000000],
            ['origin_port_id' => 'APCGK', 'destination_port_id' => 'APSUB', 'transport_mode' => 'AIR', 'transit_days' => 1, 'base_rate_idr' => 3500000],
            ['origin_port_id' => 'APCGK', 'destination_port_id' => 'APDPS', 'transport_mode' => 'AIR', 'transit_days' => 1, 'base_rate_idr' => 4100000],
            ['origin_port_id' => 'APCGK', 'destination_port_id' => 'APUPG', 'transport_mode' => 'AIR', 'transit_days' => 1, 'base_rate_idr' => 4800000],
            ['origin_port_id' => 'APCGK', 'destination_port_id' => 'APBPN', 'transport_mode' => 'AIR', 'transit_days' => 1, 'base_rate_idr' => 4500000],
            ['origin_port_id' => 'APCGK', 'destination_port_id' => 'APPNK', 'transport_mode' => 'AIR', 'transit_days' => 1, 'base_rate_idr' => 3900000],
            ['origin_port_id' => 'APCGK', 'destination_port_id' => 'APBDJ', 'transport_mode' => 'AIR', 'transit_days' => 1, 'base_rate_idr' => 4200000],
            ['origin_port_id' => 'APCGK', 'destination_port_id' => 'APDJJ', 'transport_mode' => 'AIR', 'transit_days' => 2, 'base_rate_idr' => 7500000],
            ['origin_port_id' => 'APCGK', 'destination_port_id' => 'APSOQ', 'transport_mode' => 'AIR', 'transit_days' => 2, 'base_rate_idr' => 6900000],
            ['origin_port_id' => 'APCGK', 'destination_port_id' => 'APAMQ', 'transport_mode' => 'AIR', 'transit_days' => 2, 'base_rate_idr' => 6200000],
            ['origin_port_id' => 'APSUB', 'destination_port_id' => 'APLOP', 'transport_mode' => 'AIR', 'transit_days' => 1, 'base_rate_idr' => 3200000],
            ['origin_port_id' => 'APSUB', 'destination_port_id' => 'APKOE', 'transport_mode' => 'AIR', 'transit_days' => 1, 'base_rate_idr' => 4900000],
            ['origin_port_id' => 'APCGK', 'destination_port_id' => 'APPGK', 'transport_mode' => 'AIR', 'transit_days' => 1, 'base_rate_idr' => 3100000],
            ['origin_port_id' => 'APBTH', 'destination_port_id' => 'APSIN', 'transport_mode' => 'AIR', 'transit_days' => 1, 'base_rate_idr' => 2900000],
            ['origin_port_id' => 'APKUL', 'destination_port_id' => 'APKCH', 'transport_mode' => 'AIR', 'transit_days' => 1, 'base_rate_idr' => 4200000],
            ['origin_port_id' => 'APKUL', 'destination_port_id' => 'APBKI', 'transport_mode' => 'AIR', 'transit_days' => 1, 'base_rate_idr' => 4800000],
            ['origin_port_id' => 'APMNL', 'destination_port_id' => 'APCEB', 'transport_mode' => 'AIR', 'transit_days' => 1, 'base_rate_idr' => 3800000],
            ['origin_port_id' => 'APMNL', 'destination_port_id' => 'APDVO', 'transport_mode' => 'AIR', 'transit_days' => 1, 'base_rate_idr' => 4400000],
            ['origin_port_id' => 'IDSUB', 'destination_port_id' => 'IDBEN', 'transport_mode' => 'SEA', 'transit_days' => 2, 'base_rate_idr' => 1900000],
            ['origin_port_id' => 'IDJKT', 'destination_port_id' => 'IDBPN', 'transport_mode' => 'SEA', 'transit_days' => 3, 'base_rate_idr' => 3400000],
            ['origin_port_id' => 'IDJKT', 'destination_port_id' => 'IDPNK', 'transport_mode' => 'SEA', 'transit_days' => 3, 'base_rate_idr' => 2900000],
            ['origin_port_id' => 'IDSUB', 'destination_port_id' => 'IDBDJ', 'transport_mode' => 'SEA', 'transit_days' => 2, 'base_rate_idr' => 2600000],
            ['origin_port_id' => 'IDSUB', 'destination_port_id' => 'IDLOM', 'transport_mode' => 'SEA', 'transit_days' => 2, 'base_rate_idr' => 2100000],
            ['origin_port_id' => 'IDSUB', 'destination_port_id' => 'IDKOE', 'transport_mode' => 'SEA', 'transit_days' => 4, 'base_rate_idr' => 3600000],
            ['origin_port_id' => 'IDJKT', 'destination_port_id' => 'IDPGK', 'transport_mode' => 'SEA', 'transit_days' => 2, 'base_rate_idr' => 2300000],
            ['origin_port_id' => 'IDSUB', 'destination_port_id' => 'IDAMQ', 'transport_mode' => 'SEA', 'transit_days' => 5, 'base_rate_idr' => 4400000],
            ['origin_port_id' => 'IDSUB', 'destination_port_id' => 'IDDJJ', 'transport_mode' => 'SEA', 'transit_days' => 7, 'base_rate_idr' => 5800000],
            ['origin_port_id' => 'IDMAK', 'destination_port_id' => 'IDSOQ', 'transport_mode' => 'SEA', 'transit_days' => 4, 'base_rate_idr' => 4100000],
            ['origin_port_id' => 'MYPKG', 'destination_port_id' => 'MYKCH', 'transport_mode' => 'SEA', 'transit_days' => 3, 'base_rate_idr' => 3300000],
            ['origin_port_id' => 'MYPKG', 'destination_port_id' => 'MYBKI', 'transport_mode' => 'SEA', 'transit_days' => 4, 'base_rate_idr' => 3900000],
            ['origin_port_id' => 'PHMNL', 'destination_port_id' => 'PHCEB', 'transport_mode' => 'SEA', 'transit_days' => 2, 'base_rate_idr' => 2800000],
            ['origin_port_id' => 'PHMNL', 'destination_port_id' => 'PHDVO', 'transport_mode' => 'SEA', 'transit_days' => 3, 'base_rate_idr' => 3500000],

            // Land Hub Routes
            ['origin_port_id' => 'LHJHB', 'destination_port_id' => 'SGSIN', 'transport_mode' => 'LAND', 'transit_days' => 1, 'base_rate_idr' => 2500000],
            ['origin_port_id' => 'LHJHB', 'destination_port_id' => 'LHMAL', 'transport_mode' => 'LAND', 'transit_days' => 1, 'base_rate_idr' => 1500000],
            ['origin_port_id' => 'LHMAL', 'destination_port_id' => 'LHSAD', 'transport_mode' => 'LAND', 'transit_days' => 2, 'base_rate_idr' => 3800000],
            ['origin_port_id' => 'LHSAD', 'destination_port_id' => 'THBKK', 'transport_mode' => 'LAND', 'transit_days' => 2, 'base_rate_idr' => 4200000],

            // Banda Aceh -> Medan -> Bangkok Corridor Routes
            ['origin_port_id' => 'IDBTJ', 'destination_port_id' => 'IDMED', 'transport_mode' => 'LAND', 'transit_days' => 1, 'base_rate_idr' => 1450000],
            ['origin_port_id' => 'IDBTJ', 'destination_port_id' => 'APMED', 'transport_mode' => 'LAND', 'transit_days' => 1, 'base_rate_idr' => 1550000],
            ['origin_port_id' => 'IDMED', 'destination_port_id' => 'THBKK', 'transport_mode' => 'SEA', 'transit_days' => 3, 'base_rate_idr' => 4600000],
            ['origin_port_id' => 'IDMED', 'destination_port_id' => 'SGSIN', 'transport_mode' => 'SEA', 'transit_days' => 2, 'base_rate_idr' => 3200000],
            ['origin_port_id' => 'APMED', 'destination_port_id' => 'APBKK', 'transport_mode' => 'AIR', 'transit_days' => 1, 'base_rate_idr' => 7400000],
            ['origin_port_id' => 'APMED', 'destination_port_id' => 'APSIN', 'transport_mode' => 'AIR', 'transit_days' => 1, 'base_rate_idr' => 6800000],
            ['origin_port_id' => 'THBKK', 'destination_port_id' => 'LHBGK', 'transport_mode' => 'LAND', 'transit_days' => 1, 'base_rate_idr' => 950000],
            ['origin_port_id' => 'APBKK', 'destination_port_id' => 'LHBGK', 'transport_mode' => 'LAND', 'transit_days' => 1, 'base_rate_idr' => 850000],
        ];

        foreach ($routesData as $r) {
            $existing = DB::table('routes')
                ->where('origin_port_id', $r['origin_port_id'])
                ->where('destination_port_id', $r['destination_port_id'])
                ->where('transport_mode', $r['transport_mode'])
                ->first();

            if (! $existing) {
                DB::table('routes')->insert(array_merge($r, [
                    'id' => Str::uuid()->toString(),
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]));
            }
        }
    }
}
