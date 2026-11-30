<?php

namespace App\Modules\Shared\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

// Ensure the authenticated operator has a valid Country Operator profile configured.
class EnsureOperatorScope
{
    public function handle(Request $request, Closure $next, ?string $requiredScope = null): Response
    {
        $user = Auth::guard('operator')->user();
        $profile = $user?->operatorProfile;

        if (! $profile || ! filled($profile->country_code)) {
            abort(403, __('Operator country profile is not configured.'));
        }

        return $next($request);
    }
}
