<?php

namespace App\Modules\Customer\Controllers;

use App\Modules\Customer\Services\CustomerDashboardMetricsService;
use App\Modules\Shared\Services\CockpitMapService;
use App\Modules\Shared\Services\ExchangeRateService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function __construct(public CockpitMapService $cockpitMapService) {}

    public function index(CustomerDashboardMetricsService $metrics, ExchangeRateService $fx): View
    {
        $user = Auth::guard('customer')->user();

        $dashboard = $metrics->buildFor($user, $fx->activeCurrency());
        $mapPayload = $this->cockpitMapService->buildCustomerPayload($user);
        $pageContext = [
            'active_shipments' => $dashboard['kpis']['active']['count'],
            'completed' => $dashboard['mode_sla']['sla']['delivered_count'],
            'unpaid_idr' => $dashboard['kpis']['unpaid']['amount_idr'],
            'credit_wallet_balance_idr' => $dashboard['credit_wallet']['balance_idr'],
            'customer_type' => $user->user_type,
            'recent_waybills' => collect($dashboard['consignments'])->take(5)->map(fn ($row) => [
                'tracking_number' => $row['tracking_number'], 'status' => $row['cargo_status'],
                'service_tier' => $row['service_tier'], 'legs_count' => $row['legs_count'], 'corridor' => $row['corridor'],
            ])->all(),
        ];

        return view('customer.dashboard.index', compact('user', 'dashboard', 'mapPayload', 'pageContext'))->with('role', 'customer');
    }

    public function mapData(Request $request): JsonResponse
    {
        $user = Auth::guard('customer')->user();
        $focusId = $request->query('focus_booking_id');

        return response()->json($this->cockpitMapService->buildCustomerPayload($user, is_string($focusId) && $focusId !== '' ? $focusId : null));
    }
}
