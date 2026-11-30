<?php

namespace Database\Seeders;

use App\Modules\Shared\Models\Port;
use Illuminate\Database\Seeder;

class PortSeeder extends Seeder
{
    public function run(): void
    {
        // Pass 1: Gateways across ASEAN (seaports, airports, and cross-border land checkpoints).
        $gateways = [
            // Seaport Gateways
            ['id' => 'IDJKT', 'name' => 'Tanjung Priok Port', 'city' => 'Jakarta', 'country_code' => 'ID', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -6.1050, 'longitude' => 106.8847, 'service_radius_km' => 80.00],
            ['id' => 'IDSUB', 'name' => 'Tanjung Perak Port', 'city' => 'Surabaya', 'country_code' => 'ID', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -7.1963, 'longitude' => 112.7340, 'service_radius_km' => 80.00],
            ['id' => 'IDBTM', 'name' => 'Batu Ampar Port', 'city' => 'Batam', 'country_code' => 'ID', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 1.1206, 'longitude' => 104.0147, 'service_radius_km' => 60.00],
            ['id' => 'IDBEN', 'name' => 'Benoa Port', 'city' => 'Denpasar', 'country_code' => 'ID', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -8.7453, 'longitude' => 115.2116, 'service_radius_km' => 65.00],
            ['id' => 'IDMAK', 'name' => 'Makassar New Port', 'city' => 'Makassar', 'country_code' => 'ID', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -5.1130, 'longitude' => 119.4094, 'service_radius_km' => 80.00],
            ['id' => 'IDMED', 'name' => 'Belawan Port', 'city' => 'Medan', 'country_code' => 'ID', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 3.7940, 'longitude' => 98.6872, 'service_radius_km' => 80.00],
            ['id' => 'IDBPN', 'name' => 'Semayang Port', 'city' => 'Balikpapan', 'country_code' => 'ID', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -1.2756, 'longitude' => 116.8147, 'service_radius_km' => 80.00],
            ['id' => 'IDPNK', 'name' => 'Dwikora Port', 'city' => 'Pontianak', 'country_code' => 'ID', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -0.0205, 'longitude' => 109.3357, 'service_radius_km' => 80.00],
            ['id' => 'IDBDJ', 'name' => 'Trisakti Port', 'city' => 'Banjarmasin', 'country_code' => 'ID', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -3.3326, 'longitude' => 114.5580, 'service_radius_km' => 80.00],
            ['id' => 'IDDJJ', 'name' => 'Jayapura Port', 'city' => 'Jayapura', 'country_code' => 'ID', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -2.5432, 'longitude' => 140.7131, 'service_radius_km' => 80.00],
            ['id' => 'IDSOQ', 'name' => 'Sorong Port', 'city' => 'Sorong', 'country_code' => 'ID', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -0.8794, 'longitude' => 131.2464, 'service_radius_km' => 80.00],
            ['id' => 'IDAMQ', 'name' => 'Yos Sudarso Port', 'city' => 'Ambon', 'country_code' => 'ID', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -3.6924, 'longitude' => 128.1778, 'service_radius_km' => 80.00],
            ['id' => 'IDLOM', 'name' => 'Lembar Port', 'city' => 'Mataram', 'country_code' => 'ID', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -8.7267, 'longitude' => 116.0736, 'service_radius_km' => 70.00],
            ['id' => 'IDKOE', 'name' => 'Tenau Port', 'city' => 'Kupang', 'country_code' => 'ID', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -10.2007, 'longitude' => 123.5186, 'service_radius_km' => 80.00],
            ['id' => 'IDPGK', 'name' => 'Pangkal Balam Port', 'city' => 'Pangkalpinang', 'country_code' => 'ID', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -2.1032, 'longitude' => 106.1558, 'service_radius_km' => 70.00],
            ['id' => 'SGSIN', 'name' => 'Port of Singapore (PSA)', 'city' => 'Singapore', 'country_code' => 'SG', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 1.2654, 'longitude' => 103.8198, 'service_radius_km' => 60.00],
            ['id' => 'MYPKG', 'name' => 'Port Klang', 'city' => 'Klang', 'country_code' => 'MY', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 3.0019, 'longitude' => 101.4053, 'service_radius_km' => 80.00],
            ['id' => 'MYKCH', 'name' => 'Kuching Port', 'city' => 'Kuching', 'country_code' => 'MY', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 1.6227, 'longitude' => 110.4535, 'service_radius_km' => 80.00],
            ['id' => 'MYBKI', 'name' => 'Sapangar Bay Container Port', 'city' => 'Kota Kinabalu', 'country_code' => 'MY', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 6.0772, 'longitude' => 116.1225, 'service_radius_km' => 80.00],
            ['id' => 'THBKK', 'name' => 'Laem Chabang Port', 'city' => 'Chonburi', 'country_code' => 'TH', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 13.0804, 'longitude' => 100.8812, 'service_radius_km' => 80.00],
            ['id' => 'VNSGN', 'name' => 'Cat Lai Port', 'city' => 'Ho Chi Minh City', 'country_code' => 'VN', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 10.7764, 'longitude' => 106.7513, 'service_radius_km' => 80.00],
            ['id' => 'VNHAN', 'name' => 'Hai Phong Port', 'city' => 'Hai Phong', 'country_code' => 'VN', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 20.8449, 'longitude' => 106.6881, 'service_radius_km' => 80.00],
            ['id' => 'PHMNL', 'name' => 'Manila International Container Terminal', 'city' => 'Manila', 'country_code' => 'PH', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 14.5783, 'longitude' => 120.9622, 'service_radius_km' => 80.00],
            ['id' => 'PHCEB', 'name' => 'Cebu International Port', 'city' => 'Cebu City', 'country_code' => 'PH', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 10.3056, 'longitude' => 123.9142, 'service_radius_km' => 80.00],
            ['id' => 'PHDVO', 'name' => 'Davao Sasa Port', 'city' => 'Davao City', 'country_code' => 'PH', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 7.1167, 'longitude' => 125.6611, 'service_radius_km' => 80.00],
            ['id' => 'MMRGN', 'name' => 'Thilawa Port', 'city' => 'Yangon', 'country_code' => 'MM', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 16.7244, 'longitude' => 96.2617, 'service_radius_km' => 80.00],
            ['id' => 'KHPNH', 'name' => 'Phnom Penh Port', 'city' => 'Phnom Penh', 'country_code' => 'KH', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 11.5564, 'longitude' => 104.9282, 'service_radius_km' => 70.00],
            ['id' => 'BNDWN', 'name' => 'Muara Port', 'city' => 'Brunei Muara', 'country_code' => 'BN', 'port_type' => 'SEAPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 5.0170, 'longitude' => 115.0630, 'service_radius_km' => 60.00],

            // Airport Gateways
            ['id' => 'APCGK', 'name' => 'Soekarno-Hatta International Airport', 'city' => 'Tangerang', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -6.1256, 'longitude' => 106.6559, 'service_radius_km' => 80.00],
            ['id' => 'APSUB', 'name' => 'Juanda International Airport', 'city' => 'Surabaya', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -7.3798, 'longitude' => 112.7872, 'service_radius_km' => 80.00],
            ['id' => 'APDPS', 'name' => 'Ngurah Rai International Airport', 'city' => 'Denpasar', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -8.7482, 'longitude' => 115.1672, 'service_radius_km' => 65.00],
            ['id' => 'APBTH', 'name' => 'Hang Nadim International Airport', 'city' => 'Batam', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 1.1210, 'longitude' => 104.1186, 'service_radius_km' => 60.00],
            ['id' => 'APUPG', 'name' => 'Sultan Hasanuddin International Airport', 'city' => 'Makassar', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -5.0616, 'longitude' => 119.5540, 'service_radius_km' => 80.00],
            ['id' => 'APMED', 'name' => 'Kualanamu International Airport', 'city' => 'Medan', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 3.6422, 'longitude' => 98.8853, 'service_radius_km' => 80.00],
            ['id' => 'APBPN', 'name' => 'Sultan Aji Muhammad Sulaiman Sepinggan Airport', 'city' => 'Balikpapan', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -1.2683, 'longitude' => 116.8944, 'service_radius_km' => 80.00],
            ['id' => 'APPNK', 'name' => 'Supadio International Airport', 'city' => 'Pontianak', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -0.1507, 'longitude' => 109.4039, 'service_radius_km' => 80.00],
            ['id' => 'APBDJ', 'name' => 'Syamsudin Noor International Airport', 'city' => 'Banjarmasin', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -3.4424, 'longitude' => 114.7626, 'service_radius_km' => 80.00],
            ['id' => 'APDJJ', 'name' => 'Sentani International Airport', 'city' => 'Jayapura', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -2.5769, 'longitude' => 140.5164, 'service_radius_km' => 80.00],
            ['id' => 'APSOQ', 'name' => 'Domine Eduard Osok Airport', 'city' => 'Sorong', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -0.8927, 'longitude' => 131.2874, 'service_radius_km' => 80.00],
            ['id' => 'APAMQ', 'name' => 'Pattimura International Airport', 'city' => 'Ambon', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -3.7103, 'longitude' => 128.0891, 'service_radius_km' => 80.00],
            ['id' => 'APLOP', 'name' => 'Zainuddin Abdul Madjid International Airport', 'city' => 'Mataram', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -8.7573, 'longitude' => 116.2767, 'service_radius_km' => 70.00],
            ['id' => 'APKOE', 'name' => 'El Tari International Airport', 'city' => 'Kupang', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -10.1716, 'longitude' => 123.6712, 'service_radius_km' => 80.00],
            ['id' => 'APPGK', 'name' => 'Depati Amir Airport', 'city' => 'Pangkalpinang', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => -2.1622, 'longitude' => 106.1394, 'service_radius_km' => 70.00],
            ['id' => 'APKUL', 'name' => 'Kuala Lumpur International Airport', 'city' => 'Sepang', 'country_code' => 'MY', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 2.7456, 'longitude' => 101.7072, 'service_radius_km' => 80.00],
            ['id' => 'APKCH', 'name' => 'Kuching International Airport', 'city' => 'Kuching', 'country_code' => 'MY', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 1.4847, 'longitude' => 110.3469, 'service_radius_km' => 80.00],
            ['id' => 'APBKI', 'name' => 'Kota Kinabalu International Airport', 'city' => 'Kota Kinabalu', 'country_code' => 'MY', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 5.9372, 'longitude' => 116.0512, 'service_radius_km' => 80.00],
            ['id' => 'APSIN', 'name' => 'Singapore Changi Airport', 'city' => 'Singapore', 'country_code' => 'SG', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 1.3644, 'longitude' => 103.9915, 'service_radius_km' => 60.00],
            ['id' => 'APBKK', 'name' => 'Suvarnabhumi Airport', 'city' => 'Bangkok', 'country_code' => 'TH', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 13.6900, 'longitude' => 100.7501, 'service_radius_km' => 80.00],
            ['id' => 'APSGN', 'name' => 'Tan Son Nhat International Airport', 'city' => 'Ho Chi Minh City', 'country_code' => 'VN', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 10.8188, 'longitude' => 106.6520, 'service_radius_km' => 80.00],
            ['id' => 'APHAN', 'name' => 'Noi Bai International Airport', 'city' => 'Hanoi', 'country_code' => 'VN', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 21.2212, 'longitude' => 105.8072, 'service_radius_km' => 80.00],
            ['id' => 'APMNL', 'name' => 'Ninoy Aquino International Airport', 'city' => 'Manila', 'country_code' => 'PH', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 14.5086, 'longitude' => 121.0197, 'service_radius_km' => 80.00],
            ['id' => 'APCEB', 'name' => 'Mactan-Cebu International Airport', 'city' => 'Lapu-Lapu', 'country_code' => 'PH', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 10.3075, 'longitude' => 123.9794, 'service_radius_km' => 80.00],
            ['id' => 'APDVO', 'name' => 'Francisco Bangoy International Airport', 'city' => 'Davao City', 'country_code' => 'PH', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 7.1255, 'longitude' => 125.6458, 'service_radius_km' => 80.00],
            ['id' => 'APRGN', 'name' => 'Yangon International Airport', 'city' => 'Yangon', 'country_code' => 'MM', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 16.9073, 'longitude' => 96.1332, 'service_radius_km' => 80.00],
            ['id' => 'APPNH', 'name' => 'Phnom Penh International Airport', 'city' => 'Phnom Penh', 'country_code' => 'KH', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 11.5466, 'longitude' => 104.8440, 'service_radius_km' => 70.00],
            ['id' => 'APVTE', 'name' => 'Wattay International Airport', 'city' => 'Vientiane', 'country_code' => 'LA', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 17.9883, 'longitude' => 102.5633, 'service_radius_km' => 70.00],
            ['id' => 'APBWN', 'name' => 'Brunei International Airport', 'city' => 'Bandar Seri Begawan', 'country_code' => 'BN', 'port_type' => 'AIRPORT', 'hub_tier' => 'GATEWAY', 'latitude' => 4.9442, 'longitude' => 114.9284, 'service_radius_km' => 60.00],

            // Cross-Border Land Gateways
            ['id' => 'LHJHB', 'name' => 'Johor Bahru Customs Complex', 'city' => 'Johor Bahru', 'country_code' => 'MY', 'port_type' => 'LAND_HUB', 'hub_tier' => 'GATEWAY', 'latitude' => 1.4927, 'longitude' => 103.7414, 'service_radius_km' => 60.00],
            ['id' => 'LHSAD', 'name' => 'Sadao Border Checkpoint', 'city' => 'Sadao', 'country_code' => 'TH', 'port_type' => 'LAND_HUB', 'hub_tier' => 'GATEWAY', 'latitude' => 6.6361, 'longitude' => 100.4280, 'service_radius_km' => 60.00],
            ['id' => 'LHMWS', 'name' => 'Myawaddy Border Trade Zone', 'city' => 'Myawaddy', 'country_code' => 'MM', 'port_type' => 'LAND_HUB', 'hub_tier' => 'GATEWAY', 'latitude' => 16.6835, 'longitude' => 98.4967, 'service_radius_km' => 60.00],
            ['id' => 'LHPOI', 'name' => 'Poipet Border Special Economic Zone', 'city' => 'Poipet', 'country_code' => 'KH', 'port_type' => 'LAND_HUB', 'hub_tier' => 'GATEWAY', 'latitude' => 13.6566, 'longitude' => 102.5571, 'service_radius_km' => 60.00],
            ['id' => 'LHMOS', 'name' => 'Moc Bai Border Gate', 'city' => 'Moc Bai', 'country_code' => 'VN', 'port_type' => 'LAND_HUB', 'hub_tier' => 'GATEWAY', 'latitude' => 11.1778, 'longitude' => 106.0028, 'service_radius_km' => 60.00],
            ['id' => 'LHKVL', 'name' => 'Vientiane Logistics Center', 'city' => 'Vientiane', 'country_code' => 'LA', 'port_type' => 'LAND_HUB', 'hub_tier' => 'GATEWAY', 'latitude' => 17.9757, 'longitude' => 102.6331, 'service_radius_km' => 60.00],
        ];

        foreach ($gateways as $port) {
            Port::updateOrCreate(['id' => $port['id']], array_merge($port, [
                'approval_status' => Port::APPROVAL_APPROVED,
                'is_active' => true,
            ]));
        }

        // Link paired SEA/AIR gateways on the same island after all gateways exist.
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
            Port::where('id', $seaId)->update(['parent_air_gateway_id' => $airId]);
            Port::where('id', $airId)->update(['parent_sea_gateway_id' => $seaId]);
        }

        // Pass 2: Provincial Hubs linking to regional gateways without backhauling.
        $provincialHubs = [
            ['id' => 'IDBTJ', 'name' => 'Banda Aceh Regional Hub', 'city' => 'Banda Aceh', 'country_code' => 'ID', 'port_type' => 'LAND_HUB', 'hub_tier' => 'PROVINCIAL_HUB', 'parent_sea_gateway_id' => 'IDMED', 'parent_air_gateway_id' => 'APMED', 'latitude' => 5.5483, 'longitude' => 95.3238, 'service_radius_km' => 70.00],
            ['id' => 'APJOG', 'name' => 'Yogyakarta International Airport', 'city' => 'Yogyakarta', 'country_code' => 'ID', 'port_type' => 'AIRPORT', 'hub_tier' => 'PROVINCIAL_HUB', 'parent_sea_gateway_id' => 'IDSUB', 'parent_air_gateway_id' => 'APCGK', 'latitude' => -7.9008, 'longitude' => 110.0569, 'service_radius_km' => 65.00],
            ['id' => 'LHBMP', 'name' => 'Batam Industrial Estate Hub', 'city' => 'Batam', 'country_code' => 'ID', 'port_type' => 'LAND_HUB', 'hub_tier' => 'PROVINCIAL_HUB', 'parent_sea_gateway_id' => 'IDBTM', 'parent_air_gateway_id' => 'APBTH', 'latitude' => 1.0938, 'longitude' => 104.0192, 'service_radius_km' => 55.00],
            ['id' => 'LHSUB', 'name' => 'Surabaya Inland Container Depot', 'city' => 'Surabaya', 'country_code' => 'ID', 'port_type' => 'LAND_HUB', 'hub_tier' => 'PROVINCIAL_HUB', 'parent_sea_gateway_id' => 'IDSUB', 'parent_air_gateway_id' => 'APSUB', 'latitude' => -7.2575, 'longitude' => 112.7521, 'service_radius_km' => 60.00],
            ['id' => 'MYPGU', 'name' => 'Penang Port', 'city' => 'Penang', 'country_code' => 'MY', 'port_type' => 'SEAPORT', 'hub_tier' => 'PROVINCIAL_HUB', 'parent_sea_gateway_id' => 'MYPKG', 'parent_air_gateway_id' => 'APKUL', 'parent_land_gateway_id' => 'LHJHB', 'latitude' => 5.4164, 'longitude' => 100.3511, 'service_radius_km' => 60.00],
            ['id' => 'LHMAL', 'name' => 'Malacca Inland Port', 'city' => 'Malacca', 'country_code' => 'MY', 'port_type' => 'LAND_HUB', 'hub_tier' => 'PROVINCIAL_HUB', 'parent_sea_gateway_id' => 'MYPKG', 'parent_air_gateway_id' => 'APKUL', 'parent_land_gateway_id' => 'LHJHB', 'latitude' => 2.1897, 'longitude' => 102.2501, 'service_radius_km' => 60.00],
            ['id' => 'LHBGK', 'name' => 'Bangkok Inland Container Depot', 'city' => 'Bangkok', 'country_code' => 'TH', 'port_type' => 'LAND_HUB', 'hub_tier' => 'PROVINCIAL_HUB', 'parent_sea_gateway_id' => 'THBKK', 'parent_air_gateway_id' => 'APBKK', 'parent_land_gateway_id' => 'LHSAD', 'latitude' => 13.7563, 'longitude' => 100.5018, 'service_radius_km' => 60.00],
        ];

        foreach ($provincialHubs as $port) {
            Port::updateOrCreate(['id' => $port['id']], array_merge($port, [
                'approval_status' => Port::APPROVAL_APPROVED,
                'is_active' => true,
            ]));
        }

        // Pass 3: Local Hubs linking up to Provincial Hubs and Gateways.
        $localHubs = [
            ['id' => 'WHCBK', 'name' => 'Cibitung Logistics Center', 'city' => 'Bekasi', 'country_code' => 'ID', 'port_type' => 'LAND_HUB', 'hub_tier' => 'LOCAL_HUB', 'parent_sea_gateway_id' => 'IDJKT', 'parent_air_gateway_id' => 'APCGK', 'latitude' => -6.3297, 'longitude' => 107.1527, 'service_radius_km' => 45.00],
            ['id' => 'WHSBY', 'name' => 'Rungkut Industrial Warehouse Hub', 'city' => 'Surabaya', 'country_code' => 'ID', 'port_type' => 'LAND_HUB', 'hub_tier' => 'LOCAL_HUB', 'parent_hub_id' => 'LHSUB', 'parent_sea_gateway_id' => 'IDSUB', 'parent_air_gateway_id' => 'APSUB', 'latitude' => -7.3261, 'longitude' => 112.7778, 'service_radius_km' => 45.00],
            ['id' => 'WHBTM', 'name' => 'Batamindo Warehouse Complex', 'city' => 'Batam', 'country_code' => 'ID', 'port_type' => 'LAND_HUB', 'hub_tier' => 'LOCAL_HUB', 'parent_hub_id' => 'LHBMP', 'parent_sea_gateway_id' => 'IDBTM', 'parent_air_gateway_id' => 'APBTH', 'latitude' => 1.0507, 'longitude' => 104.0100, 'service_radius_km' => 40.00],
            ['id' => 'WHSHA', 'name' => 'Shah Alam Logistics Hub', 'city' => 'Shah Alam', 'country_code' => 'MY', 'port_type' => 'LAND_HUB', 'hub_tier' => 'LOCAL_HUB', 'parent_sea_gateway_id' => 'MYPKG', 'parent_air_gateway_id' => 'APKUL', 'parent_land_gateway_id' => 'LHJHB', 'latitude' => 3.0738, 'longitude' => 101.5183, 'service_radius_km' => 45.00],
            ['id' => 'WHSGS', 'name' => 'Singapore Jurong Logistics Park', 'city' => 'Singapore', 'country_code' => 'SG', 'port_type' => 'LAND_HUB', 'hub_tier' => 'LOCAL_HUB', 'parent_sea_gateway_id' => 'SGSIN', 'parent_air_gateway_id' => 'APSIN', 'latitude' => 1.3391, 'longitude' => 103.7073, 'service_radius_km' => 35.00],
            ['id' => 'WHBKK', 'name' => 'Lat Krabang Industrial Estate', 'city' => 'Bangkok', 'country_code' => 'TH', 'port_type' => 'LAND_HUB', 'hub_tier' => 'LOCAL_HUB', 'parent_hub_id' => 'LHBGK', 'parent_sea_gateway_id' => 'THBKK', 'parent_air_gateway_id' => 'APBKK', 'parent_land_gateway_id' => 'LHSAD', 'latitude' => 13.7417, 'longitude' => 100.7748, 'service_radius_km' => 45.00],
            ['id' => 'WHSGN', 'name' => 'VSIP II Logistics Hub', 'city' => 'Binh Duong', 'country_code' => 'VN', 'port_type' => 'LAND_HUB', 'hub_tier' => 'LOCAL_HUB', 'parent_sea_gateway_id' => 'VNSGN', 'parent_air_gateway_id' => 'APSGN', 'parent_land_gateway_id' => 'LHMOS', 'latitude' => 10.9803, 'longitude' => 106.7222, 'service_radius_km' => 45.00],
            ['id' => 'WHMNL', 'name' => 'Clark Freeport Logistics Hub', 'city' => 'Pampanga', 'country_code' => 'PH', 'port_type' => 'LAND_HUB', 'hub_tier' => 'LOCAL_HUB', 'parent_sea_gateway_id' => 'PHMNL', 'parent_air_gateway_id' => 'APMNL', 'latitude' => 15.1784, 'longitude' => 120.5620, 'service_radius_km' => 50.00],
            ['id' => 'WHRGN', 'name' => 'Thilawa SEZ Warehouse', 'city' => 'Yangon', 'country_code' => 'MM', 'port_type' => 'LAND_HUB', 'hub_tier' => 'LOCAL_HUB', 'parent_sea_gateway_id' => 'MMRGN', 'parent_air_gateway_id' => 'APRGN', 'parent_land_gateway_id' => 'LHMWS', 'latitude' => 16.7073, 'longitude' => 96.2602, 'service_radius_km' => 45.00],
            ['id' => 'WHPNH', 'name' => 'Phnom Penh Special Economic Zone', 'city' => 'Phnom Penh', 'country_code' => 'KH', 'port_type' => 'LAND_HUB', 'hub_tier' => 'LOCAL_HUB', 'parent_sea_gateway_id' => 'KHPNH', 'parent_air_gateway_id' => 'APPNH', 'parent_land_gateway_id' => 'LHPOI', 'latitude' => 11.5731, 'longitude' => 104.9139, 'service_radius_km' => 45.00],
        ];

        foreach ($localHubs as $port) {
            Port::updateOrCreate(['id' => $port['id']], array_merge($port, [
                'approval_status' => Port::APPROVAL_APPROVED,
                'is_active' => true,
            ]));
        }
    }
}
