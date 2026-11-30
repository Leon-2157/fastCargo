<?php

namespace App\Modules\Shared\Middleware;

use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetApplicationLocale
{
    private const SUPPORTED = ['en', 'id'];

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $this->resolveLocale($request);

        app()->setLocale($locale);
        Carbon::setLocale($locale);

        return $next($request);
    }

    private function resolveLocale(Request $request): string
    {
        $sessionLocale = $request->hasSession() ? $request->session()->get('locale') : null;
        if (is_string($sessionLocale) && in_array($sessionLocale, self::SUPPORTED, true)) {
            return $sessionLocale;
        }

        foreach (['customer', 'operator', 'admin', 'web'] as $guard) {
            $user = auth($guard)->user();
            if ($user && is_string($user->locale ?? null) && in_array($user->locale, self::SUPPORTED, true)) {
                return $user->locale;
            }
        }

        $fallback = (string) config('app.locale', 'en');

        return in_array($fallback, self::SUPPORTED, true) ? $fallback : 'en';
    }
}
