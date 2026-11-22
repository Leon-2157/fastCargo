<?php

namespace App\Modules\Shared\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Enforce 2FA verification per portal using isolated session keys.
class EnsureTwoFactorVerified
{
    public static function sessionKeyForPortal(string $portal): string
    {
        return match ($portal) {
            'admin' => 'admin_two_factor_verified',
            'operator' => 'operator_two_factor_verified',
            default => 'customer_two_factor_verified',
        };
    }

    public function handle(Request $request, Closure $next): Response
    {
        $portal = $this->resolvePortalPrefix($request->getHost());
        $verificationKey = self::sessionKeyForPortal($portal);

        if (! $request->session()->get($verificationKey)) {
            $user = $request->user($portal) ?? $request->user();

            if ($user && empty($user->two_factor_secret)) {
                return redirect()->route("{$portal}.2fa.setup");
            }

            return redirect()->route("{$portal}.2fa.challenge");
        }

        return $next($request);
    }

    private function resolvePortalPrefix(string $host): string
    {
        if ($host === config('app.domains.admin') || str_starts_with($host, 'admin.')) {
            return 'admin';
        }

        if ($host === config('app.domains.operator') || str_starts_with($host, 'operator.')) {
            return 'operator';
        }

        return 'customer';
    }
}
