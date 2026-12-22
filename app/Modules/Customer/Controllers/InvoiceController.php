<?php

namespace App\Modules\Customer\Controllers;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\CustomerCreditLedger;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Services\CustomsDocumentCheckout;
use App\Modules\Shared\Services\CustomsDocumentPrerequisite;
use App\Modules\Shared\Services\Documents\ShipmentDocumentGenerator;
use App\Modules\Shared\Services\PayG\MerchantQrUnavailable;
use App\Modules\Shared\Services\PayGPaymentGatewayService;
use App\Modules\Shared\Services\UnpaidBookingExpirationService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class InvoiceController extends Controller
{
    public function __construct(
        protected PayGPaymentGatewayService $paygService
    ) {}

    /**
     * Display a listing of invoices for the authenticated customer.
     */
    public function index(Request $request): View
    {
        $user = Auth::guard('customer')->user();

        $query = AdmInvoice::where('user_id', $user->id)
            ->with(['booking.escrowLedger', 'booking.originHub', 'booking.destinationHub', 'booking.route.originPort', 'booking.route.destinationPort'])
            ->latest();

        $status = strtoupper((string) $request->query('status', ''));
        if ($status === 'UNPAID') {
            $query->whereIn('payment_status', AdmInvoice::OUTSTANDING);
        } elseif ($status !== '' && $status !== 'ALL') {
            $query->where('payment_status', $status);
        }

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $escaped = addcslashes($search, '%_\\');
            $like = '%'.$escaped.'%';
            $query->where(function (Builder $builder) use ($like): void {
                $builder->where('invoice_number', 'like', $like)
                    ->orWhereHas('booking', function (Builder $bookingQuery) use ($like): void {
                        $bookingQuery->where('tracking_number', 'like', $like)
                            ->orWhereHas('originHub', fn (Builder $hub) => $hub->where('city', 'like', $like)->orWhere('name', 'like', $like)->orWhere('id', 'like', $like))
                            ->orWhereHas('destinationHub', fn (Builder $hub) => $hub->where('city', 'like', $like)->orWhere('name', 'like', $like)->orWhere('id', 'like', $like));
                    });
            });
        }

        $invoices = $query->paginate(10)->withQueryString();

        $stats = [
            'total_unpaid' => AdmInvoice::where('user_id', $user->id)->whereIn('payment_status', array_merge(AdmInvoice::OUTSTANDING, ['PENDING']))->sum('total_invoice_amount'),
            'total_paid' => (float) AdmInvoice::where('user_id', $user->id)->where('payment_status', AdmInvoice::STATUS_PAID_SETTLED)->selectRaw('COALESCE(SUM(total_invoice_amount + COALESCE(credit_used_idr, 0)), 0) as total')->value('total'),
            'count_unpaid' => AdmInvoice::where('user_id', $user->id)->whereIn('payment_status', array_merge(AdmInvoice::OUTSTANDING, ['PENDING']))->count(),
            'count_paid' => AdmInvoice::where('user_id', $user->id)->where('payment_status', AdmInvoice::STATUS_PAID_SETTLED)->count(),
            'total_refunded' => AdmInvoice::where('user_id', $user->id)->verifiedRefunds()->sum('refunded_amount'),
            'count_refunded' => AdmInvoice::where('user_id', $user->id)->verifiedRefunds()->count(),
            'count_cancelled' => AdmInvoice::where('user_id', $user->id)->where('payment_status', AdmInvoice::STATUS_CANCELLED)->count(),
        ];

        $creditBalanceIdr = (float) ($user->credit_balance_idr ?? 0);
        $creditLedgers = CustomerCreditLedger::where('user_id', $user->id)
            ->latest()
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        return view('customer.invoices.index', [
            'role' => 'customer',
            'invoices' => $invoices,
            'stats' => $stats,
            'creditBalanceIdr' => $creditBalanceIdr,
            'creditLedgers' => $creditLedgers,
        ]);
    }

    /**
     * Display a specific invoice with Direct QRIS Gateway checkout.
     */
    public function show(string $id): View
    {
        $user = Auth::guard('customer')->user();

        $invoice = AdmInvoice::where('user_id', $user->id)
            ->where('id', $id)
            ->with([
                'user.addresses',
                'booking.shipper',
                'booking.originHub',
                'booking.destinationHub',
                'booking.route.originPort',
                'booking.route.destinationPort',
                'booking.shipmentLegs' => fn ($q) => $q->orderBy('sequence_order')->with(['fromHub', 'toHub']),
                'booking.items',
                'paymentTransactions' => fn ($q) => $q->orderByDesc('created_at')->orderByDesc('id'),
            ])
            ->firstOrFail();

        app(UnpaidBookingExpirationService::class)->cancelIfExpired($invoice);
        $qrisData = null;
        $documentsBlocked = false;
        if (in_array($invoice->payment_status, AdmInvoice::OUTSTANDING, true)) {
            try {
                $qrisData = app(CustomsDocumentCheckout::class)->open($invoice, $user);
            } catch (ValidationException $error) {
                if (! isset($error->errors()['customs_documents'])) {
                    throw $error;
                }
                $documentsBlocked = true;
            }
        }

        return view('customer.invoices.show', [
            'role' => 'customer',
            'invoice' => $invoice,
            'qrisData' => $qrisData,
            'documentsBlocked' => $documentsBlocked,
        ]);
    }

    /**
     * Poll invoice settlement status for real-time customer checkout UI.
     */
    public function status(string $id): JsonResponse
    {
        $user = Auth::guard('customer')->user();

        $invoice = AdmInvoice::where('user_id', $user->id)
            ->where('id', $id)
            ->with(['paymentTransactions' => fn ($q) => $q->orderByDesc('created_at')->orderByDesc('id')])
            ->firstOrFail();

        if (app(UnpaidBookingExpirationService::class)->cancelIfExpired($invoice)) {
            $invoice->load(['paymentTransactions' => fn ($q) => $q->orderByDesc('created_at')->orderByDesc('id')]);
        }

        $transactions = $invoice->paymentTransactions;
        $latestTx = $invoice->payment_status === AdmInvoice::STATUS_PAID_SETTLED
            ? ($transactions->firstWhere('payment_status', PaymentTransaction::STATUS_SETTLEMENT) ?? $transactions->first())
            : ($transactions->firstWhere('payment_status', PaymentTransaction::STATUS_PENDING) ?? $transactions->first());

        $isTerminal = in_array($invoice->payment_status, [
            AdmInvoice::STATUS_PAID_SETTLED,
            AdmInvoice::STATUS_CANCELLED,
            AdmInvoice::STATUS_REFUNDED,
            AdmInvoice::STATUS_PARTIALLY_REFUNDED,
        ], true);
        $expiresAt = $latestTx?->qrisExpiresAt();
        $paymentDeadline = app(UnpaidBookingExpirationService::class)->paymentDeadline($invoice);
        if ($expiresAt && $paymentDeadline) {
            $expiresAt = $expiresAt->min($paymentDeadline);
        }
        $isQrisExpired = $isTerminal || ($latestTx ? ($latestTx->hasExpiredQris() || ($expiresAt !== null && $expiresAt->lte(now()))) : false);

        $documentStatus = ! $isTerminal && $invoice->booking
            ? app(CustomsDocumentPrerequisite::class)->status($invoice->booking) : null;
        $documentsBlocked = $documentStatus !== null && ! $documentStatus['ready'];
        $checkout = $isTerminal || $documentsBlocked ? null : $this->paygService->currentCheckout($invoice);
        $qrString = ($checkout['is_active'] ?? false) ? $checkout['qr_string'] : '';
        $payableAmount = $latestTx
            ? (float) ($latestTx->payable_override_amount ?? $latestTx->amount)
            : (float) $invoice->total_invoice_amount;
        $qrSvg = $qrString !== '' ? $checkout['qr_svg'] : null;

        return response()->json([
            'success' => true,
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'payment_status' => $invoice->payment_status,
            'is_paid' => $invoice->payment_status === AdmInvoice::STATUS_PAID_SETTLED,
            'paid_at' => $invoice->paid_at?->toIso8601String(),
            'transaction_ref' => $latestTx?->transaction_ref,
            'amount' => $payableAmount,
            'payable_amount' => $payableAmount,
            'unique_code' => $latestTx?->payable_override_amount !== null ? 0 : (int) ($latestTx?->raw_gateway_payload['unique_code'] ?? 0),
            'qris_payload' => $qrString,
            'qris_hash' => $qrString !== '' ? md5($qrString) : null,
            'qr_svg' => $qrSvg,
            'qris_available' => $checkout !== null,
            'documents_block_checkout' => $documentsBlocked,
            'customs_documents_url' => $invoice->cargo_booking_id
                ? route('customer.bookings.show', $invoice->cargo_booking_id, false).'#customs' : null,
            'payment_deadline_at' => $paymentDeadline?->toIso8601String(),
            'expires_at' => $expiresAt?->toIso8601String(),
            'expires_ts' => $expiresAt?->timestamp,
            'is_qris_expired' => $isQrisExpired,
            'latest_transaction_ref' => $latestTx?->transaction_ref,
            'latest_transaction_status' => $latestTx?->payment_status,
            'tracking_url' => $invoice->cargo_booking_id
                ? route('customer.tracking.show', $invoice->cargo_booking_id, false)
                : route('customer.bookings.index', [], false),
            'pdf_url' => route('customer.invoices.pdf', $invoice->id, false),
        ]);
    }

    /**
     * Download multi-language / English official invoice PDF.
     */
    public function downloadPdf(string $id, ShipmentDocumentGenerator $generator): Response
    {
        $user = Auth::guard('customer')->user();

        $invoice = AdmInvoice::where('user_id', $user->id)
            ->where('id', $id)
            ->firstOrFail();

        $binary = $generator->renderCommercialInvoicePdf($invoice);

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$generator->commercialInvoiceFilename($invoice).'"',
        ]);
    }

    /**
     * Regenerate Dynamic QRIS checkout for an unpaid invoice.
     */
    public function initPayment(Request $request, string $id): RedirectResponse
    {
        $user = Auth::guard('customer')->user();

        $invoice = AdmInvoice::where('user_id', $user->id)
            ->where('id', $id)
            ->firstOrFail();

        if ($request->input('action') !== 'regenerate') {
            abort(403, __('Direct payment simulation is disabled.'));
        }

        if ($invoice->payment_status === AdmInvoice::STATUS_PAID_SETTLED) {
            return back()->with('info', __('This invoice has already been settled.'));
        }

        if ($invoice->isRefundedOrPartial() || $invoice->payment_status === AdmInvoice::STATUS_CANCELLED) {
            return back()->with('error', __('This invoice is :status and can no longer be paid.', ['status' => $invoice->payment_status]));
        }

        if (app(UnpaidBookingExpirationService::class)->cancelIfExpired($invoice)) {
            return back()->with('error', __('This invoice expired after 24 hours without payment and was automatically cancelled.'));
        }

        try {
            app(CustomsDocumentCheckout::class)->open($invoice, $user, regenerate: true);
        } catch (MerchantQrUnavailable $error) {
            return back()->with('error', $error->getMessage());
        }

        return redirect()->route('customer.invoices.show', $invoice->id)
            ->with('success', $invoice->payment_status === AdmInvoice::STATUS_PAID_SETTLED
                ? __('Payment Settled') : __('Fresh Dynamic QRIS code generated successfully.'));
    }
}
