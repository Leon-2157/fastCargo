<?php

namespace App\Modules\Shared\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Shared\Services\ExchangeRateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CurrencyController extends Controller
{
    public function switch(Request $request, string $currency, ExchangeRateService $fx): JsonResponse|RedirectResponse
    {
        $normalized = strtoupper(trim($currency));
        abort_unless(in_array($normalized, ExchangeRateService::SUPPORTED_CURRENCIES, true), 404);

        if ($request->hasSession()) {
            $request->session()->put('currency', $normalized);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'currency' => $normalized,
                'rate_to_idr' => $fx->rateToIdr($normalized),
            ]);
        }

        return back();
    }
}
