<?php

namespace App\Modules\Customer\Controllers;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Services\CockpitMapService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function __construct(public CockpitMapService $cockpitMapService) {}

    public function index(Request $request): View
    {
        $user = Auth::guard('customer')->user();

        $activeBookingsCount = OpsCargoBooking::where('shipper_id', $user->id)
            ->whereNotIn('cargo_status', ['DELIVERED', 'CANCELLED'])
            ->count();

        $deliveredBookingsCount = OpsCargoBooking::where('shipper_id', $user->id)
            ->where('cargo_status', 'DELIVERED')
            ->count();

        $recentBookings = OpsCargoBooking::where('shipper_id', $user->id)
            ->with(['originHub', 'destinationHub', 'route.originPort', 'route.destinationPort'])
            ->withCount('shipmentLegs')
            ->latest()
            ->take(5)
            ->get();

        $unpaidInvoices = AdmInvoice::where('user_id', $user->id)
            ->where('payment_status', 'UNPAID')
            ->sum('total_invoice_amount');

        $mapPayload = $this->cockpitMapService->buildCustomerPayload($user);

        $pageContext = [
            'active_shipments' => $activeBookingsCount,
            'completed' => $deliveredBookingsCount,
            'unpaid_idr' => (float) $unpaidInvoices,
            'customer_type' => $user->user_type,
            'recent_waybills' => $recentBookings->map(fn (OpsCargoBooking $b): array => [
                'tracking_number' => $b->tracking_number,
                'status' => $b->cargo_status,
                'service_tier' => $b->service_tier ?? 'REGULAR',
                'legs_count' => $b->shipment_legs_count,
                'corridor' => ($b->originHub?->id ?? $b->route?->originPort?->id ?? '').'->'.($b->destinationHub?->id ?? $b->route?->destinationPort?->id ?? ''),
            ])->all(),
        ];

        return view('customer.dashboard.index', compact(
            'user',
            'activeBookingsCount',
            'deliveredBookingsCount',
            'recentBookings',
            'unpaidInvoices',
            'mapPayload',
            'pageContext'
        ))->with('role', 'customer');
    }

    public function mapData(Request $request): JsonResponse
    {
        $user = Auth::guard('customer')->user();
        $focusId = $request->query('focus_booking_id');

        return response()->json($this->cockpitMapService->buildCustomerPayload($user, is_string($focusId) && $focusId !== '' ? $focusId : null));
    }
}
