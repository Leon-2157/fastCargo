<?php

namespace App\Modules\Operator\Services;

use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\AuditLogService;

class ManifestSchedule
{
    public function allocate(OpsShipmentLeg $leg, OpsManifest $manifest, User $actor): void
    {
        if ($leg->status === OpsShipmentLeg::STATUS_PENDING) {
            $leg->status = OpsShipmentLeg::STATUS_ASSIGNED;
        }

        $this->confirm($leg, $manifest, $actor);
    }

    // Call inside the manifest transaction with the leg locked.
    public function confirm(OpsShipmentLeg $leg, ?OpsManifest $manifest, User $actor, ?OpsManifest $previous = null): void
    {
        $before = $this->schedule($leg, $previous ?? $leg->manifest);
        $leg->manifest_id = $manifest?->id;

        if ($leg->isLocalDeliveryStep() || $leg->departed_at) {
            $leg->save();

            return;
        }

        $departure = $manifest?->plannedDeparture();
        $leg->fill([
            'expected_departure_at' => $departure,
            'original_expected_departure_at' => $leg->original_expected_departure_at ?? $departure,
            'scheduled_arrival_at' => $manifest?->plannedArrival(),
        ])->save();

        $after = $this->schedule($leg, $manifest);
        if ($before !== $after) {
            AuditLogService::record('LEG_MANIFEST_SCHEDULE_CHANGED', 'OpsShipmentLeg', $leg->id, $before, $after,
                actor: $actor, actorType: 'OPERATOR');
        }
    }

    private function schedule(OpsShipmentLeg $leg, ?OpsManifest $manifest): array
    {
        return [
            'manifest_id' => $leg->manifest_id,
            'source' => $leg->expected_departure_at ? 'manifest' : ($manifest?->plannedDeparture() ? 'legacy_manifest' : null),
            'expected_departure_at' => ($leg->expected_departure_at ?? $manifest?->plannedDeparture())?->toIso8601String(),
            'scheduled_arrival_at' => ($leg->scheduled_arrival_at ?? $manifest?->plannedArrival())?->toIso8601String(),
        ];
    }
}
