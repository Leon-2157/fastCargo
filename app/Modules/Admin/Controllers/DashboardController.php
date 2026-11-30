<?php

namespace App\Modules\Admin\Controllers;

use App\Modules\Admin\Services\AdminMapService;
use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\AdmOperatorInvitation;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\User;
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
        $user = Auth::guard('admin')->user();

        $totalUsersCount = User::count();
        $pendingOperatorApplications = AdmOperatorInvitation::where('status', 'PENDING_REVIEW')->count();
        $totalEscrowLocked = AdmEscrowLedger::totalHeldAmount();
        $totalRevenueInvoiced = (float) AdmInvoice::where('payment_status', AdmInvoice::STATUS_PAID_SETTLED)
            ->selectRaw('COALESCE(SUM(total_invoice_amount + COALESCE(credit_used_idr, 0)), 0) as total')->value('total')
            + (float) AdmEscrowLedger::sum('demurrage_amount');

        $recentBookings = OpsCargoBooking::with(['shipper', 'originHub', 'destinationHub', 'route.originPort', 'route.destinationPort'])
            ->latest()
            ->take(5)
            ->get();

        $activeShipmentsCount = app(AdminMapService::class)->activeShipments()->count();
        $pendingIncidents = OpsIncidentEscalation::whereIn('approval_status', OpsIncidentEscalation::PENDING_STATUSES);
        $openIncidentsCount = (clone $pendingIncidents)->count();
        $pendingHubsQuery = Port::where('approval_status', Port::APPROVAL_PENDING);
        $pendingHubsCount = (clone $pendingHubsQuery)->count();
        $pendingHubs = $pendingHubsQuery->latest()->take(4)->get();
        $pendingInvitations = AdmOperatorInvitation::where('status', 'PENDING_REVIEW')->latest()->take(4)->get();
        $openIncidents = $pendingIncidents->with('cargoBooking')->latest()->take(4)->get();

        $mapPayload = $this->cockpitMapService->buildAdminPayload();

        $pageContext = [
            'admin' => $user->name,
            'role' => $user->admin_role ?? 'SUPER_ADMIN',
            'total_users' => $totalUsersCount,
            'pending_applications' => $pendingOperatorApplications,
            'escrow_locked_idr' => (float) $totalEscrowLocked,
            'total_settled_idr' => (float) $totalRevenueInvoiced,
            'recent_bookings' => $recentBookings->map(fn (OpsCargoBooking $b): array => [
                'tracking_number' => $b->tracking_number,
                'status' => $b->cargo_status,
                'service_tier' => $b->service_tier ?? 'REGULAR',
                'corridor' => ($b->originHub?->id ?? $b->route?->originPort?->id ?? '').'->'.($b->destinationHub?->id ?? $b->route?->destinationPort?->id ?? ''),
            ])->all(),
        ];

        return view('admin.dashboard.index', compact(
            'user',
            'totalUsersCount',
            'pendingOperatorApplications',
            'totalEscrowLocked',
            'totalRevenueInvoiced',
            'activeShipmentsCount',
            'openIncidentsCount',
            'pendingHubsCount',
            'pendingHubs',
            'pendingInvitations',
            'openIncidents',
            'recentBookings',
            'mapPayload',
            'pageContext'
        ))->with('role', 'admin');
    }

    public function mapData(Request $request): JsonResponse
    {
        $focusId = $request->query('focus_booking_id');

        return response()->json($this->cockpitMapService->buildAdminPayload(is_string($focusId) && $focusId !== '' ? $focusId : null));
    }
}
