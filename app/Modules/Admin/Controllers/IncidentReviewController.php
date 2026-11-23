<?php

namespace App\Modules\Admin\Controllers;

use App\Modules\Operator\Services\LegExecutionService;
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
        $query = OpsIncidentEscalation::with(['cargoBooking.route', 'reporter.user'])->latest();

        if ($request->filled('status') && $request->status !== 'ALL') {
            if (in_array($request->status, ['PENDING', 'PENDING_REVIEW'], true)) {
                $query->whereIn('approval_status', ['PENDING', 'PENDING_REVIEW']);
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
            'pending' => OpsIncidentEscalation::whereIn('approval_status', ['PENDING', 'PENDING_REVIEW'])->count(),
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
            'cargoBooking.invoices' => fn ($q) => $q->latest(),
            'cargoBooking.inspectionPhotos',
            'cargoBooking.shipmentLegs',
            'reporter.user',
        ])->findOrFail($id);

        $rerouteData = $request->validate(['excluded_hub' => 'nullable|string|exists:ports,id', 'excluded_route' => 'nullable|uuid|exists:routes,id']);
        $recommendations = $request->boolean('reroute') && $incident->cargoBooking
            ? $reroute->recommend($incident->cargoBooking, $rerouteData['excluded_hub'] ?? null, $rerouteData['excluded_route'] ?? null, 'admin', $request->user('admin')->id)
            : null;

        return view('admin.incident_escalations.show', [
            'role' => 'admin',
            'incident' => $incident,
            'recommendations' => $recommendations,
            'storageMeter' => $incident->cargoBooking ? app(HubDemurrageCalculator::class)->forBooking($incident->cargoBooking) : null,
        ]);
    }

    /**
     * Approve emergency incident disbursement or waiver.
     */
    public function approve(Request $request, string $id): RedirectResponse
    {
        $incident = $this->applyDecision($request, $id, 'APPROVED_BY_ADMIN', 'Approved', 'INCIDENT_APPROVED');

        // Resume halted booking if held under WEATHER_HOLD or CLAIM_HOLD
        $booking = $incident->cargoBooking;
        if ($booking && in_array($booking->cargo_status, [OpsCargoBooking::STATUS_WEATHER_HOLD, OpsCargoBooking::STATUS_CLAIM_HOLD], true)) {
            $hasUnresolvedHold = OpsIncidentEscalation::where('cargo_booking_id', $booking->id)
                ->where('id', '!=', $incident->id)
                ->where('approval_status', 'PENDING_REVIEW')
                ->whereIn('incident_type', ['WEATHER_HOLD', 'DAMAGE_CLAIM'])
                ->exists();

            if (! $hasUnresolvedHold && ! $booking->escrowLedger?->isFrozenOrRefunded()) {
                DB::afterCommit(function () use ($booking): void {
                    app(LegExecutionService::class)->resumeHaltedBooking($booking->fresh());
                });
            }
        }

        return back()->with('success', "Incident {$incident->incident_ticket_no} approved. Funds released / waiver granted.");
    }

    /**
     * Reject incident escalation.
     */
    public function reject(Request $request, string $id): RedirectResponse
    {
        $incident = $this->applyDecision($request, $id, 'REJECTED', 'Rejected', 'INCIDENT_REJECTED');

        return back()->with('warning', "Incident {$incident->incident_ticket_no} marked as REJECTED.");
    }

    private function applyDecision(Request $request, string $id, string $status, string $verb, string $auditAction): OpsIncidentEscalation
    {
        $validated = $request->validate([
            'admin_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $incident = OpsIncidentEscalation::findOrFail($id);
        $before = [
            'approval_status' => $incident->approval_status,
            'admin_notes' => $incident->admin_notes,
        ];

        $adminName = Auth::guard('admin')->user()?->name ?? 'Administrator';
        $customNote = trim((string) ($validated['admin_notes'] ?? ''));
        $noteEntry = "[{$verb} by {$adminName} on ".now()->toDateTimeString().']'
            .($customNote !== '' ? " {$customNote}" : '');

        $incident->update([
            'approval_status' => $status,
            'admin_notes' => ($incident->admin_notes ? $incident->admin_notes."\n\n" : '').$noteEntry,
        ]);

        WaNotificationService::notifyIncidentUpdate($incident, $status);

        AuditLogService::record(
            $auditAction,
            'ops_incident_escalations',
            (string) $incident->id,
            $before,
            [
                'incident_ticket_no' => $incident->incident_ticket_no,
                'approval_status' => $status,
                'admin_notes' => $incident->admin_notes,
            ],
            $request
        );

        return $incident;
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
        );

        WaNotificationService::notifyIncidentUpdate($result['incident'], "APPROVED_REFUND ({$result['refund_ref']})");
        WaNotificationService::notifyCustomerRefunded(
            $result['booking'],
            $result['refund_ref'],
            $result['refund_amount'],
            0.0,
            $result['incident']->incident_ticket_no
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
                'refunded_amount' => $result['refund_amount'],
            ],
            $request
        );

        return back()->with(
            'success',
            "Full refund ({$result['refund_ref']}) of IDR ".number_format($result['refund_amount'], 0, ',', '.')." approved for {$incident->incident_ticket_no}."
        );
    }

    /**
     * Authorize hub demurrage handling payout and refund remaining balance to customer.
     */
    public function authorizeDemurrage(Request $request, string $id): RedirectResponse
    {
        $validated = $request->validate([
            'demurrage_amount' => ['required', 'numeric', 'gt:0'],
            'admin_notes' => ['nullable', 'string', 'max:1000'],
        ]);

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
            $validated['admin_notes'] ?? null
        );

        WaNotificationService::notifyIncidentUpdate($result['incident'], "APPROVED_PARTIAL_DEMURRAGE ({$result['refund_ref']})");
        WaNotificationService::notifyCustomerRefunded(
            $result['booking'],
            $result['refund_ref'],
            $result['refund_amount'],
            $result['demurrage_amount'],
            $result['incident']->incident_ticket_no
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
                'refunded_amount' => $result['refund_amount'],
            ],
            $request
        );

        return back()->with(
            'success',
            'Hub demurrage IDR '.number_format($result['demurrage_amount'], 0, ',', '.').' authorized & partial refund IDR '.number_format($result['refund_amount'], 0, ',', '.')." ({$result['refund_ref']}) issued."
        );
    }
}
