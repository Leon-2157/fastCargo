<?php

namespace App\Modules\Shared\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Isolate session cookies per portal subdomain so concurrent portal tabs never overwrite each other's CSRF/session state.
class ResolvePortalSessionCookie
{
    public function handle(Request $request, Closure $next): Response
    {
        $cookieName = self::cookieNameForHost($request->getHost());

        config(['session.cookie' => $cookieName]);

        if (app()->resolved('session')) {
            $sessionManager = app('session');
            if (method_exists($sessionManager, 'getDrivers') && $sessionManager->getDrivers() !== []) {
                $driver = $sessionManager->driver();
                if (method_exists($driver, 'setName')) {
                    $driver->setName($cookieName);
                }
            }
        }

        return $next($request);
    }

    public static function cookieNameForHost(string $host): string
    {
        $normalized = strtolower(trim($host));

        if ($normalized === strtolower((string) config('app.domains.admin')) || str_starts_with($normalized, 'admin.')) {
            return 'fastcargo_admin_session';
        }

        if ($normalized === strtolower((string) config('app.domains.operator')) || str_starts_with($normalized, 'operator.')) {
            return 'fastcargo_operator_session';
        }

        if ($normalized === strtolower((string) config('app.domains.customer')) || str_starts_with($normalized, 'customer.')) {
            return 'fastcargo_customer_session';
        }

        return 'fastcargo_session';
    }
}
