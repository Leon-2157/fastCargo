<?php

namespace App\Modules\Customer\Services;

use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\ComplianceScreeningService;
use App\Modules\Shared\Services\RoutingEngineService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class BulkBookingImportService
{
    public const HEADERS = [
        'origin_hub', 'destination_hub', 'service_tier', 'hs_code', 'commodity', 'cargo_type',
        'weight_kg', 'volume_cbm', 'declared_value_idr', 'recipient_email', 'recipient_phone',
    ];

    public function __construct(
        private RoutingEngineService $routing,
        private ComplianceScreeningService $compliance,
        private BookingOrderService $orders,
    ) {}

    public function preview(array $rows): array
    {
        return array_map(function (array $row): array {
            try {
                [, , $plan, , , $warnings] = $this->prepare($row);

                return ['row' => $row, 'total_idr' => $plan['total_fee_idr'], 'warnings' => $warnings, 'errors' => []];
            } catch (ValidationException $error) {
                return ['row' => $row, 'total_idr' => 0, 'warnings' => [], 'errors' => $error->validator->errors()->all()];
            }
        }, $rows);
    }

    public function commit(User $user, array $preview): int
    {
        return DB::transaction(function () use ($user, $preview): int {
            foreach ($preview as $index => $entry) {
                try {
                    [$from, $to, $plan, $cargo, $item, $warnings] = $this->prepare($entry['row']);
                    if ((float) $plan['total_fee_idr'] !== (float) $entry['total_idr'] || $warnings !== $entry['warnings']) {
                        throw ValidationException::withMessages(['file' => 'The quote or screening requirements changed. Upload the CSV again.']);
                    }
                    $this->orders->create($user, $from, $to, $plan, $cargo, [$item]);
                } catch (ValidationException $error) {
                    throw ValidationException::withMessages(['file' => 'Row '.($index + 2).'. '.$error->validator->errors()->first()]);
                }
            }

            return count($preview);
        }, 3);
    }

    private function prepare(array $row): array
    {
        $row = array_map(fn ($value) => is_string($value) ? trim($value) : $value, $row);
        foreach (['origin_hub', 'destination_hub', 'service_tier', 'cargo_type'] as $key) {
            $row[$key] = strtoupper((string) ($row[$key] ?? ''));
        }
        $data = Validator::make($row, [
            'origin_hub' => 'required|string|max:10',
            'destination_hub' => 'required|string|max:10|different:origin_hub',
            'service_tier' => 'required|in:REGULAR,EXPRESS',
            'hs_code' => 'required|string|max:50|exists:hs_codes,code',
            'commodity' => 'required|string|max:255',
            'cargo_type' => 'required|in:GENERAL_CARGO,DANGEROUS_GOODS,HAZMAT,REEFER_PERISHABLE',
            'weight_kg' => 'required|numeric|min:0.1|max:99999999.99',
            'volume_cbm' => 'required|numeric|min:0.01|max:999999.99',
            'declared_value_idr' => 'required|numeric|min:1000|max:999999999999.99',
            'recipient_email' => 'nullable|email|max:255',
            'recipient_phone' => 'nullable|string|max:50',
        ])->validate();
        $ports = Port::serviceable()->whereKey([$data['origin_hub'], $data['destination_hub']])->get()->keyBy('id');
        $from = $ports->get($data['origin_hub']);
        $to = $ports->get($data['destination_hub']);
        if (! $from || ! $to) {
            throw ValidationException::withMessages(['route' => 'Origin and destination must be serviceable hubs.']);
        }

        $isHazmat = in_array($data['cargo_type'], ['HAZMAT', 'DANGEROUS_GOODS'], true)
            || (bool) DB::table('hs_codes')->where('code', $data['hs_code'])->value('is_dangerous');
        $type = $isHazmat ? 'DANGEROUS_GOODS' : $data['cargo_type'];
        $plan = $this->routing->planRoute(
            $from, $to, $data['service_tier'], $type, (float) $data['weight_kg'], (float) $data['volume_cbm'],
            0, 0, (float) $data['declared_value_idr'],
        );
        $findings = $this->compliance->screen($data['hs_code'], [$data['commodity']], array_column($plan['legs'], 'transport_mode'), $to->country_code);
        $this->compliance->assertAllowed($findings, 'hs_code');

        $cargo = [
            'hs_code' => $data['hs_code'], 'origin_address' => $from->name, 'destination_address' => $to->name,
            'origin_lat' => $from->latitude, 'origin_lng' => $from->longitude,
            'destination_lat' => $to->latitude, 'destination_lng' => $to->longitude,
            'cargo_type' => $type, 'total_weight_kg' => $data['weight_kg'], 'total_volume_cbm' => $data['volume_cbm'],
            'declared_goods_value' => $data['declared_value_idr'], 'currency' => 'IDR',
            'recipient_email' => ($data['recipient_email'] ?? null) ?: null,
            'recipient_phone' => ($data['recipient_phone'] ?? null) ?: null,
        ];
        $item = [
            'item_name' => $data['commodity'], 'hs_code' => $data['hs_code'], 'package_type' => 'CARTON',
            'quantity' => 1, 'weight_kg' => $data['weight_kg'], 'volume_cbm' => $data['volume_cbm'],
            'is_dangerous_good' => $isHazmat,
        ];

        return [$from, $to, $plan, $cargo, $item, collect($findings)->where('action', 'WARN_REQUIRE_DOC')->pluck('reason')->all()];
    }
}
