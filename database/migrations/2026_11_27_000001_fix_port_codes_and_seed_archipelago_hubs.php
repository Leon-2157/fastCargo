<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var array<string, list<string>>
     */
    private const PORT_REFERENCE_COLUMNS = [
        'ports' => ['parent_hub_id', 'parent_sea_gateway_id', 'parent_air_gateway_id', 'parent_land_gateway_id'],
        'routes' => ['origin_port_id', 'destination_port_id'],
        'ops_cargo_bookings' => ['origin_hub_id', 'destination_hub_id'],
        'ops_shipment_legs' => ['from_hub_id', 'to_hub_id'],
        'ops_manifests' => ['origin_port_id', 'destination_port_id'],
        'adm_operator_invitations' => ['assigned_hub_id'],
        'ops_operator_profiles' => ['assigned_hub_id'],
        'hub_shift_handovers' => ['hub_id'],
        'shipment_ratings' => ['origin_hub_id', 'destination_hub_id'],
    ];

    /**
     * @var list<string>
     */
    private const NEW_HUB_IDS = [
        'IDBEN', 'APUPG', 'APBTH',
        'IDBPN', 'APBPN', 'IDPNK', 'APPNK', 'IDBDJ', 'APBDJ',
        'IDDJJ', 'APDJJ', 'IDSOQ', 'APSOQ', 'IDAMQ', 'APAMQ',
        'IDLOM', 'APLOP', 'IDKOE', 'APKOE', 'IDPGK', 'APPGK',
        'MYKCH', 'APKCH', 'MYBKI', 'APBKI',
        'PHCEB', 'APCEB', 'PHDVO', 'APDVO',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('ports')) {
            return;
        }

        // Rename APKDI before APDPS so self-references to APKDI resolve to APSUB.
        $this->renamePortCode('APKDI', 'APSUB');
        $this->renamePortCode('APKNO', 'APDPS', [
            'hub_tier' => 'GATEWAY',
            'parent_sea_gateway_id' => null,
            'parent_air_gateway_id' => null,
        ]);

        // Only populate hubs if ports is already seeded (preserve empty pre-seed test DBs).
        if (! DB::table('ports')->exists()) {
            return;
        }

        $now = now();
        foreach ($this->archipelagoHubs() as $hub) {
            $exists = DB::table('ports')->where('id', $hub['id'])->exists();
            $payload = array_merge($hub, [
                'approval_status' => 'APPROVED',
                'is_active' => true,
                'updated_at' => $now,
            ]);

            if ($exists) {
                DB::table('ports')->where('id', $hub['id'])->update($payload);
            } else {
                DB::table('ports')->insert(array_merge($payload, ['created_at' => $now]));
            }
        }

        $gatewayPairs = [
            ['IDBTM', 'APBTH'],
            ['IDBEN', 'APDPS'],
            ['IDMAK', 'APUPG'],
            ['IDBPN', 'APBPN'],
            ['IDPNK', 'APPNK'],
            ['IDBDJ', 'APBDJ'],
            ['IDDJJ', 'APDJJ'],
            ['IDSOQ', 'APSOQ'],
            ['IDAMQ', 'APAMQ'],
            ['IDLOM', 'APLOP'],
            ['IDKOE', 'APKOE'],
            ['IDPGK', 'APPGK'],
            ['MYKCH', 'APKCH'],
            ['MYBKI', 'APBKI'],
            ['PHCEB', 'APCEB'],
            ['PHDVO', 'APDVO'],
        ];

        foreach ($gatewayPairs as [$seaId, $airId]) {
            if (DB::table('ports')->where('id', $seaId)->exists() && DB::table('ports')->where('id', $airId)->exists()) {
                DB::table('ports')->where('id', $seaId)->update(['parent_air_gateway_id' => $airId, 'updated_at' => $now]);
                DB::table('ports')->where('id', $airId)->update(['parent_sea_gateway_id' => $seaId, 'updated_at' => $now]);
            }
        }

        if (DB::table('ports')->where('id', 'APBTH')->exists()) {
            DB::table('ports')
                ->whereIn('id', ['LHBMP', 'WHBTM'])
                ->update(['parent_air_gateway_id' => 'APBTH', 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('ports')) {
            return;
        }

        $now = now();
        $hasMedAir = DB::table('ports')->where('id', 'APMED')->exists();
        if ($hasMedAir) {
            DB::table('ports')
                ->whereIn('id', ['LHBMP', 'WHBTM'])
                ->where('parent_air_gateway_id', 'APBTH')
                ->update(['parent_air_gateway_id' => 'APMED', 'updated_at' => $now]);
        }

        DB::table('ports')->where('id', 'IDBTM')->where('parent_air_gateway_id', 'APBTH')->update(['parent_air_gateway_id' => null]);
        DB::table('ports')->where('id', 'IDMAK')->where('parent_air_gateway_id', 'APUPG')->update(['parent_air_gateway_id' => null]);

        $this->renamePortCode('APSUB', 'APKDI');

        $hasIdSub = DB::table('ports')->where('id', 'IDSUB')->exists();
        $hasApKdi = DB::table('ports')->where('id', 'APKDI')->exists();
        $this->renamePortCode('APDPS', 'APKNO', [
            'hub_tier' => 'PROVINCIAL_HUB',
            'parent_sea_gateway_id' => $hasIdSub ? 'IDSUB' : null,
            'parent_air_gateway_id' => $hasApKdi ? 'APKDI' : null,
        ]);

        // Break self-references on newly added hubs before removing unreferenced rows.
        DB::table('ports')->whereIn('id', self::NEW_HUB_IDS)->update([
            'parent_hub_id' => null,
            'parent_sea_gateway_id' => null,
            'parent_air_gateway_id' => null,
            'parent_land_gateway_id' => null,
        ]);

        foreach (self::NEW_HUB_IDS as $hubId) {
            if (! $this->hasExternalReferences($hubId)) {
                DB::table('ports')->where('id', $hubId)->delete();
            }
        }
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function renamePortCode(string $from, string $to, array $overrides = []): void
    {
        $source = DB::table('ports')->where('id', $from)->first();
        if (! $source) {
            return;
        }

        if (! DB::table('ports')->where('id', $to)->exists()) {
            $payload = (array) $source;
            $payload['id'] = $to;
            foreach (['parent_hub_id', 'parent_sea_gateway_id', 'parent_air_gateway_id', 'parent_land_gateway_id'] as $col) {
                if (($payload[$col] ?? null) === $from) {
                    $payload[$col] = $to;
                }
            }
            foreach ($overrides as $key => $value) {
                $payload[$key] = $value;
            }
            $payload['updated_at'] = now();
            DB::table('ports')->insert($payload);
        } elseif ($overrides !== []) {
            DB::table('ports')->where('id', $to)->update(array_merge($overrides, ['updated_at' => now()]));
        }

        foreach (self::PORT_REFERENCE_COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($columns as $column) {
                if (Schema::hasColumn($table, $column)) {
                    DB::table($table)->where($column, $from)->update([$column => $to]);
                }
            }
        }

        DB::table('ports')->where('id', $from)->delete();
    }

    private function hasExternalReferences(string $hubId): bool
    {
        foreach (self::PORT_REFERENCE_COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($columns as $column) {
                if (Schema::hasColumn($table, $column) && DB::table($table)->where($column, $hubId)->exists()) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function archipelagoHubs(): array
    {
        return [
            ['id' => 'APSUB', 'name' => 'Juanda International Airport', 'city' => 'Surabaya', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -7.3798, 'longitude' => 112.7872, 'service_radius_km' => 80.00],
            ['id' => 'APDPS', 'name' => 'Ngurah Rai International Airport', 'city' => 'Denpasar', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -8.7482, 'longitude' => 115.1672, 'service_radius_km' => 65.00],
            ['id' => 'IDBEN', 'name' => 'Benoa Port', 'city' => 'Denpasar', 'country_code' => 'ID', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -8.7453, 'longitude' => 115.2116, 'service_radius_km' => 65.00],
            ['id' => 'APUPG', 'name' => 'Sultan Hasanuddin International Airport', 'city' => 'Makassar', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -5.0616, 'longitude' => 119.5540, 'service_radius_km' => 80.00],
            ['id' => 'APBTH', 'name' => 'Hang Nadim International Airport', 'city' => 'Batam', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 1.1210, 'longitude' => 104.1186, 'service_radius_km' => 60.00],
            ['id' => 'IDBPN', 'name' => 'Semayang Port', 'city' => 'Balikpapan', 'country_code' => 'ID', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -1.2756, 'longitude' => 116.8147, 'service_radius_km' => 80.00],
            ['id' => 'APBPN', 'name' => 'Sultan Aji Muhammad Sulaiman Sepinggan Airport', 'city' => 'Balikpapan', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -1.2683, 'longitude' => 116.8944, 'service_radius_km' => 80.00],
            ['id' => 'IDPNK', 'name' => 'Dwikora Port', 'city' => 'Pontianak', 'country_code' => 'ID', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -0.0205, 'longitude' => 109.3357, 'service_radius_km' => 80.00],
            ['id' => 'APPNK', 'name' => 'Supadio International Airport', 'city' => 'Pontianak', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -0.1507, 'longitude' => 109.4039, 'service_radius_km' => 80.00],
            ['id' => 'IDBDJ', 'name' => 'Trisakti Port', 'city' => 'Banjarmasin', 'country_code' => 'ID', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -3.3326, 'longitude' => 114.5580, 'service_radius_km' => 80.00],
            ['id' => 'APBDJ', 'name' => 'Syamsudin Noor International Airport', 'city' => 'Banjarmasin', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -3.4424, 'longitude' => 114.7626, 'service_radius_km' => 80.00],
            ['id' => 'IDDJJ', 'name' => 'Jayapura Port', 'city' => 'Jayapura', 'country_code' => 'ID', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -2.5432, 'longitude' => 140.7131, 'service_radius_km' => 80.00],
            ['id' => 'APDJJ', 'name' => 'Sentani International Airport', 'city' => 'Jayapura', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -2.5769, 'longitude' => 140.5164, 'service_radius_km' => 80.00],
            ['id' => 'IDSOQ', 'name' => 'Sorong Port', 'city' => 'Sorong', 'country_code' => 'ID', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -0.8794, 'longitude' => 131.2464, 'service_radius_km' => 80.00],
            ['id' => 'APSOQ', 'name' => 'Domine Eduard Osok Airport', 'city' => 'Sorong', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -0.8927, 'longitude' => 131.2874, 'service_radius_km' => 80.00],
            ['id' => 'IDAMQ', 'name' => 'Yos Sudarso Port', 'city' => 'Ambon', 'country_code' => 'ID', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -3.6924, 'longitude' => 128.1778, 'service_radius_km' => 80.00],
            ['id' => 'APAMQ', 'name' => 'Pattimura International Airport', 'city' => 'Ambon', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -3.7103, 'longitude' => 128.0891, 'service_radius_km' => 80.00],
            ['id' => 'IDLOM', 'name' => 'Lembar Port', 'city' => 'Mataram', 'country_code' => 'ID', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -8.7267, 'longitude' => 116.0736, 'service_radius_km' => 70.00],
            ['id' => 'APLOP', 'name' => 'Zainuddin Abdul Madjid International Airport', 'city' => 'Mataram', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -8.7573, 'longitude' => 116.2767, 'service_radius_km' => 70.00],
            ['id' => 'IDKOE', 'name' => 'Tenau Port', 'city' => 'Kupang', 'country_code' => 'ID', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -10.2007, 'longitude' => 123.5186, 'service_radius_km' => 80.00],
            ['id' => 'APKOE', 'name' => 'El Tari International Airport', 'city' => 'Kupang', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -10.1716, 'longitude' => 123.6712, 'service_radius_km' => 80.00],
            ['id' => 'IDPGK', 'name' => 'Pangkal Balam Port', 'city' => 'Pangkalpinang', 'country_code' => 'ID', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -2.1032, 'longitude' => 106.1558, 'service_radius_km' => 70.00],
            ['id' => 'APPGK', 'name' => 'Depati Amir Airport', 'city' => 'Pangkalpinang', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -2.1622, 'longitude' => 106.1394, 'service_radius_km' => 70.00],
            ['id' => 'MYKCH', 'name' => 'Kuching Port', 'city' => 'Kuching', 'country_code' => 'MY', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 1.6227, 'longitude' => 110.4535, 'service_radius_km' => 80.00],
            ['id' => 'APKCH', 'name' => 'Kuching International Airport', 'city' => 'Kuching', 'country_code' => 'MY', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 1.4847, 'longitude' => 110.3469, 'service_radius_km' => 80.00],
            ['id' => 'MYBKI', 'name' => 'Sapangar Bay Container Port', 'city' => 'Kota Kinabalu', 'country_code' => 'MY', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 6.0772, 'longitude' => 116.1225, 'service_radius_km' => 80.00],
            ['id' => 'APBKI', 'name' => 'Kota Kinabalu International Airport', 'city' => 'Kota Kinabalu', 'country_code' => 'MY', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 5.9372, 'longitude' => 116.0512, 'service_radius_km' => 80.00],
            ['id' => 'PHCEB', 'name' => 'Cebu International Port', 'city' => 'Cebu City', 'country_code' => 'PH', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 10.3056, 'longitude' => 123.9142, 'service_radius_km' => 80.00],
            ['id' => 'APCEB', 'name' => 'Mactan-Cebu International Airport', 'city' => 'Lapu-Lapu', 'country_code' => 'PH', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 10.3075, 'longitude' => 123.9794, 'service_radius_km' => 80.00],
            ['id' => 'PHDVO', 'name' => 'Davao Sasa Port', 'city' => 'Davao City', 'country_code' => 'PH', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 7.1167, 'longitude' => 125.6611, 'service_radius_km' => 80.00],
            ['id' => 'APDVO', 'name' => 'Francisco Bangoy International Airport', 'city' => 'Davao City', 'country_code' => 'PH', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 7.1255, 'longitude' => 125.6458, 'service_radius_km' => 80.00],
        ];
    }
};
