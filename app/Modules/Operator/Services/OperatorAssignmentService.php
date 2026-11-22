<?php

namespace App\Modules\Operator\Services;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OperatorAssignmentService
{
    public function resolveAssigneeForHub(string $hubId): ?OpsOperatorProfile
    {
        $pjh = OpsOperatorProfile::query()
            ->where('scope_level', OpsOperatorProfile::SCOPE_HUB_OPERATOR)
            ->where('assigned_hub_id', $hubId)
            ->where('is_on_duty', true)
            ->whereHas('user', fn ($q) => $q->where('status', 'ACTIVE'))
            ->withCount([
                'cargoBookings as active_bookings_count' => fn ($q) => $q->whereIn('cargo_status', [
                    OpsCargoBooking::STATUS_DRAFT,
                    OpsCargoBooking::STATUS_BOOKED,
                    OpsCargoBooking::STATUS_GATE_IN,
                    OpsCargoBooking::STATUS_SAILING,
                ]),
            ])
            ->orderBy('active_bookings_count', 'asc')
            ->orderBy('kpi_rating', 'desc')
            ->lockForUpdate()
            ->first();

        if ($pjh !== null) {
            return $pjh;
        }

        $hub = Port::activeApproved()->find($hubId);
        if ($hub === null) {
            return null;
        }

        return OpsOperatorProfile::query()
            ->where('scope_level', OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR)
            ->where('country_code', strtoupper($hub->country_code))
            ->where('is_on_duty', true)
            ->whereHas('user', fn ($q) => $q->where('status', 'ACTIVE'))
            ->orderBy('kpi_rating', 'desc')
            ->lockForUpdate()
            ->first();
    }

    /**
     * Transfer pending/assigned fallback work from Country Operator to an active Hub Officer (Opsi A).
     * In-transit+ shipments stay with the Country Operator for audit and payout consistency.
     */
    public function transferFallbackWorkToHubOperator(OpsOperatorProfile $hubOperator): int
    {
        if (
            $hubOperator->scope_level !== OpsOperatorProfile::SCOPE_HUB_OPERATOR
            || ! $hubOperator->is_on_duty
            || empty($hubOperator->assigned_hub_id)
        ) {
            return 0;
        }

        $hubOperator->loadMissing('user');
        if ($hubOperator->user?->status !== 'ACTIVE') {
            return 0;
        }

        $hubId = $hubOperator->assigned_hub_id;

        return DB::transaction(function () use ($hubOperator, $hubId): int {
            $countryOpIds = OpsOperatorProfile::query()
                ->where('scope_level', OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR)
                ->pluck('id')
                ->all();

            $bookingQuery = OpsCargoBooking::query()
                ->whereIn('cargo_status', [OpsCargoBooking::STATUS_DRAFT, OpsCargoBooking::STATUS_BOOKED])
                ->where(function ($q) use ($countryOpIds): void {
                    $q->whereNull('assigned_operator_id');
                    if ($countryOpIds !== []) {
                        $q->orWhereIn('assigned_operator_id', $countryOpIds);
                    }
                })
                ->where(function ($q) use ($hubId): void {
                    $q->whereHas('route', fn ($rq) => $rq->where('origin_port_id', $hubId));
                    if (Schema::hasColumn('ops_cargo_bookings', 'origin_hub_id')) {
                        $q->orWhere('origin_hub_id', $hubId);
                    }
                });

            $bookingCount = $bookingQuery->lockForUpdate()->update([
                'assigned_operator_id' => $hubOperator->id,
            ]);

            $legCount = 0;
            if (Schema::hasTable('ops_shipment_legs')) {
                $legQuery = DB::table('ops_shipment_legs')
                    ->where('from_hub_id', $hubId)
                    ->whereIn('status', ['PENDING', 'ASSIGNED'])
                    ->where(function ($q) use ($countryOpIds): void {
                        $q->whereNull('assigned_operator_id');
                        if ($countryOpIds !== []) {
                            $q->orWhereIn('assigned_operator_id', $countryOpIds);
                        }
                    });

                $legCount = $legQuery->update([
                    'assigned_operator_id' => $hubOperator->id,
                    'status' => 'ASSIGNED',
                    'updated_at' => now(),
                ]);
            }

            $totalTransferred = $bookingCount + $legCount;
            if ($totalTransferred > 0) {
                AuditLogService::record(
                    'FALLBACK_AUTO_TRANSFERRED',
                    'ops_operator_profiles',
                    (string) $hubOperator->id,
                    ['hub_id' => $hubId],
                    [
                        'hub_id' => $hubId,
                        'bookings_transferred' => $bookingCount,
                        'legs_transferred' => $legCount,
                    ],
                    null,
                    $hubOperator->user,
                    'OPERATOR'
                );
            }

            return $totalTransferred;
        });
    }
}
