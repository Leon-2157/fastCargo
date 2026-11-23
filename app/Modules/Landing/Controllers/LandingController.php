<?php

namespace App\Modules\Landing\Controllers;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\Route as CorridorRoute;
use App\Modules\Shared\Services\ExchangeRateService;
use App\Modules\Shared\Services\PublicPortalContextService;
use App\Modules\Shared\Services\RoutingEngineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

class LandingController extends Controller
{
    public function index(ExchangeRateService $fx)
    {
        $estimatorHubs = Port::query()
            ->activeApproved()
            ->orderBy('country_code')
            ->orderBy('city')
            ->get(['id', 'name', 'city', 'country_code', 'port_type']);

        return view('landing.index', [
            'waSupportPhone' => PublicPortalContextService::waSupportPhone(),
            'demoTrackingNumber' => PublicPortalContextService::demoTrackingNumber(),
            'aseanGateways' => PublicPortalContextService::aseanGateways(),
            'globeCorridors' => PublicPortalContextService::globeCorridors(),
            'estimatorHubs' => $estimatorHubs,
            'activeCurrency' => $fx->activeCurrency(),
            'fxRates' => $fx->allRates(),
        ]);
    }

    public function estimateRate(
        Request $request,
        RoutingEngineService $routingEngine,
        ExchangeRateService $fx
    ): JsonResponse {
        $validated = $request->validate([
            'origin_hub_id' => ['required', 'string', 'exists:ports,id'],
            'destination_hub_id' => ['required', 'string', 'exists:ports,id'],
            'weight_kg' => ['required', 'numeric', 'min:0.5', 'max:50000'],
            'service_tier' => ['required', 'string', Rule::in([
                OpsCargoBooking::SERVICE_TIER_REGULAR,
                OpsCargoBooking::SERVICE_TIER_EXPRESS,
            ])],
            'currency' => ['nullable', 'string', Rule::in(ExchangeRateService::SUPPORTED_CURRENCIES)],
        ]);

        $originHub = Port::findOrFail($validated['origin_hub_id']);
        $destHub = Port::findOrFail($validated['destination_hub_id']);
        $weightKg = (float) $validated['weight_kg'];
        $tier = strtoupper($validated['service_tier']);

        if ($tier === OpsCargoBooking::SERVICE_TIER_EXPRESS && $weightKg > RoutingEngineService::EXPRESS_MAX_WEIGHT_KG) {
            return response()->json([
                'success' => false,
                'message' => 'EXPRESS air tier is limited to 2,000 kg. Select REGULAR for heavier cargo.',
            ], 422);
        }

        $plan = $routingEngine->planRoute(
            $originHub,
            $destHub,
            $tier,
            'GENERAL_CARGO',
            $weightKg,
            max(0.01, round($weightKg / 200.0, 4))
        );

        $route = CorridorRoute::query()
            ->where('origin_port_id', $originHub->id)
            ->where('destination_port_id', $destHub->id)
            ->where('is_active', true)
            ->first();

        $etaDays = match (true) {
            $originHub->id === $destHub->id => 1,
            $tier === OpsCargoBooking::SERVICE_TIER_EXPRESS => max(1, (int) ($route?->transit_days ?? 1)),
            default => max(2, (int) ($route?->transit_days ?? ($originHub->country_code === $destHub->country_code ? 2 : 4))),
        };
        $etaHours = $originHub->id === $destHub->id ? 12 : $etaDays * 24;

        $displayCurrency = $fx->normalizeCurrency($validated['currency'] ?? $fx->activeCurrency());
        $converted = $fx->convertFromIdr((float) $plan['total_fee_idr'], $displayCurrency);
        $customerPortalUrl = rtrim((string) config('app.portal_urls.customer', 'http://customer.fastcargo.local:8080'), '/');

        return response()->json([
            'success' => true,
            'origin_hub' => [
                'id' => $originHub->id,
                'name' => $originHub->name,
                'city' => $originHub->city,
                'country_code' => $originHub->country_code,
            ],
            'destination_hub' => [
                'id' => $destHub->id,
                'name' => $destHub->name,
                'city' => $destHub->city,
                'country_code' => $destHub->country_code,
            ],
            'service_tier' => $plan['service_tier'],
            'linehaul_mode' => $plan['linehaul_mode'],
            'scope' => $plan['scope'],
            'legs_count' => count($plan['legs']),
            'weight_kg' => $weightKg,
            'total_idr' => (float) $plan['total_fee_idr'],
            'display_currency' => $converted['currency'],
            'display_amount' => $converted['amount'],
            'formatted_amount' => $converted['formatted'],
            'idr_formatted' => $fx->formatAmount((float) $plan['total_fee_idr'], 'IDR'),
            'rate_to_idr' => $converted['rate_to_idr'],
            'eta_days' => $etaDays,
            'eta_hours' => $etaHours,
            'book_url' => $customerPortalUrl.'/bookings/create?origin='.urlencode($originHub->id).'&destination='.urlencode($destHub->id).'&tier='.urlencode($plan['service_tier']),
        ]);
    }
}
