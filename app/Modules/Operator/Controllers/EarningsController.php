<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmLegPayout;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Services\Escrow\EscrowPolicy;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Routing\Controller;

class EarningsController extends Controller
{
    public function index(Request $request): View
    {
        $profile = $request->user('operator')->operatorProfile;
        abort_unless($profile?->isCountryOperator(), 403);

        $query = AdmLegPayout::where('operator_profile_id', $profile->id)
            ->where(fn ($payout) => $payout->whereNotNull('disbursed_at')
                ->orWhereDoesntHave('cargoBooking.escrowLedger', fn ($ledger) => $ledger->where('escrow_status', AdmEscrowLedger::STATUS_REFUNDED)));
        $ready = (clone $query)->whereNull('disbursed_at')->whereNotNull('settled_at')
            ->whereHas('cargoBooking.escrowLedger', fn ($ledger) => $ledger->whereIn('escrow_status', [
                AdmEscrowLedger::STATUS_FULLY_SETTLED,
                AdmEscrowLedger::STATUS_PARTIAL_REFUNDED,
            ]));

        $pendingAllocation = 0.0;
        $pendingLegs = OpsShipmentLeg::query()
            ->where(fn ($legs) => $legs->where('assigned_operator_id', $profile->id)
                ->orWhere(fn ($unassigned) => $unassigned->whereNull('assigned_operator_id')
                    ->whereHas('fromHub', fn ($hub) => $hub->where('country_code', $profile->country_code))))
            ->whereNotIn('status', [OpsShipmentLeg::STATUS_CANCELLED, OpsShipmentLeg::STATUS_FAILED])
            ->whereDoesntHave('legPayout')
            ->whereHas('cargoBooking.escrowLedger', fn ($ledger) => $ledger->whereIn('escrow_status', [
                AdmEscrowLedger::STATUS_HELD_IN_ESCROW,
                AdmEscrowLedger::STATUS_PARTIALLY_RELEASED,
                AdmEscrowLedger::STATUS_DISPUTE_FROZEN,
            ]))
            ->with([
                'cargoBooking' => fn ($bookings) => $bookings->withCount('shipmentLegs')->withSum('shipmentLegs', 'leg_fee_idr'),
                'cargoBooking.escrowLedger',
                'fromHub',
                'toHub',
            ])
            ->orderByDesc('created_at')
            ->orderBy('sequence_order')
            ->get();

        $operatorShare = (float) EscrowPolicy::percentages(EscrowPolicy::FEES)['operator_pool_percent'] / 100;
        $pendingLegEntries = $pendingLegs->map(function (OpsShipmentLeg $leg) use (&$pendingAllocation, $operatorShare): object {
            $booking = $leg->cargoBooking;
            $totalFees = (float) $booking->shipment_legs_sum_leg_fee_idr;
            $ratio = $totalFees > 0 ? (float) $leg->leg_fee_idr / $totalFees : 1 / max(1, $booking->shipment_legs_count);
            $estimatedAmount = round($ratio * (float) $booking->escrowLedger->total_paid_amount * $operatorShare, 2);
            $pendingAllocation += $estimatedAmount;

            return (object) [
                'source' => 'pending_leg',
                'cargoBooking' => $booking,
                'shipmentLeg' => $leg,
                'escrowLedger' => $booking->escrowLedger,
                'payout_amount_idr' => $estimatedAmount,
                'weight_ratio' => $ratio,
                'settled_at' => null,
                'disbursed_at' => null,
                'disbursement_reference' => null,
                'state' => 'HELD',
            ];
        });

        $payoutEntries = (clone $query)
            ->with(['cargoBooking.escrowLedger', 'shipmentLeg.fromHub', 'shipmentLeg.toHub'])
            ->latest('settled_at')
            ->orderBy('id')
            ->get()
            ->map(function (AdmLegPayout $payout): object {
                $escrowLedger = $payout->cargoBooking?->escrowLedger;

                return (object) [
                    'source' => 'leg_payout',
                    'cargoBooking' => $payout->cargoBooking,
                    'shipmentLeg' => $payout->shipmentLeg,
                    'escrowLedger' => $escrowLedger,
                    'payout_amount_idr' => $payout->payout_amount_idr,
                    'weight_ratio' => $payout->weight_ratio,
                    'settled_at' => $payout->settled_at,
                    'disbursed_at' => $payout->disbursed_at,
                    'disbursement_reference' => $payout->disbursement_reference,
                    'state' => $payout->payoutState($escrowLedger),
                ];
            });

        $term = trim((string) $request->query('q', ''));
        $combinedLedger = $pendingLegEntries->concat($payoutEntries)
            ->filter(fn (object $entry): bool => $term === '' || str_contains(mb_strtolower(implode(' ', [
                $entry->cargoBooking?->tracking_number, $entry->shipmentLeg?->from_hub_id,
                $entry->shipmentLeg?->to_hub_id, $entry->disbursement_reference,
            ])), mb_strtolower($term)))->values();
        $bucketCounts = [
            'all' => $combinedLedger->count(),
            'ready' => $combinedLedger->filter(fn (object $entry): bool => $entry->state === 'READY')->count(),
            'disbursed' => $combinedLedger->filter(fn (object $entry): bool => $entry->state === 'DISBURSED')->count(),
            'held' => $combinedLedger->filter(fn (object $entry): bool => $entry->state === 'HELD')->count(),
        ];

        $requestedBucket = $request->query('bucket');
        $activeBucket = in_array($requestedBucket, ['all', 'ready', 'disbursed', 'held'], true)
            ? $requestedBucket
            : 'all';

        $filteredLedger = $activeBucket === 'all'
            ? $combinedLedger
            : $combinedLedger->filter(fn (object $entry): bool => $entry->state === strtoupper($activeBucket))->values();

        $perPage = 20;
        $currentPage = Paginator::resolveCurrentPage();
        $paginatedLedger = new LengthAwarePaginator(
            $filteredLedger->forPage($currentPage, $perPage)->values(),
            $filteredLedger->count(),
            $perPage,
            $currentPage,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        $readyToPay = (float) $ready->sum('payout_amount_idr');

        return view('operator.earnings.index', [
            'role' => 'operator',
            'hasPayoutAccount' => filled($profile->payout_account),
            'pendingEscrow' => $pendingAllocation + (float) (clone $query)->whereNull('disbursed_at')->sum('payout_amount_idr') - $readyToPay,
            'readyToPay' => $readyToPay,
            'disbursed' => (float) (clone $query)->whereNotNull('disbursed_at')->sum('payout_amount_idr'),
            'payouts' => $paginatedLedger,
            'bucketCounts' => $bucketCounts,
            'activeBucket' => $activeBucket,
            'term' => $term,
        ]);
    }
}
