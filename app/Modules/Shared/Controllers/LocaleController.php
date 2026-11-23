<?php

namespace App\Modules\Shared\Controllers;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LocaleController extends Controller
{
    private const SUPPORTED = ['en', 'id'];

    public function switch(Request $request, string $locale): JsonResponse|RedirectResponse
    {
        $normalized = strtolower(trim($locale));
        abort_unless(in_array($normalized, self::SUPPORTED, true), 404);

        if ($request->hasSession()) {
            $request->session()->put('locale', $normalized);
        }

        foreach (['customer', 'operator', 'admin', 'web'] as $guard) {
            $user = auth($guard)->user();
            if ($user && ($user->locale ?? null) !== $normalized) {
                $user->forceFill(['locale' => $normalized])->save();
            }
        }

        app()->setLocale($normalized);
        Carbon::setLocale($normalized);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'locale' => $normalized,
            ]);
        }

        return back();
    }
}
