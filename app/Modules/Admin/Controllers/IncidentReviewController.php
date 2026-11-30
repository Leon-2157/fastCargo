<?php

namespace App\Modules\Admin\Controllers;

use App\Modules\Admin\Services\IncidentDecisionService;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\EscrowSettlementService;
use App\Modules\Shared\Services\HubDemurrageCalculator;
use App\Modules\Shared\Services\Routing\SmartRerouteService;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class IncidentReviewController extends Controller
{
    public function __construct(
        private readonly EscrowSettlementService $escrowService
    ) {}

    /**
     * Display a listing of field incident tickets.
     */
    public function index(Request $request): View
    {
        $query = OpsIncidentEscalation::with(['cargoBooking.route', 'cargoBooking.shipper', 'reporter.user'])->latest();

        if ($request->filled('status') && $request->status !== 'ALL') {
            if (in_array($request->status, OpsIncidentEscalation::PENDING_STATUSES, true)) {
                $query->whereIn('approval_status', OpsIncidentEscalation::PENDING_STATUSES);
            } elseif ($request->status === 'APPROVED_ANY') {
                $query->whereIn('approval_status', [
                    OpsIncidentEscalation::STATUS_APPROVED_BY_ADMIN,
                    OpsIncidentEscalation::STATUS_APPROVED_REFUND,
                    OpsIncidentEscalation::STATUS_APPROVED_PARTIAL_DEMURRAGE,
                ]);
            } else {
                $query->where('approval_status', $request->status);
            }
        }

        if ($request->filled('search')) {
            $term = trim((string) $request->search);
            $query->where(function ($q) use ($term) {
                $q->where('incident_ticket_no', 'LIKE', "%{$term}%")
                    ->orWhere('incident_type', 'LIKE', "%{$term}%")
                    ->orWhereHas('cargoBooking', function ($bq) use ($term) {
                        $bq->where('tracking_number', 'LIKE', "%{$term}%");
                    });
            });
        }

        $incidents = $query->paginate(15)->withQueryString();

        $stats = [
            'pending' => OpsIncidentEscalation::whereIn('approval_status', OpsIncidentEscalation::PENDING_STATUSES)->count(),
            'approved' => OpsIncidentEscalation::whereIn('approval_status', [
                OpsIncidentEscalation::STATUS_APPROVED_BY_ADMIN,
                OpsIncidentEscalation::STATUS_APPROVED_REFUND,
                OpsIncidentEscalation::STATUS_APPROVED_PARTIAL_DEMURRAGE,
            ])->count(),
            'rejected' => OpsIncidentEscalation::where('approval_status', 'REJECTED')->count(),
        ];

        return view('admin.incident_escalations.index', [
            'role' => 'admin',
            'incidents' => $incidents,
            'stats' => $stats,
        ]);
    }

    /**
     * Inspect a specific incident escalation ticket.
     */
    public function show(Request $request, string $id, SmartRerouteService $reroute): View
    {
        $incident = OpsIncidentEscalation::with([
            'cargoBooking.originHub',
            'cargoBooking.destinationHub',
            'cargoBooking.route.originPort',
            'cargoBooking.route.destinationPort',
            'cargoBooking.shipper',
            'cargoBooking.escrowLedger',
            'cargoBooking.legPayouts' => fn ($q) => $q->whereNotNull('disbursed_at'),
            'cargoBooking.invoices' => fn ($q) => $q->latest(),
            'cargoBooking.inspectionPhotos',
            'cargoBooking.shipmentLegs.fromHub',
            'cargoBooking.shipmentLegs.toHub',
            'reporter.user',
        ])->findOrFail($id);

        $booking = $incident->cargoBooking;
        $isPaid = $booking ? $booking->invoices->contains('payment_status', AdmInvoice::STATUS_PAID_SETTLED) : false;
        $isTerminal = $booking ? in_array($booking->cargo_status, [
            OpsCargoBooking::STATUS_DELIVERED,
            OpsCargoBooking::STATUS_CANCELLED,
            OpsCargoBooking::STATUS_FAILED,
        ], true) : false;
        $canReroute = (bool) ($booking && $isPaid && ! $isTerminal);

        $rerouteData = $request->validate(['excluded_hub' => 'nullable|string|exists:ports,id', 'excluded_route' => 'nullable|uuid|exists:routes,id']);
        $recommendations = $request->boolean('reroute') && $canReroute
            ? $reroute->recommend($booking, $rerouteData['excluded_hub'] ?? null, $rerouteData['excluded_route'] ?? null, 'admin', $request->user('admin')->id)
            : null;

        return view('admin.incident_escalations.show', [
            'role' => 'admin',
            'incident' => $incident,
            'canReroute' => $canReroute,
            'recommendations' => $recommendations,
            'storageMeter' => $booking ? app(HubDemurrageCalculator::class)->forBooking($booking) : null,
        ]);
    }

    /**
     * Approve emergency incident disbursement or waiver.
     */
    public function approve(Request $request, string $id): RedirectResponse
    {
        $incident = app(IncidentDecisionService::class)->applyDecision($request, $request->user('admin'), $id, OpsIncidentEscalation::STATUS_APPROVED_BY_ADMIN);

        return back()->with('success', __($incident->incident_type === 'FIELD_COST' && $incident->requested_amount > 0
            ? 'Incident :ticket approved. The operator payout is ready for Finance.'
            : 'Incident :ticket approved.', ['ticket' => $incident->incident_ticket_no]));
    }

    public function reject(Request $request, string $id): RedirectResponse
    {
        $incident = app(IncidentDecisionService::class)->applyDecision($request, $request->user('admin'), $id, OpsIncidentEscalation::STATUS_REJECTED);

        return back()->with('warning', __('Incident :ticket rejected.', ['ticket' => $incident->incident_ticket_no]));
    }

    /**
     * Approve 100% escrow refund to customer ledger for a failed/disputed consignment.
     */
    public function approveRefund(Request $request, string $id): RedirectResponse
    {
        $validated = $request->validate([
            'admin_notes' => ['nullable', 'string', 'max:1000'],
            'refund_to_wallet' => ['sometimes', 'boolean'],
        ]);

        $result = DB::transaction(function () use ($request, $id, $validated): array {
            $incident = OpsIncidentEscalation::with(['cargoBooking.escrowLedger', 'cargoBooking.invoices'])
                ->findOrFail($id);

            $before = [
                'approval_status' => $incident->approval_status,
                'escrow_status' => $incident->cargoBooking?->escrowLedger?->escrow_status,
                'invoice_status' => $incident->cargoBooking?->invoices?->first()?->payment_status,
            ];

            $adminName = Auth::guard('admin')->user()?->name ?? 'Administrator';
            $result = $this->escrowService->refundCustomerFromEscrow(
                $incident,
                $adminName,
                $validated['admin_notes'] ?? null,
                $request->boolean('refund_to_wallet'),
                Auth::guard('admin')->id(),
            );

            AuditLogService::record(
                'INCIDENT_ESCROW_REFUND_APPROVED',
                'ops_incident_escalations',
                (string) $incident->id,
                $before,
                [
                    'incident_ticket_no' => $incident->incident_ticket_no,
                    'approval_status' => $result['incident']->approval_status,
                    'escrow_status' => $result['escrow']->escrow_status,
                    'invoice_status' => $result['invoice']?->payment_status,
                    'refund_transaction_ref' => $result['refund_ref'],
                    'approved_refund_amount' => $result['refund_amount'],
                    'refund_disbursement' => $result['escrow']->refundDisbursementState(),
                ],
                $request
            );

            DB::afterCommit(function () use ($result): void {
                WaNotificationService::notifyIncidentUpdate($result['incident'], "APPROVED_REFUND ({$result['refund_ref']})");
                WaNotificationService::notifyCustomerRefunded(
                    $result['booking'],
                    $result['refund_ref'],
                    $result['refund_amount'],
                    0.0,
                    $result['incident']->incident_ticket_no,
                    $result['escrow']->refund_method,
                );
            });

            return $result;
        }, 3);

        return back()->with(
            'success',
            __('Full refund (:ref) of IDR :amount approved for :ticket.', [
                'ref' => $result['refund_ref'],
                'amount' => number_format($result['refund_amount'], 0, ',', '.'),
                'ticket' => $result['incident']->incident_ticket_no,
            ])
        );
    }

    /**
     * Authorize hub demurrage handling payout and refund remaining balance to customer.
     */
    public function authorizeDemurrage(Request $request, string $id): RedirectResponse
    {
        $validated = $request->validate([
            'demurrage_amount' => ['required', 'numeric', 'gt:0'],
            'refund_to_wallet' => ['sometimes', 'boolean'],
            'admin_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $result = DB::transaction(function () use ($request, $id, $validated): array {
            $incident = OpsIncidentEscalation::with(['cargoBooking.escrowLedger', 'cargoBooking.invoices'])
                ->findOrFail($id);

            $before = [
                'approval_status' => $incident->approval_status,
                'escrow_status' => $incident->cargoBooking?->escrowLedger?->escrow_status,
                'invoice_status' => $incident->cargoBooking?->invoices?->first()?->payment_status,
            ];

            $adminName = Auth::guard('admin')->user()?->name ?? 'Administrator';
            $result = $this->escrowService->settleHubDemurrageAndPartialRefund(
                $incident,
                (float) $validated['demurrage_amount'],
                $adminName,
                $validated['admin_notes'] ?? null,
                $request->boolean('refund_to_wallet'),
                Auth::guard('admin')->id(),
            );

            AuditLogService::record(
                'INCIDENT_DEMURRAGE_PARTIAL_REFUND',
                'ops_incident_escalations',
                (string) $incident->id,
                $before,
                [
                    'incident_ticket_no' => $incident->incident_ticket_no,
                    'approval_status' => $result['incident']->approval_status,
                    'escrow_status' => $result['escrow']->escrow_status,
                    'invoice_status' => $result['invoice']?->payment_status,
                    'refund_transaction_ref' => $result['refund_ref'],
                    'demurrage_amount' => $result['demurrage_amount'],
                    'approved_refund_amount' => $result['refund_amount'],
                    'refund_disbursement' => $result['escrow']->refundDisbursementState(),
                ],
                $request
            );

            DB::afterCommit(function () use ($result): void {
                WaNotificationService::notifyIncidentUpdate($result['incident'], "APPROVED_PARTIAL_DEMURRAGE ({$result['refund_ref']})");
                WaNotificationService::notifyCustomerRefunded(
                    $result['booking'],
                    $result['refund_ref'],
                    $result['refund_amount'],
                    $result['demurrage_amount'],
                    $result['incident']->incident_ticket_no,
                    $result['escrow']->refund_method,
                );
            });

            return $result;
        }, 3);

        return back()->with(
            'success',
            __('Hub demurrage IDR :demurrage authorized & partial refund IDR :refund (:ref) approved.', [
                'demurrage' => number_format($result['demurrage_amount'], 0, ',', '.'),
                'refund' => number_format($result['refund_amount'], 0, ',', '.'),
                'ref' => $result['refund_ref'],
            ])
        );
    }
}
