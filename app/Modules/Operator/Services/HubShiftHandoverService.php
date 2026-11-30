<?php

namespace App\Modules\Operator\Services;

use App\Modules\Shared\Models\HubShiftHandover;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\Port;

class HubShiftHandoverService
{
    private const TERMINAL_BOOKING_STATUSES = [
        OpsCargoBooking::STATUS_DELIVERED,
        OpsCargoBooking::STATUS_CANCELLED,
        OpsCargoBooking::STATUS_FAILED,
    ];

    private const TERMINAL_LEG_STATUSES = [
        OpsShipmentLeg::STATUS_COMPLETED,
        OpsShipmentLeg::STATUS_FAILED,
        OpsShipmentLeg::STATUS_CANCELLED,
    ];

    public function snapshot(string $hub): array
    {
        $legs = OpsShipmentLeg::query()
            ->where(fn ($query) => $query->where('from_hub_id', $hub)->orWhere('to_hub_id', $hub))
            ->whereNotIn('status', self::TERMINAL_LEG_STATUSES)
            ->whereHas('cargoBooking', fn ($query) => $query->whereNotIn('cargo_status', self::TERMINAL_BOOKING_STATUSES));

        return [
            'pending_legs_count' => (clone $legs)->whereIn('status', [
                OpsShipmentLeg::STATUS_PENDING,
                OpsShipmentLeg::STATUS_ASSIGNED,
                OpsShipmentLeg::STATUS_ARRIVED_HUB,
            ])->count(),
            'open_manifests_count' => OpsManifest::where('origin_port_id', $hub)->whereIn('status', OpsManifest::LOADING_STATUSES)->count(),
            'customs_hold_count' => (clone $legs)->where('customs_status', 'CUSTOMS_HOLD')->count(),
        ];
    }

    public function snapshotForCountry(string $countryCode): array
    {
        $cc = strtoupper(trim($countryCode));
        $hubIds = Port::where('country_code', $cc)->pluck('id')->all();
        if ($hubIds === []) {
            return [
                'pending_legs_count' => 0,
                'open_manifests_count' => 0,
                'customs_hold_count' => 0,
            ];
        }

        $legs = OpsShipmentLeg::query()
            ->where(fn ($query) => $query->whereIn('from_hub_id', $hubIds)->orWhereIn('to_hub_id', $hubIds))
            ->whereNotIn('status', self::TERMINAL_LEG_STATUSES)
            ->whereHas('cargoBooking', fn ($query) => $query->whereNotIn('cargo_status', self::TERMINAL_BOOKING_STATUSES));

        return [
            'pending_legs_count' => (clone $legs)->whereIn('status', [
                OpsShipmentLeg::STATUS_PENDING,
                OpsShipmentLeg::STATUS_ASSIGNED,
                OpsShipmentLeg::STATUS_ARRIVED_HUB,
            ])->count(),
            'open_manifests_count' => OpsManifest::whereIn('origin_port_id', $hubIds)->whereIn('status', OpsManifest::LOADING_STATUSES)->count(),
            'customs_hold_count' => (clone $legs)->where('customs_status', 'CUSTOMS_HOLD')->count(),
        ];
    }

    public function resolvePrimaryHubId(string $countryCode): ?string
    {
        $cc = strtoupper(trim($countryCode));

        return Port::where('country_code', $cc)
            ->orderByRaw("CASE WHEN hub_tier = 'GATEWAY' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->value('id');
    }

    public function record(OpsOperatorProfile $profile, ?string $notes): ?HubShiftHandover
    {
        return $this->recordForCountry($profile, $notes);
    }

    public function recordForCountry(OpsOperatorProfile $profile, ?string $notes): ?HubShiftHandover
    {
        $cc = strtoupper(trim((string) ($profile->country_code ?? '')));
        $hubId = $profile->assigned_hub_id ?: ($cc !== '' ? $this->resolvePrimaryHubId($cc) : null);
        if (! $hubId) {
            return null;
        }

        $metrics = $cc !== '' ? $this->snapshotForCountry($cc) : $this->snapshot($hubId);

        return HubShiftHandover::create([
            'hub_id' => $hubId,
            'user_id' => $profile->user_id,
            'shift_ended_at' => now(),
            'handover_notes' => $notes,
            ...$metrics,
        ]);
    }
}
