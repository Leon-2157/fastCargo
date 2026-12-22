<?php

namespace App\Modules\Admin\Controllers;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\CustomsDocumentPrerequisite;
use App\Modules\Shared\Services\EscrowSettlementService;
use App\Modules\Shared\Services\PayG\SettlementNotifier;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InvoiceAdminController extends Controller
{
    public function __construct(
        private readonly EscrowSettlementService $escrowService
    ) {}

    /**
     * Master invoice ledger.
     */
    public function index(Request $request): View
    {
        $query = AdmInvoice::with(['user', 'booking.route', 'booking.shipper', 'booking.escrowLedger'])->latest();

        if ($request->filled('status') && strtoupper((string) $request->status) !== 'ALL') {
            $status = strtoupper(trim((string) $request->status));
            if ($status === 'UNPAID') {
                $query->whereIn('payment_status', ['UNPAID', 'PENDING', 'OVERDUE', 'PARTIALLY_PAID']);
            } else {
                $query->where('payment_status', $status);
            }
        }

        if ($request->filled('search')) {
            $term = trim((string) $request->search);
            $query->where(function ($q) use ($term) {
                $q->where('invoice_number', 'LIKE', "%{$term}%")
                    ->orWhereHas('user', function ($uq) use ($term) {
                        $uq->where('name', 'LIKE', "%{$term}%")
                            ->orWhere('email', 'LIKE', "%{$term}%");
                    })
                    ->orWhereHas('booking', function ($bq) use ($term) {
                        $bq->where('tracking_number', 'LIKE', "%{$term}%");
                    });
            });
        }

        $invoices = $query->paginate(15)->withQueryString();

        return view('admin.invoices.index', [
            'role' => 'admin',
            'invoices' => $invoices,
        ]);
    }

    /**
     * Display a specific invoice document.
     */
    public function show(string $id): View
    {
        $invoice = AdmInvoice::with([
            'user.addresses',
            'booking.shipper',
            'booking.originHub',
            'booking.destinationHub',
            'booking.route.originPort',
            'booking.route.destinationPort',
            'booking.items',
            'booking.escrowLedger',
            'paymentTransactions' => fn ($q) => $q->latest(),
        ])->findOrFail($id);

        return view('admin.invoices.show', [
            'role' => 'admin',
            'invoice' => $invoice,
        ]);
    }

    /**
     * Mark an invoice as paid via administrative override and fund the escrow ledger.
     */
    public function markPaid(Request $request, string $id, SettlementNotifier $notifier): RedirectResponse
    {
        $bookingId = AdmInvoice::findOrFail($id)->cargo_booking_id;

        return DB::transaction(function () use ($request, $id, $bookingId, $notifier): RedirectResponse {
            $booking = OpsCargoBooking::lockForUpdate()->find($bookingId);
            $invoice = AdmInvoice::lockForUpdate()->findOrFail($id);
            $invoice->setRelation('booking', $booking);

            if ($invoice->payment_status === AdmInvoice::STATUS_PAID_SETTLED) {
                return back()->with('info', __('Invoice :invoice is already settled.', ['invoice' => $invoice->invoice_number]));
            }
            if ($invoice->isRefundedOrPartial() || $invoice->payment_status === AdmInvoice::STATUS_CANCELLED
                || $booking?->cargo_status === OpsCargoBooking::STATUS_CANCELLED) {
                return back()->with('warning', __('Invoice :invoice cannot be settled for this shipment.', ['invoice' => $invoice->invoice_number]));
            }

            app(CustomsDocumentPrerequisite::class)->assertReady($booking);

            $previousStatus = $invoice->payment_status;
            $now = now();
            $invoice->update(['payment_status' => AdmInvoice::STATUS_PAID_SETTLED, 'paid_at' => $now]);
            $admin = $request->user('admin');
            $txRef = 'ADMIN-SETTLE-'.strtoupper(Str::random(8));

            $transaction = PaymentTransaction::create([
                'id' => Str::uuid()->toString(),
                'invoice_id' => $invoice->id,
                'payer_user_id' => $invoice->user_id ?? $booking?->shipper_id ?? $admin->id,
                'payment_gateway' => 'MANUAL_TRANSFER',
                'payment_channel' => 'BANK_WIRE_SETTLEMENT',
                'transaction_ref' => $txRef,
                'amount' => $invoice->total_invoice_amount,
                'payment_status' => PaymentTransaction::STATUS_SETTLEMENT,
                'paid_at' => $now,
                'raw_gateway_payload' => ['authorized_by' => $admin->name, 'settled_at' => $now->toIso8601String()],
            ]);

            $escrow = $this->escrowService->fundEscrowFromPaidInvoice($invoice);
            AuditLogService::record('INVOICE_MARKED_PAID_MANUAL', 'adm_invoices', $invoice->id,
                ['payment_status' => $previousStatus],
                [
                    'invoice_number' => $invoice->invoice_number,
                    'payment_status' => $invoice->payment_status,
                    'transaction_ref' => $txRef,
                    'amount' => (float) $invoice->total_invoice_amount,
                    'escrow_funded' => $escrow !== null,
                ],
                $request,
            );

            DB::afterCommit(fn () => $notifier->notifySettled($invoice, $transaction));

            return back()->with('success', __('Payment recorded for invoice :invoice.', ['invoice' => $invoice->invoice_number]));
        }, 3);
    }
}
