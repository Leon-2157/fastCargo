<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsShipmentLeg;
use Carbon\CarbonInterface;

class HubDemurrageCalculator
{
    public function forBooking(OpsCargoBooking $booking): ?array
    {
        if (in_array($booking->cargo_status, [OpsCargoBooking::STATUS_DELIVERED, OpsCargoBooking::STATUS_CANCELLED], true)) {
            return null;
        }

        $booking->loadMissing('shipmentLegs');
        $legs = $booking->shipmentLegs->sortBy('sequence_order');
        $arrival = $legs->filter(fn (OpsShipmentLeg $leg) => $leg->leg_type !== OpsShipmentLeg::TYPE_LAST_MILE
            && ($leg->arrived_at_hub_at || $leg->arrived_at))->last();
        if (! $arrival) {
            return null;
        }

        $next = $legs->first(fn (OpsShipmentLeg $leg) => $leg->sequence_order > $arrival->sequence_order);
        $end = $next?->departed_at ?? $next?->completed_at;
        if (! $end && $booking->cargo_status === OpsCargoBooking::STATUS_FAILED) {
            $end = $booking->updated_at;
        }

        return $this->calculate($arrival->arrived_at_hub_at ?? $arrival->arrived_at, $end);
    }

    public function calculate(CarbonInterface $arrival, ?CarbonInterface $end = null): array
    {
        $free = max(0, (int) AdmSystemSetting::get('free_storage_days', 3));
        $dailyRate = max(0, (float) AdmSystemSetting::get('demurrage_daily_rate_idr', 50000));
        $days = (int) ceil(max(0, $arrival->diffInSeconds($end ?? now(), false)) / 86400);
        $overdue = max(0, $days - $free);

        return ['day' => max(1, $days), 'free_days' => $free, 'overdue_days' => $overdue, 'amount_idr' => round($dailyRate * $overdue, 2)];
    }
}
