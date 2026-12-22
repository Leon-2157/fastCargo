<?php

namespace App\Modules\Admin\Controllers;

use App\Jobs\SendWhatsAppNotification;
use App\Modules\Admin\Services\RefundDisbursementService;
use App\Modules\Shared\Models\AdmCorporateCreditLedger;
use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\AdmLegPayout;
use App\Modules\Shared\Models\AdmRevenueSplit;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\Escrow\EscrowPolicy;
use App\Modules\Shared\Services\EscrowSettlementService;
use App\Modules\Shared\Services\UserTimezoneService;
use App\Modules\Shared\WhatsApp\WaGatewayClient;
use App\Notifications\ShipmentStatusNotification;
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

    public function index(Request $request): View|StreamedResponse
    {
        if ($request->query('export') === 'splits') {
            return $this->exportRevenueSplits($request);
        }

        $totalPaid = (float) AdmInvoice::where('payment_status', AdmInvoice::STATUS_PAID_SETTLED)
            ->selectRaw('COALESCE(SUM(total_invoice_amount + COALESCE(credit_used_idr, 0)), 0) as aggregate')
            ->value('aggregate');
        $totalUnpaid = (float) AdmInvoice::whereIn('payment_status', [
            AdmInvoice::STATUS_UNPAID,
            AdmInvoice::STATUS_PARTIALLY_PAID,
            'PENDING',
            AdmInvoice::STATUS_OVERDUE,
        ])->sum('total_invoice_amount');
        $totalRefunded = (float) AdmEscrowLedger::verifiedRefunds()->sum('refunded_amount');
        $totalDemurrage = (float) AdmEscrowLedger::sum('demurrage_amount');
        $totalEscrow = (float) AdmEscrowLedger::whereNotIn('escrow_status', [
            AdmEscrowLedger::STATUS_REFUNDED,
            AdmEscrowLedger::STATUS_PARTIAL_REFUNDED,
            'PARTIALLY_REFUNDED',
        ])->sum('total_paid_amount');

        $feePercentages = EscrowPolicy::percentages(EscrowPolicy::FEES);
        $milestonePercentages = EscrowPolicy::percentages(EscrowPolicy::MILESTONES);

        $platformCut = round($totalPaid * ((float) $feePercentages['platform_fee_percent'] / 100), 2);
        $operatorPool = round(($totalPaid * ((float) $feePercentages['operator_pool_percent'] / 100)) + $totalDemurrage, 2);
        $portDues = round($totalPaid * ((float) $feePercentages['port_dues_percent'] / 100), 2);

        $legacyStatuses = [AdmEscrowLedger::STATUS_REFUNDED, AdmEscrowLedger::STATUS_PARTIAL_REFUNDED, 'PARTIALLY_REFUNDED'];
        $escrowLedgers = AdmEscrowLedger::with([
            'cargoBooking.shipper',
            'cargoBooking.shipmentLegs',
            'legPayouts.shipmentLeg',
            'legPayouts.operatorProfile.user',
        ])->when($request->boolean('refund_history'), fn ($query) => $query
            ->whereNull('refund_method')->whereIn('escrow_status', $legacyStatuses))
            ->latest()->paginate(15)->appends($request->except('tab'));
        $legPayouts = AdmLegPayout::with(['cargoBooking.escrowLedger', 'shipmentLeg', 'operatorProfile.user'])
            ->latest()
            ->paginate(15, ['*'], 'payouts_page')
            ->appends(array_merge($request->query(), ['tab' => 'payouts']));
        $revenueSplits = AdmRevenueSplit::with(['cargoBooking'])
            ->latest()
            ->paginate(15, ['*'], 'splits_page')
            ->appends(array_merge($request->query(), ['tab' => 'splits']));

        $pendingRefunds = AdmEscrowLedger::awaitingRefundTransfer()->with('cargoBooking')->oldest('refund_approved_at')
            ->paginate(15, ['*'], 'refunds_page')->appends(['tab' => 'refunds']);
        $legacyRefundCount = AdmEscrowLedger::whereNull('refund_method')->whereIn('escrow_status', $legacyStatuses)->count();

        return view('admin.escrow_ledgers.index', [
            'role' => 'admin',
            'totalPaid' => $totalPaid,
            'totalUnpaid' => $totalUnpaid,
            'totalRefunded' => $totalRefunded,
            'pendingRefunds' => $pendingRefunds,
            'legacyRefundCount' => $legacyRefundCount,
            'corporateCredits' => AdmCorporateCreditLedger::latest()->orderByDesc('id')
                ->paginate(15, ['*'], 'corporate_credits_page')->appends(['tab' => 'corporate-credits']),
            'canRecordRefund' => app(RefundDisbursementService::class)->authorizes($request->user('admin')),
            'refundTimezone' => app(UserTimezoneService::class)->resolve($request->user('admin')),
            'totalDemurrage' => $totalDemurrage,
            'totalEscrow' => $totalEscrow,
            'platformCut' => $platformCut,
            'operatorPool' => $operatorPool,
            'portDues' => $portDues,
            'feePercentages' => $feePercentages,
            'milestonePercentages' => $milestonePercentages,
            'escrowLedgers' => $escrowLedgers,
            'legPayouts' => $legPayouts,
            'revenueSplits' => $revenueSplits,
        ]);
    }

    public function recordRefundTransfer(Request $request, string $escrow, RefundDisbursementService $refunds): RedirectResponse
    {
        $refunds->record($request, $escrow);

        return redirect()->route('admin.finance.index', ['tab' => 'refunds'])
            ->with('success', __('Transfer recorded by Finance'));
    }

    /**
     * Redirect legacy standalone Escrow Console to the unified Finance Escrow tab.
     */
    public function escrow(Request $request): RedirectResponse
    {
        return redirect()->route('admin.finance.index');
    }

    /**
     * Manually release an escrow milestone with strict sequential validation (1 -> 2 -> 3).
     */
    public function releaseEscrow(Request $request, string $id): RedirectResponse
    {
        $validated = $request->validate([
            'milestone' => ['required', 'integer', 'in:1,2,3'],
        ]);

        $milestone = (int) $validated['milestone'];

        return DB::transaction(function () use ($request, $id, $milestone): RedirectResponse {
            $escrow = AdmEscrowLedger::lockForUpdate()->findOrFail($id);
            $booking = $escrow->cargo_booking_id
                ? OpsCargoBooking::lockForUpdate()->find($escrow->cargo_booking_id)
                : null;

            if ($escrow->isFrozenOrRefunded()) {
                return back()->with('error', __('Cannot release milestone while escrow ledger is :status.', ['status' => $escrow->escrow_status]));
            }

            if (
                ! $booking
                || ! $escrow->allowsManualMilestone($booking)
                || $booking->shipmentLegs()->where('customs_status', 'CUSTOMS_HOLD')->exists()
            ) {
                return back()->with('error', __('Cannot release escrow milestone while shipment is :status.', [
                    'status' => $booking?->cargo_status ?? __('UNLINKED'),
                ]));
            }

            $before = [
                'escrow_status' => $escrow->escrow_status,
                'milestone_1_released_at' => $escrow->milestone_1_released_at?->toIso8601String(),
                'milestone_2_released_at' => $escrow->milestone_2_released_at?->toIso8601String(),
                'milestone_3_released_at' => $escrow->milestone_3_released_at?->toIso8601String(),
            ];

            if ($milestone === 1) {
                if ($escrow->milestone_1_released_at !== null) {
                    return back()->with('info', __('Escrow Milestone 1 has already been released.'));
                }
                $escrow->update([
                    'milestone_1_released_at' => now(),
                    'escrow_status' => AdmEscrowLedger::STATUS_PARTIALLY_RELEASED,
                ]);
            } elseif ($milestone === 2) {
                if ($escrow->milestone_1_released_at === null) {
                    return back()->with('warning', __('Sequential Release Policy: Milestone 1 must be released before Milestone 2.'));
                }
                if ($escrow->milestone_2_released_at !== null) {
                    return back()->with('info', __('Escrow Milestone 2 has already been released.'));
                }
                $escrow->update([
                    'milestone_2_released_at' => now(),
                    'escrow_status' => AdmEscrowLedger::STATUS_PARTIALLY_RELEASED,
                ]);
            } elseif ($milestone === 3) {
                if ($escrow->milestone_1_released_at === null || $escrow->milestone_2_released_at === null) {
                    return back()->with('warning', __('Sequential Release Policy: Milestones 1 and 2 must be released before Milestone 3.'));
                }
                if ($escrow->milestone_3_released_at !== null) {
                    return back()->with('info', __('Escrow Milestone 3 has already been released.'));
                }
                $escrow->update([
                    'milestone_3_released_at' => now(),
                    'escrow_status' => AdmEscrowLedger::STATUS_FULLY_SETTLED,
                ]);

                $this->escrowService->executeRevenueSplit($booking, (float) $escrow->total_paid_amount);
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

            return back()->with('success', __('Escrow Milestone :milestone released successfully.', ['milestone' => $milestone]));
        }, 3);
    }

    public function markPayoutDisbursed(Request $request, string $payout): RedirectResponse
    {
        $request->merge(['_modal' => 'recordTransferModal', '_record' => $payout]);
        $data = $request->validate([
            'disbursement_reference' => ['required', 'string', 'max:120'],
            'disbursement_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $payout, $data): void {
            $ledgerId = AdmLegPayout::findOrFail($payout)->cargo_booking_id;
            $escrow = AdmEscrowLedger::where('cargo_booking_id', $ledgerId)->lockForUpdate()->first();
            $row = AdmLegPayout::with(['cargoBooking', 'shipmentLeg', 'operatorProfile.user'])
                ->lockForUpdate()
                ->findOrFail($payout);

            if ($row->disbursed_at !== null && $row->disbursement_reference === $data['disbursement_reference']) {
                return;
            }
            if ($row->payoutState($escrow) !== 'READY') {
                throw ValidationException::withMessages(['disbursement_reference' => __('This payout is unavailable for disbursement.')]);
            }
            if (blank($row->operatorProfile?->payout_account)) {
                throw ValidationException::withMessages([
                    'disbursement_reference' => __('Operator bank payout account must be configured before recording a transfer.'),
                ]);
            }

            $data['disbursed_at'] = now();
            $data['disbursed_by'] = $request->user('admin')->id;
            $row->update($data);
            AuditLogService::record('LEG_PAYOUT_DISBURSED', 'adm_leg_payouts', $row->id, null, $data, $request);

            DB::afterCommit(function () use ($row, $data): void {
                $operatorUser = $row->operatorProfile?->user;
                if (! $operatorUser) {
                    return;
                }

                $trackingNo = $row->cargoBooking?->tracking_number ?? '-';
                $amountFormatted = number_format((float) $row->payout_amount_idr, 0, ',', '.');
                $maskedAccount = $row->operatorProfile?->maskedPayoutAccount() ?? '-';
                $title = __('Leg Payout Disbursed');
                $message = __('Payout of IDR :amount for waybill :tracking (Ref: :ref) has been transferred to :account.', [
                    'amount' => $amountFormatted,
                    'tracking' => $trackingNo,
                    'ref' => $data['disbursement_reference'],
                    'account' => $maskedAccount,
                ]);

                $operatorUser->notify(new ShipmentStatusNotification(
                    $trackingNo,
                    'PAYOUT_DISBURSED',
                    $title,
                    $message,
                    route('operator.earnings.index', [], false)
                ));

                if ($operatorUser->notificationChannelEnabled('whatsapp') && is_string($operatorUser->phone) && trim($operatorUser->phone) !== '') {
                    $normalizedPhone = WaGatewayClient::normalizePhone($operatorUser->phone);
                    if (strlen($normalizedPhone) >= 8) {
                        $waMessage = "*[FastCargo Payout Disbursed]*\n"
                            ."Waybill: *{$trackingNo}*\n"
                            ."Amount: *IDR {$amountFormatted}*\n"
                            ."Reference: *{$data['disbursement_reference']}*\n"
                            ."Account: {$maskedAccount}";
                        SendWhatsAppNotification::dispatch($normalizedPhone, $waMessage, 'operator_payout_disbursed');
                    }
                }
            });
        }, 3);

        return back()->with('payout_updated', __('Disbursement recorded.'));
    }

    public function updatePayoutAccount(Request $request, OpsOperatorProfile $profile): RedirectResponse
    {
        $request->merge(['_modal' => 'payoutAccountModal', '_record' => $profile->id]);
        $data = $request->validate(['payout_account' => ['required', 'string', 'max:120']]);

        DB::transaction(function () use ($request, $profile, $data): void {
            $locked = OpsOperatorProfile::query()->lockForUpdate()->findOrFail($profile->id);
            $before = $locked->maskedPayoutAccount();
            $locked->update($data);
            AuditLogService::record('PAYOUT_ACCOUNT_UPDATED', 'ops_operator_profiles', $locked->id,
                ['payout_account_masked' => $before], ['payout_account_masked' => $locked->maskedPayoutAccount()], $request);
        });

        return back()->with('payout_updated', __('Payout account updated.'));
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

    private function exportRevenueSplits(Request $request): StreamedResponse
    {
        $filename = 'FastCargo_revenue_splits_'.now()->format('Ymd_His').'.csv';
        AuditLogService::record('REPORT_EXPORTED_CSV', 'reports', 'splits', null, ['filename' => $filename], $request);

        return response()->streamDownload(function (): void {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Waybill', 'Gross (IDR)', 'Operator Share (IDR)', 'Platform Fee (IDR)', 'Net Platform Profit (IDR)', 'Tax & Port Dues (IDR)', 'Settled At'], escape: '');
            $rows = AdmRevenueSplit::with(['cargoBooking'])->latest()->lazyById();
            foreach ($rows as $row) {
                $tax = (float) ($row->tax_and_port_dues ?? 0);
                $operatorShare = (float) $row->operator_share_amount;
                $platformFee = (float) $row->platform_fee_amount;
                $gross = round($operatorShare + $platformFee + $tax, 2);
                $cells = [
                    $row->cargoBooking?->tracking_number ?? '-',
                    number_format($gross, 2, '.', ''),
                    number_format($operatorShare, 2, '.', ''),
                    number_format($platformFee, 2, '.', ''),
                    number_format((float) ($row->net_platform_profit ?? round($platformFee * 0.75, 2)), 2, '.', ''),
                    number_format($tax, 2, '.', ''),
                    $row->created_at?->toIso8601String() ?? '',
                ];
                fputcsv($output, array_map(static fn ($value) => preg_match('/^[=+@\-\s]/u', (string) $value) ? "'".$value : $value, $cells), escape: '');
            }
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }
}
