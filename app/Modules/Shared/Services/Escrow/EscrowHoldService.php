<?php

namespace App\Modules\Shared\Services\Escrow;

use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmInvoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class EscrowHoldService
{
    public function fundEscrowFromPaidInvoice(AdmInvoice $invoice): ?AdmEscrowLedger
    {
        $total = (float) $invoice->total_invoice_amount + (float) $invoice->credit_used_idr;
        if (! $invoice->cargo_booking_id || $total <= 0) {
            return null;
        }

        return DB::transaction(function () use ($invoice, $total) {
            $existing = AdmEscrowLedger::where('cargo_booking_id', $invoice->cargo_booking_id)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing;
            }

            $percentages = EscrowPolicy::percentages(EscrowPolicy::MILESTONES);
            $m1 = round($total * (float) $percentages['escrow_milestone_1_percent'] / 100, 2);
            $m2 = min(round($total - $m1, 2), round($total * (float) $percentages['escrow_milestone_2_percent'] / 100, 2));
            $m3 = round($total - $m1 - $m2, 2);

            $escrow = AdmEscrowLedger::updateOrCreate(
                ['cargo_booking_id' => $invoice->cargo_booking_id],
                [
                    'total_paid_amount' => $total,
                    'milestone_1_pickup_amount' => $m1,
                    'milestone_2_sailing_amount' => $m2,
                    'milestone_3_delivered_amount' => $m3,
                    'escrow_status' => AdmEscrowLedger::STATUS_HELD_IN_ESCROW,
                ]
            );

            Log::info('Escrow ledger successfully funded from settled invoice', [
                'invoice_id' => $invoice->id,
                'booking_id' => $invoice->cargo_booking_id,
                'total_amount' => $total,
            ]);

            return $escrow;
        });
    }
}
