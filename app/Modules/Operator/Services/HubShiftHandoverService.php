<?php

namespace App\Modules\Operator\Services;

use App\Modules\Shared\Models\HubShiftHandover;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;

class HubShiftHandoverService
{
    public function snapshot(string $hub): array
    {
        $legs = OpsShipmentLeg::where(fn ($query) => $query->where('from_hub_id', $hub)->orWhere('to_hub_id', $hub));

        return [
            'pending_legs_count' => (clone $legs)->whereIn('status', ['PENDING', 'ASSIGNED', 'ARRIVED_HUB'])->count(),
            'open_manifests_count' => OpsManifest::where('origin_port_id', $hub)->whereIn('status', OpsManifest::LOADING_STATUSES)->count(),
            'customs_hold_count' => $legs->where('customs_status', 'CUSTOMS_HOLD')->count(),
        ];
    }

    public function record(OpsOperatorProfile $profile, ?string $notes): HubShiftHandover
    {
        return HubShiftHandover::create([
            'hub_id' => $profile->assigned_hub_id,
            'user_id' => $profile->user_id,
            'shift_ended_at' => now(),
            'handover_notes' => $notes,
            ...$this->snapshot($profile->assigned_hub_id),
        ]);
    }
}
