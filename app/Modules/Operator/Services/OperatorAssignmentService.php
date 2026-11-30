<?php

namespace App\Modules\Operator\Services;

use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\Port;

class OperatorAssignmentService
{
    public function resolveAssigneeForHub(string $hubId): ?OpsOperatorProfile
    {
        $hub = Port::activeApproved()->find($hubId);
        if ($hub === null) {
            return null;
        }

        return OpsOperatorProfile::query()
            ->where('country_code', strtoupper((string) $hub->country_code))
            ->where('is_on_duty', true)
            ->whereHas('user', fn ($q) => $q->where('status', 'ACTIVE'))
            ->orderBy('kpi_rating', 'desc')
            ->lockForUpdate()
            ->first();
    }
}
