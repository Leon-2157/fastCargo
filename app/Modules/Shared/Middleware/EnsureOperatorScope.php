<?php

namespace App\Modules\Shared\Middleware;

use App\Modules\Shared\Models\OpsOperatorProfile;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

// Enforce strict URL and dashboard separation between Country Operator (ON) and Hub Officer (PJH).
class EnsureOperatorScope
{
    public function handle(Request $request, Closure $next, string $requiredScope): Response
    {
        $user = Auth::guard('operator')->user();
        $profile = $user?->operatorProfile;

        if (! $profile) {
            abort(403, 'Operator profile is not configured.');
        }

        $isCountryOperator = $profile->scope_level === OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR;

        if ($requiredScope === 'country' && ! $isCountryOperator) {
            abort(403, 'Access denied: Country Operator scope required.');
        }

        if ($requiredScope === 'hub' && $isCountryOperator) {
            abort(403, 'Access denied: Hub Officer terminal scope required.');
        }

        return $next($request);
    }
}
