<?php

namespace App\Modules\Customer\Controllers;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Services\Documents\ShipmentDocumentGenerator;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
use App\Modules\Shared\Services\PromoCheckoutService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class BookingController extends Controller
{
    /**
     * Display a listing of the customer's cargo bookings.
     */
    public function index(Request $request)
    {
        $user = Auth::guard('customer')->user();

        $query = OpsCargoBooking::where('shipper_id', $user->id)
            ->with(['originHub', 'destinationHub', 'route.originPort', 'route.destinationPort', 'items', 'shipmentLegs', 'invoices'])
            ->latest();

        $statusFilter = strtoupper((string) $request->input('status', 'ALL'));
        if ($statusFilter === 'UNPAID') {
            $query->where('cargo_status', '!=', 'CANCELLED')
                ->whereHas('invoices', fn ($q) => $q->whereIn('payment_status', ['UNPAID', 'PENDING', 'OVERDUE']));
        } elseif ($statusFilter === 'ACTIVE_TRANSIT') {
            $query->whereIn('cargo_status', ['BOOKED', 'GATE_IN', 'IN_TRANSIT', 'SAILING', 'OUT_FOR_DELIVERY']);
        } elseif ($statusFilter === 'HOLD') {
            $query->onHold();
        } elseif ($statusFilter === 'CUSTOMS_HOLD') {
            $query->whereIn('cargo_status', ['CUSTOMS_INSPECTION', 'WEATHER_HOLD', 'CLAIM_HOLD']);
        } elseif ($statusFilter !== '' && $statusFilter !== 'ALL') {
            $query->where('cargo_status', $statusFilter);
        }

        if ($request->filled('search')) {
            $term = trim($request->search);
            $query->where('tracking_number', 'LIKE', "%{$term}%");
        }

        $bookings = $query->paginate(10)->withQueryString();

        $counts = [
            'total' => OpsCargoBooking::where('shipper_id', $user->id)->count(),
            'unpaid' => OpsCargoBooking::where('shipper_id', $user->id)->where('cargo_status', '!=', 'CANCELLED')->whereHas('invoices', fn ($q) => $q->whereIn('payment_status', ['UNPAID', 'PENDING', 'OVERDUE']))->count(),
            'booked' => OpsCargoBooking::where('shipper_id', $user->id)->where('cargo_status', 'BOOKED')->count(),
            'in_transit' => OpsCargoBooking::where('shipper_id', $user->id)->whereIn('cargo_status', ['BOOKED', 'GATE_IN', 'IN_TRANSIT', 'SAILING', 'OUT_FOR_DELIVERY'])->count(),
            'on_hold' => OpsCargoBooking::where('shipper_id', $user->id)->onHold()->count(),
            'customs_hold' => OpsCargoBooking::where('shipper_id', $user->id)->whereIn('cargo_status', ['CUSTOMS_INSPECTION', 'WEATHER_HOLD', 'CLAIM_HOLD'])->count(),
            'delivered' => OpsCargoBooking::where('shipper_id', $user->id)->where('cargo_status', 'DELIVERED')->count(),
            'cancelled' => OpsCargoBooking::where('shipper_id', $user->id)->where('cargo_status', 'CANCELLED')->count(),
        ];

        return view('customer.cargo_bookings.index', [
            'role' => 'customer',
            'bookings' => $bookings,
            'counts' => $counts,
        ]);
    }

    /**
     * Show the booking wizard.
     */
    public function create()
    {
        return view('customer.cargo_bookings.create', [
            'role' => 'customer',
        ]);
    }

    /**
     * Display details of a specific cargo booking.
     */
    public function show(string $id)
    {
        $user = Auth::guard('customer')->user();

        $booking = OpsCargoBooking::where('shipper_id', $user->id)
            ->where('id', $id)
            ->with([
                'originHub',
                'destinationHub',
                'shipmentLegs.fromHub',
                'shipmentLegs.toHub',
                'route.originPort',
                'route.destinationPort',
                'items',
                'trackingEvents' => fn ($q) => $q->orderBy('event_timestamp', 'desc'),
                'invoices.paymentTransactions',
                'manifests.originPort',
                'manifests.destinationPort',
                'assignedOperator.user',
                'epod',
                'inspectionPhotos',
                'customsDocuments',
                'rating',
                'customerClaims' => fn ($query) => $query->latest(),
                'escrowLedger',
            ])
            ->firstOrFail();

        return view('customer.cargo_bookings.show', [
            'role' => 'customer',
            'booking' => $booking,
            'routeGeometry' => app(RouteGeometryService::class)->buildBookingGeometryPayload($booking, 'detailed'),
            'liveSnapshot' => app(LiveTelemetryCacheService::class)->buildBookingSnapshot($booking),
        ]);
    }

    /**
     * Cancel an eligible cargo booking.
     */
    public function cancel(string $id)
    {
        return DB::transaction(fn () => $this->cancelUnpaidBooking($id), 3);
    }

    private function cancelUnpaidBooking(string $id)
    {
        $user = Auth::guard('customer')->user();

        $booking = OpsCargoBooking::where('shipper_id', $user->id)
            ->with(['originHub', 'route.originPort', 'invoices'])
            ->where('id', $id)
            ->firstOrFail();

        $invoices = $booking->invoices()->lockForUpdate()->get();
        $booking = OpsCargoBooking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

        if ($invoices->contains('payment_status', 'PAID_SETTLED')) {
            return back()->with('error', 'Paid consignments cannot be cancelled directly.');
        }

        if (! in_array($booking->cargo_status, ['DRAFT', 'BOOKED'])) {
            return back()->with('error', 'Booking cannot be cancelled once cargo processing or dispatch has begun.');
        }

        foreach ($invoices->whereIn('payment_status', ['UNPAID', 'OVERDUE', 'PARTIALLY_PAID']) as $invoice) {
            app(PromoCheckoutService::class)->release($invoice);
            $invoice->update(['payment_status' => 'CANCELLED']);
            $invoice->paymentTransactions()->where('payment_status', 'PENDING')->update(['payment_status' => 'EXPIRED']);
        }

        $booking->update([
            'cargo_status' => 'CANCELLED',
        ]);

        $originPort = $booking->originHub ?? $booking->route?->originPort;
        OpsTrackingEvent::create([
            'cargo_booking_id' => $booking->id,
            'event_name' => 'Consignment Cancelled by Shipper',
            'current_status' => 'CANCELLED',
            'latitude' => $originPort?->latitude ?? 0,
            'longitude' => $originPort?->longitude ?? 0,
            'event_timestamp' => now(),
        ]);

        return redirect()->route('customer.bookings.index')
            ->with('success', "Booking {$booking->tracking_number} has been cancelled successfully.");
    }

    public function downloadLabel(string $id, ShipmentDocumentGenerator $generator): Response
    {
        $user = Auth::guard('customer')->user();
        $booking = OpsCargoBooking::where('shipper_id', $user->id)
            ->where('id', $id)
            ->firstOrFail();

        $binary = $generator->renderShippingLabelPdf($booking);

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$generator->shippingLabelFilename($booking).'"',
        ]);
    }
}
