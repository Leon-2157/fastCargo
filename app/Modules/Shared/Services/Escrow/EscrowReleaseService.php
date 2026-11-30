<?php

namespace App\Modules\Shared\Services\Escrow;

use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmLegPayout;
use App\Modules\Shared\Models\AdmRevenueSplit;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsShipmentLeg;
use Illuminate\Support\Facades\Log;

class EscrowReleaseService
{
    public function checkAndReleaseMilestone(OpsCargoBooking $booking, string $triggerStatus): ?AdmEscrowLedger
    {
        $escrow = AdmEscrowLedger::where('cargo_booking_id', $booking->id)->first();
        if (! $escrow) {
            return null;
        }

        if ($escrow->isFrozenOrRefunded()) {
            Log::warning('Escrow milestone release skipped: Escrow is FROZEN or REFUNDED', [
                'booking_id' => $booking->id,
                'escrow_id' => $escrow->id,
                'escrow_status' => $escrow->escrow_status,
            ]);

            return $escrow;
        }

        if (in_array($booking->cargo_status, [
            OpsCargoBooking::STATUS_FAILED,
            OpsCargoBooking::STATUS_CANCELLED,
            OpsCargoBooking::STATUS_WEATHER_HOLD,
            OpsCargoBooking::STATUS_CLAIM_HOLD,
        ], true)) {
            Log::warning('Escrow milestone release skipped: Booking is halted or failed', [
                'booking_id' => $booking->id,
                'cargo_status' => $booking->cargo_status,
            ]);

            return $escrow;
        }

        $now = now();
        $statusUpper = strtoupper($triggerStatus);
        $dirty = false;

        // Release 30% upon terminal Gate-In or later milestones.
        if (in_array($statusUpper, ['GATE_IN', 'CUSTOMS_INSPECTION', 'SAILING', 'IN_TRANSIT', 'DELIVERED'], true)) {
            if ($escrow->milestone_1_released_at === null) {
                $escrow->milestone_1_released_at = $now;
                $escrow->escrow_status = AdmEscrowLedger::STATUS_PARTIALLY_RELEASED;
                $dirty = true;
                Log::info('Escrow Milestone 1 (30% Terminal Gate-In) released to operator pool', ['booking_id' => $booking->id]);
            }
        }

        // Release 40% upon vessel/fleet departure or delivery.
        if (in_array($statusUpper, ['SAILING', 'IN_TRANSIT', 'DELIVERED'], true)) {
            if ($escrow->milestone_2_released_at === null) {
                $escrow->milestone_2_released_at = $now;
                $escrow->escrow_status = AdmEscrowLedger::STATUS_PARTIALLY_RELEASED;
                $dirty = true;
                Log::info('Escrow Milestone 2 (40% Sailing Departure) released to operator pool', ['booking_id' => $booking->id]);
            }
        }

        // Release final 30% and settle revenue split upon ePOD delivery confirmation.
        if ($statusUpper === 'DELIVERED' && $escrow->milestone_3_released_at === null) {
            $escrow->milestone_3_released_at = $now;
            $escrow->escrow_status = AdmEscrowLedger::STATUS_FULLY_SETTLED;
            $dirty = true;
            Log::info('Escrow Milestone 3 (30% ePOD Delivered) fully settled', ['booking_id' => $booking->id]);

            $this->executeRevenueSplit($booking, (float) $escrow->total_paid_amount);
        }

        if ($dirty) {
            $escrow->save();
        }

        return $escrow;
    }

    /**
     * Evaluate multi-leg milestone triggers (30% Gate-In / 40% Linehaul or Same-Hub Dispatch / 30% Delivered).
     */
    public function syncFromLegProgress(OpsCargoBooking $booking, OpsShipmentLeg $leg): ?AdmEscrowLedger
    {
        $booking->loadMissing('shipmentLegs');

        if (
            in_array($leg->leg_type, [OpsShipmentLeg::TYPE_FIRST_MILE], true)
            && in_array($leg->status, [OpsShipmentLeg::STATUS_ARRIVED_HUB, OpsShipmentLeg::STATUS_HANDED_OVER, OpsShipmentLeg::STATUS_COMPLETED], true)
        ) {
            return $this->checkAndReleaseMilestone($booking, 'GATE_IN');
        }

        // Release final 30% + 78% leg payouts before Milestone 2 check so Same-Hub LAST_MILE completion never stops at IN_TRANSIT.
        if ($leg->leg_type === OpsShipmentLeg::TYPE_LAST_MILE && $leg->status === OpsShipmentLeg::STATUS_COMPLETED) {
            return $this->checkAndReleaseMilestone($booking, 'DELIVERED');
        }

        $hasLinehaulOrFeeder = $booking->shipmentLegs->contains(
            fn (OpsShipmentLeg $item): bool => in_array($item->leg_type, [
                OpsShipmentLeg::TYPE_FEEDER,
                OpsShipmentLeg::TYPE_DOMESTIC_LINEHAUL,
                OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL,
            ], true)
        );

        // Same-Hub shipments release Milestone 2 (40%) when final delivery dispatches (no ship SAILING event exists).
        $isMilestone2Leg = $hasLinehaulOrFeeder
            ? in_array($leg->leg_type, [
                OpsShipmentLeg::TYPE_FEEDER,
                OpsShipmentLeg::TYPE_DOMESTIC_LINEHAUL,
                OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL,
            ], true)
            : $leg->leg_type === OpsShipmentLeg::TYPE_LAST_MILE;

        if ($isMilestone2Leg && in_array($leg->status, [
            OpsShipmentLeg::STATUS_IN_TRANSIT,
            OpsShipmentLeg::STATUS_ARRIVED_HUB,
            OpsShipmentLeg::STATUS_HANDED_OVER,
            OpsShipmentLeg::STATUS_COMPLETED,
        ], true)) {
            return $this->checkAndReleaseMilestone($booking, 'IN_TRANSIT');
        }

        return AdmEscrowLedger::where('cargo_booking_id', $booking->id)->first();
    }

    /**
     * Persist the 12% platform / 10% tax / 78% operator revenue split and distribute leg payouts on settlement.
     */
    public function executeRevenueSplit(OpsCargoBooking $booking, float $totalPaid): AdmRevenueSplit
    {
        $percentages = EscrowPolicy::percentages(EscrowPolicy::FEES);
        $platformFee = round($totalPaid * (float) $percentages['platform_fee_percent'] / 100, 2);
        $taxAndPort = min(round($totalPaid - $platformFee, 2), round($totalPaid * (float) $percentages['port_dues_percent'] / 100, 2));
        $operatorShare = round($totalPaid - $platformFee - $taxAndPort, 2);
        $netProfit = round($platformFee * 0.75, 2);

        $split = AdmRevenueSplit::updateOrCreate(
            ['cargo_booking_id' => $booking->id],
            [
                'platform_fee_amount' => $platformFee,
                'operator_share_amount' => $operatorShare,
                'tax_and_port_dues' => $taxAndPort,
                'net_platform_profit' => $netProfit,
            ]
        );

        $this->distributeLegPayouts($booking, $operatorShare);

        return $split;
    }

    /**
     * Distribute the 78% operator pool proportionally across shipment legs with exact last-leg rounding adjustment.
     */
    public function distributeLegPayouts(OpsCargoBooking $booking, float $operatorPoolTotal): void
    {
        $legs = $booking->shipmentLegs()->orderBy('sequence_order')->get();
        if ($legs->isEmpty() || $operatorPoolTotal <= 0) {
            return;
        }

        $totalLegFees = (float) $legs->sum('leg_fee_idr');
        $legCount = $legs->count();
        $allocatedSum = 0.0;
        $now = now();

        foreach ($legs->values() as $index => $leg) {
            $isLast = ($index === $legCount - 1);
            $ratio = $totalLegFees > 0
                ? ((float) $leg->leg_fee_idr / $totalLegFees)
                : (1.0 / $legCount);

            if ($isLast) {
                $amount = round($operatorPoolTotal - $allocatedSum, 2);
            } else {
                $amount = round($operatorPoolTotal * $ratio, 2);
                $allocatedSum = round($allocatedSum + $amount, 2);
            }

            if (AdmLegPayout::where('shipment_leg_id', $leg->id)->whereNotNull('disbursed_at')->exists()) {
                continue;
            }

            AdmLegPayout::updateOrCreate(
                ['shipment_leg_id' => $leg->id],
                [
                    'cargo_booking_id' => $booking->id,
                    'operator_profile_id' => $leg->assigned_operator_id ?? $booking->assigned_operator_id,
                    'payout_amount_idr' => $amount,
                    'weight_ratio' => round($ratio, 6),
                    'settled_at' => $now,
                ]
            );
        }
    }
}
