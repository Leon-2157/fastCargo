<?php

namespace App\Modules\Api\Middleware;

use App\Modules\Shared\Middleware\EnsureOperatorIpWhitelist;
use App\Modules\Shared\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureApiAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user->tokenCan($user->user_type), 403);
        $this->check($user, $request);

        return $next($request);
    }

    public function check(User $user, Request $request): void
    {
        abort_unless($user->isActive() && ! $user->anonymized_at, 403, 'Account unavailable.');
        if ($user->isRetail()) {
            abort_unless($user->hasVerifiedEmail(), 403, 'Verify your email before signing in.');
        } elseif ($user->isOperator()) {
            app(EnsureOperatorIpWhitelist::class)->assertAllowed($request);
            abort_unless(filled($user->operatorProfile?->country_code), 403, 'Operator country profile is not configured.');
        } else {
            abort_unless($user->isAdmin(), 403);
        }
    }
}
