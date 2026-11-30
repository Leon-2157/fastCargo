<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

class AuthLoginGuardService
{
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 900;

    public function throttleKey(string $portal, string $identifier, ?string $ip): string
    {
        return "login_guard:{$portal}:".sha1(mb_strtolower(trim($identifier)).'|'.($ip ?? '0.0.0.0'));
    }

    public function ensureNotLockedOut(string $portal, string $identifier, Request $request, ?User $matchedUser = null): ?string
    {
        $key = $this->throttleKey($portal, $identifier, $request->ip());
        if (! RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            return null;
        }

        $seconds = max(1, RateLimiter::availableIn($key));
        if (Cache::add("lockout_logged:{$key}", 1, $seconds)) {
            AuditLogService::record(
                'LOGIN_LOCKOUT_TRIGGERED',
                'users',
                $matchedUser?->id,
                after: ['portal' => $portal, 'duration_seconds' => self::DECAY_SECONDS],
                request: $request,
                actorType: 'SYSTEM',
            );
        }

        $minutes = (int) ceil($seconds / 60);

        return __('Too many failed sign-in attempts. Please wait :minutes minutes (:seconds seconds) before trying again.', [
            'minutes' => $minutes,
            'seconds' => $seconds,
        ]);
    }

    public function recordFailedAttempt(string $key): void
    {
        RateLimiter::hit($key, self::DECAY_SECONDS);
    }

    public function clearAttempts(string $key): void
    {
        RateLimiter::clear($key);
    }

    public function redirectIntendedForPortal(Request $request, string $expectedHost, string $fallbackRoute): RedirectResponse
    {
        $intended = $request->session()->pull('url.intended');
        if (is_string($intended) && ! str_contains($intended, '\\') && ! preg_match('/[\x00-\x20\x7F]/', $intended)) {
            $url = parse_url($intended);
            if ($url !== false) {
                $relative = str_starts_with($intended, '/') && ! str_starts_with($intended, '//');
                $absolute = in_array(strtolower($url['scheme'] ?? ''), ['http', 'https'], true)
                    && in_array(strtolower($url['host'] ?? ''), [$request->getHost(), strtolower($expectedHost)], true)
                    && ! isset($url['user'])
                    && ! isset($url['pass']);

                if ($relative || $absolute) {
                    return redirect()->to($intended);
                }
            }
        }

        return redirect()->route($fallbackRoute);
    }
}
