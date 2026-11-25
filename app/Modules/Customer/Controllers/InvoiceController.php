<?php

namespace App\Modules\Customer\Controllers;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Services\Documents\ShipmentDocumentGenerator;
use App\Modules\Shared\Services\PayGPaymentGatewayService;
use App\Modules\Shared\Services\UnpaidBookingExpirationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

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
            ->with(['booking.originHub', 'booking.destinationHub', 'booking.route.originPort', 'booking.route.destinationPort'])
            ->latest();

        if ($request->query('status') === 'UNPAID') {
            $query->whereIn('payment_status', AdmInvoice::OUTSTANDING);
        } elseif ($request->filled('status') && $request->status !== 'ALL') {
            $query->where('payment_status', $request->status);
        }

        $invoices = $query->paginate(10)->withQueryString();

        $stats = [
            'total_unpaid' => AdmInvoice::where('user_id', $user->id)->whereIn('payment_status', array_merge(AdmInvoice::OUTSTANDING, ['PENDING']))->sum('total_invoice_amount'),
            'total_paid' => AdmInvoice::where('user_id', $user->id)->where('payment_status', AdmInvoice::STATUS_PAID_SETTLED)->sum('total_invoice_amount'),
            'count_unpaid' => AdmInvoice::where('user_id', $user->id)->whereIn('payment_status', array_merge(AdmInvoice::OUTSTANDING, ['PENDING']))->count(),
            'count_paid' => AdmInvoice::where('user_id', $user->id)->where('payment_status', AdmInvoice::STATUS_PAID_SETTLED)->count(),
            'total_refunded' => AdmInvoice::where('user_id', $user->id)->whereIn('payment_status', ['REFUNDED', 'PARTIALLY_REFUNDED'])->sum('refunded_amount'),
            'count_refunded' => AdmInvoice::where('user_id', $user->id)->whereIn('payment_status', ['REFUNDED', 'PARTIALLY_REFUNDED'])->count(),
        ];

        return view('customer.invoices.index', [
            'role' => 'customer',
            'invoices' => $invoices,
            'stats' => $stats,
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
        $qrisData = $this->paygService->resolveOrGenerateCheckout($invoice, $user);

        return view('customer.invoices.show', [
            'role' => 'customer',
            'invoice' => $invoice,
            'qrisData' => $qrisData,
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

        $transactions = $invoice->paymentTransactions;
        $latestTx = $invoice->payment_status === AdmInvoice::STATUS_PAID_SETTLED
            ? ($transactions->firstWhere('payment_status', PaymentTransaction::STATUS_SETTLEMENT) ?? $transactions->first())
            : ($transactions->firstWhere('payment_status', PaymentTransaction::STATUS_PENDING) ?? $transactions->first());

        $qrString = (string) ($latestTx?->raw_gateway_payload['qr_string'] ?? '');
        $payableAmount = $latestTx
            ? (float) ($latestTx->payable_override_amount ?? $latestTx->amount)
            : (float) $invoice->total_invoice_amount;
        $qrSvg = ($invoice->payment_status !== AdmInvoice::STATUS_PAID_SETTLED && $qrString !== '')
            ? $this->paygService->renderQrSvg($qrString)
            : null;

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
            abort(403, 'Direct payment simulation is disabled.');
        }

        if ($invoice->payment_status === AdmInvoice::STATUS_PAID_SETTLED) {
            return back()->with('info', 'This invoice has already been settled.');
        }

        if ($invoice->isRefundedOrPartial() || $invoice->payment_status === AdmInvoice::STATUS_CANCELLED) {
            return back()->with('error', "This invoice is {$invoice->payment_status} and can no longer be paid.");
        }

        if (app(UnpaidBookingExpirationService::class)->cancelIfExpired($invoice)) {
            return back()->with('error', 'This invoice expired after 24 hours without payment and was automatically cancelled.');
        }

        $this->paygService->regenerateCheckout($invoice, $user);

        return redirect()->route('customer.invoices.show', $invoice->id)
            ->with('success', 'Fresh Dynamic QRIS code generated successfully.');
    }
}
