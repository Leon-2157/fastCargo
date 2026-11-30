<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use DateTimeInterface;
use DateTimeZone;
use Throwable;

class UserTimezoneService
{
    public const DEFAULT_TIMEZONE = 'Asia/Jakarta';

    public function resolve(?User $user = null): string
    {
        $user ??= $this->resolveAuthenticatedUser();
        $timezone = is_string($user?->timezone) ? trim($user->timezone) : '';

        if ($timezone !== '' && in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            return $timezone;
        }

        return self::DEFAULT_TIMEZONE;
    }

    public function format(mixed $dt, ?User $user = null, string $format = 'd M Y H:i'): string
    {
        $carbon = $this->toUtcCarbon($dt);
        if (! $carbon) {
            return '';
        }

        $locale = app()->getLocale() ?: 'en';

        return $carbon->copy()
            ->setTimezone($this->resolve($user))
            ->locale($locale)
            ->translatedFormat($format);
    }

    public function parseLocalInputToUtc(?string $localInput, ?User $user = null): ?Carbon
    {
        if ($localInput === null || trim($localInput) === '') {
            return null;
        }

        try {
            return Carbon::parse(trim($localInput), $this->resolve($user))->utc();
        } catch (Throwable) {
            return null;
        }
    }

    public function formatForLocalInput(mixed $dt, ?User $user = null): string
    {
        $carbon = $this->toUtcCarbon($dt);
        if (! $carbon) {
            return '';
        }

        return $carbon->copy()
            ->setTimezone($this->resolve($user))
            ->format('Y-m-d\TH:i');
    }

    private function toUtcCarbon(mixed $dt): ?Carbon
    {
        if ($dt === null || $dt === '') {
            return null;
        }

        if ($dt instanceof CarbonInterface) {
            return Carbon::instance($dt)->utc();
        }

        if ($dt instanceof DateTimeInterface) {
            return Carbon::instance($dt)->utc();
        }

        if (is_int($dt) || (is_string($dt) && is_numeric($dt))) {
            return Carbon::createFromTimestamp((int) $dt, 'UTC');
        }

        if (! is_string($dt)) {
            return null;
        }

        try {
            return Carbon::parse(trim($dt), 'UTC')->utc();
        } catch (Throwable) {
            return null;
        }
    }

    private function resolveAuthenticatedUser(): ?User
    {
        if (app()->bound('request')) {
            $requestUser = request()->user();
            if ($requestUser instanceof User) {
                return $requestUser;
            }
        }

        $host = app()->bound('request') ? (string) request()->getHost() : '';
        $guardOrder = match (true) {
            str_starts_with($host, 'admin.') => ['admin', 'operator', 'customer', 'web'],
            str_starts_with($host, 'operator.') => ['operator', 'admin', 'customer', 'web'],
            default => ['customer', 'operator', 'admin', 'web'],
        };

        foreach ($guardOrder as $guard) {
            $user = auth($guard)->user();
            if ($user instanceof User) {
                return $user;
            }
        }

        return null;
    }
}
