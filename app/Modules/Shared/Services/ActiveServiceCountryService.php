<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Models\AdmOperatorInvitation;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ActiveServiceCountryService
{
    public const ASEAN_CORE = ['ID', 'SG', 'MY', 'TH', 'VN', 'PH', 'MM', 'KH', 'LA', 'BN'];

    private const CACHE_KEY = 'fc.geo.service-countries.v1';

    public static function observeChanges(): void
    {
        foreach ([Port::class, OpsOperatorProfile::class, User::class, AdmOperatorInvitation::class] as $model) {
            $invalidate = static function (): void {
                Cache::forget(self::CACHE_KEY);
                if (DB::transactionLevel() > 0) {
                    DB::afterCommit(fn () => Cache::forget(self::CACHE_KEY));
                }
            };
            $model::saved($invalidate);
            $model::deleted($invalidate);
        }
    }

    private function states(): array
    {
        $resolve = static function (): array {
            $registered = AdmOperatorInvitation::where('status', AdmOperatorInvitation::STATUS_REGISTERED)
                ->whereNotNull('assigned_country_code')->distinct()->pluck('assigned_country_code');
            $operators = OpsOperatorProfile::whereHas('user', fn ($q) => $q->where('status', 'ACTIVE'))->pluck('country_code');
            $active = Port::serviceable()->distinct()->pluck('country_code')
                ->intersect($registered->merge($operators))->merge(self::ASEAN_CORE)->unique()->values();
            $configured = Port::distinct()->pluck('country_code')->merge(OpsOperatorProfile::distinct()->pluck('country_code'))->merge($registered);

            return ['active' => $active->all(), 'suspended' => $configured->filter()->unique()->diff($active)->values()->all()];
        };

        return DB::transactionLevel() > 0 ? $resolve() : Cache::remember(self::CACHE_KEY, 30, $resolve);
    }

    public function activeCodes(): array
    {
        return $this->states()['active'];
    }

    public function state(string $code): string
    {
        $states = $this->states();
        if (in_array($code, $states['active'], true)) {
            return 'ACTIVE';
        }

        return in_array($code, $states['suspended'], true) ? 'SUSPENDED' : 'LOCKED';
    }

    public function mapCountryStatesPayload(): array
    {
        return $this->states() + ['names' => app(CountryDirectoryService::class)->allCountriesList()];
    }
}
