<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmLegPayout;
use App\Modules\Shared\Models\OpsShipmentLeg;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class EarningsController extends Controller
{
    public function index(Request $request): View
    {
        $profile = $request->user('operator')->operatorProfile;
        abort_unless($profile?->isHubOperator() || $profile?->isCountryOperator(), 403);

        $query = AdmLegPayout::where('operator_profile_id', $profile->id);
        $ready = (clone $query)->whereNull('disbursed_at')->whereNotNull('settled_at')
            ->whereHas('cargoBooking.escrowLedger', fn ($ledger) => $ledger->whereIn('escrow_status', [
                AdmEscrowLedger::STATUS_FULLY_SETTLED,
                AdmEscrowLedger::STATUS_PARTIAL_REFUNDED,
            ]));

        $pendingAllocation = 0.0;
        $pendingLegs = OpsShipmentLeg::query()->where('assigned_operator_id', $profile->id)
            ->whereNotIn('status', [OpsShipmentLeg::STATUS_CANCELLED, OpsShipmentLeg::STATUS_FAILED])
            ->whereDoesntHave('legPayout')->whereHas('cargoBooking.escrowLedger', fn ($ledger) => $ledger->whereIn('escrow_status', [
                AdmEscrowLedger::STATUS_HELD_IN_ESCROW,
                AdmEscrowLedger::STATUS_PARTIALLY_RELEASED,
                AdmEscrowLedger::STATUS_DISPUTE_FROZEN,
            ]))->with(['cargoBooking.escrowLedger', 'cargoBooking.shipmentLegs'])->lazyById();
        foreach ($pendingLegs as $leg) {
            $members = $leg->cargoBooking->shipmentLegs;
            $totalFees = (float) $members->sum('leg_fee_idr');
            $ratio = $totalFees > 0 ? (float) $leg->leg_fee_idr / $totalFees : 1 / $members->count();
            $pendingAllocation += round($ratio * (float) $leg->cargoBooking->escrowLedger->total_paid_amount * 0.78, 2);
        }

        $readyToPay = (float) $ready->sum('payout_amount_idr');

        return view('operator.earnings.index', [
            'role' => 'operator',
            'pendingEscrow' => $pendingAllocation + (float) (clone $query)->whereNull('disbursed_at')->sum('payout_amount_idr') - $readyToPay,
            'readyToPay' => $readyToPay,
            'disbursed' => (float) (clone $query)->whereNotNull('disbursed_at')->sum('payout_amount_idr'),
            'payouts' => $query->with(['cargoBooking.escrowLedger', 'shipmentLeg.fromHub', 'shipmentLeg.toHub'])
                ->latest('settled_at')->orderBy('id')->paginate(20),
        ]);
    }
}
