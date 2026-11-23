<?php

namespace App\Modules\Admin\Controllers;

use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\AdmLegPayout;
use App\Modules\Shared\Models\AdmRevenueSplit;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\EscrowSettlementService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceController extends Controller
{
    public function __construct(
        private readonly EscrowSettlementService $escrowService
    ) {}

    /**
     * Financial cockpit & turnover metrics.
     */
    public function index(Request $request): View
    {
        $totalPaid = (float) AdmInvoice::where('payment_status', AdmInvoice::STATUS_PAID_SETTLED)->sum('total_invoice_amount');
        $totalUnpaid = (float) AdmInvoice::whereIn('payment_status', [AdmInvoice::STATUS_UNPAID, 'PENDING', AdmInvoice::STATUS_OVERDUE])->sum('total_invoice_amount');
        $totalRefunded = (float) AdmEscrowLedger::sum('refunded_amount');
        $totalDemurrage = (float) AdmEscrowLedger::sum('demurrage_amount');
        $totalEscrow = (float) AdmEscrowLedger::whereNotIn('escrow_status', [
            AdmEscrowLedger::STATUS_REFUNDED,
            AdmEscrowLedger::STATUS_PARTIAL_REFUNDED,
            'PARTIALLY_REFUNDED',
        ])->sum('total_paid_amount');

        $platformCut = round($totalPaid * 0.12, 2); // 12% Platform Revenue Fee
        $operatorPool = round(($totalPaid * 0.78) + $totalDemurrage, 2); // 78% Operator Haulage Share + Demurrage
        $portDues = round($totalPaid * 0.10, 2); // 10% Tax & Port Dues

        $recentTransactions = PaymentTransaction::with(['invoice.user'])
            ->latest()
            ->take(10)
            ->get();

        $escrowLedgers = AdmEscrowLedger::with(['cargoBooking.shipper'])->latest()->take(15)->get();
        $legPayouts = AdmLegPayout::with(['cargoBooking.escrowLedger', 'shipmentLeg', 'operatorProfile.user'])->latest()->take(15)->get();
        $revenueSplits = AdmRevenueSplit::with(['cargoBooking'])->latest()->take(15)->get();

        return view('admin.escrow_ledgers.index', [
            'role' => 'admin',
            'totalPaid' => $totalPaid,
            'totalUnpaid' => $totalUnpaid,
            'totalRefunded' => $totalRefunded,
            'totalDemurrage' => $totalDemurrage,
            'totalEscrow' => $totalEscrow,
            'platformCut' => $platformCut,
            'operatorPool' => $operatorPool,
            'portDues' => $portDues,
            'recentTransactions' => $recentTransactions,
            'escrowLedgers' => $escrowLedgers,
            'legPayouts' => $legPayouts,
            'revenueSplits' => $revenueSplits,
        ]);
    }

    /**
     * Escrow ledger monitoring.
     */
    public function escrow(Request $request): View
    {
        $escrows = AdmEscrowLedger::with([
            'cargoBooking.route',
            'cargoBooking.shipper',
            'cargoBooking.revenueSplit',
            'legPayouts.shipmentLeg',
            'legPayouts.operatorProfile.user',
        ])
            ->latest()
            ->paginate(15);

        return view('admin.escrow_ledgers.escrow', [
            'role' => 'admin',
            'escrows' => $escrows,
        ]);
    }

    /**
     * Manually release an escrow milestone with strict sequential validation (1 -> 2 -> 3).
     */
    public function releaseEscrow(Request $request, string $id): RedirectResponse
    {
        $validated = $request->validate([
            'milestone' => ['required', 'integer', 'in:1,2,3'],
        ]);

        $escrow = AdmEscrowLedger::with('cargoBooking')->findOrFail($id);
        $milestone = (int) $validated['milestone'];

        if ($escrow->isFrozenOrRefunded()) {
            return back()->with('error', "Cannot release milestone while escrow ledger is {$escrow->escrow_status}.");
        }

        $before = [
            'escrow_status' => $escrow->escrow_status,
            'milestone_1_released_at' => $escrow->milestone_1_released_at?->toIso8601String(),
            'milestone_2_released_at' => $escrow->milestone_2_released_at?->toIso8601String(),
            'milestone_3_released_at' => $escrow->milestone_3_released_at?->toIso8601String(),
        ];

        if ($milestone === 1) {
            if ($escrow->milestone_1_released_at !== null) {
                return back()->with('info', 'Escrow Milestone 1 has already been released.');
            }
            $escrow->update([
                'milestone_1_released_at' => now(),
                'escrow_status' => AdmEscrowLedger::STATUS_PARTIALLY_RELEASED,
            ]);
        } elseif ($milestone === 2) {
            if ($escrow->milestone_1_released_at === null) {
                return back()->with('warning', 'Sequential Release Policy: Milestone 1 (30% Gate-In) must be released before Milestone 2 (40% Sailing).');
            }
            if ($escrow->milestone_2_released_at !== null) {
                return back()->with('info', 'Escrow Milestone 2 has already been released.');
            }
            $escrow->update([
                'milestone_2_released_at' => now(),
                'escrow_status' => AdmEscrowLedger::STATUS_PARTIALLY_RELEASED,
            ]);
        } elseif ($milestone === 3) {
            if ($escrow->milestone_1_released_at === null || $escrow->milestone_2_released_at === null) {
                return back()->with('warning', 'Sequential Release Policy: Milestones 1 and 2 must be released before Milestone 3 (30% Final Delivery).');
            }
            if ($escrow->milestone_3_released_at !== null) {
                return back()->with('info', 'Escrow Milestone 3 has already been released.');
            }
            $escrow->update([
                'milestone_3_released_at' => now(),
                'escrow_status' => AdmEscrowLedger::STATUS_FULLY_SETTLED,
            ]);

            if ($escrow->cargoBooking) {
                $this->escrowService->executeRevenueSplit($escrow->cargoBooking, (float) $escrow->total_paid_amount);
            }
        }

        $escrow->refresh();

        AuditLogService::record(
            'ESCROW_MILESTONE_RELEASED',
            'adm_escrow_ledgers',
            (string) $escrow->id,
            $before,
            [
                'milestone' => $milestone,
                'escrow_status' => $escrow->escrow_status,
                'milestone_1_released_at' => $escrow->milestone_1_released_at?->toIso8601String(),
                'milestone_2_released_at' => $escrow->milestone_2_released_at?->toIso8601String(),
                'milestone_3_released_at' => $escrow->milestone_3_released_at?->toIso8601String(),
            ],
            $request
        );

        return back()->with('success', "Escrow Milestone {$milestone} released successfully.");
    }

    public function markPayoutDisbursed(Request $request, string $payout): RedirectResponse
    {
        $data = $request->validate([
            'disbursement_reference' => ['required', 'string', 'max:120'],
            'disbursement_notes' => ['nullable', 'string', 'max:2000'],
        ]);
        DB::transaction(function () use ($request, $payout, $data): void {
            $ledgerId = AdmLegPayout::findOrFail($payout)->cargo_booking_id;
            $escrow = AdmEscrowLedger::where('cargo_booking_id', $ledgerId)->lockForUpdate()->first();
            $row = AdmLegPayout::lockForUpdate()->findOrFail($payout);
            if ($row->disbursed_at !== null && $row->disbursement_reference === $data['disbursement_reference']) {
                return;
            }
            if ($row->payoutState($escrow) !== 'READY') {
                throw ValidationException::withMessages(['disbursement_reference' => 'This payout is unavailable for disbursement.']);
            }

            $data['disbursed_at'] = now();
            $data['disbursed_by'] = $request->user('admin')->id;
            $row->update($data);
            AuditLogService::record('LEG_PAYOUT_DISBURSED', 'adm_leg_payouts', $row->id, null, $data, $request);
        });

        return back()->with('payout_updated', 'Disbursement recorded.');
    }

    public function updatePayoutAccount(Request $request, OpsOperatorProfile $profile): RedirectResponse
    {
        $data = $request->validate(['payout_account' => ['required', 'string', 'max:120']]);

        DB::transaction(function () use ($request, $profile, $data): void {
            $profile->forceFill($data)->save();
            AuditLogService::record('PAYOUT_ACCOUNT_UPDATED', 'ops_operator_profiles', $profile->id, request: $request);
        });

        return back()->with('payout_updated', 'Payout account updated.');
    }

    public function exportPayouts(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Payout Account', 'Operator ID', 'Operator', 'Hub', 'Waybill', 'Leg', 'Mode', 'Amount (IDR)', 'Status', 'Transfer Reference'], escape: '');
            $rows = AdmLegPayout::with(['cargoBooking.escrowLedger', 'shipmentLeg.fromHub', 'operatorProfile.user', 'operatorProfile.hub'])->lazyById();
            foreach ($rows as $row) {
                $cells = [
                    $row->operatorProfile?->payout_account,
                    $row->operatorProfile?->employee_id,
                    $row->operatorProfile?->user?->name,
                    $row->shipmentLeg?->fromHub?->name ?? $row->operatorProfile?->hub?->name,
                    $row->cargoBooking?->tracking_number,
                    $row->shipmentLeg?->sequence_order,
                    $row->shipmentLeg?->transport_mode,
                    $row->payout_amount_idr,
                    $row->payoutState(),
                    $row->disbursement_reference,
                ];
                fputcsv($output, array_map(static fn ($value) => preg_match('/^[=+@\-\s]/u', (string) $value) ? "'".$value : $value, $cells), escape: '');
            }
            fclose($output);
        }, 'FastCargo_leg_payouts_'.now()->format('Ymd_His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }
}
