<?php

namespace App\Modules\Shared\Services;

use App\Modules\Admin\Services\AdminMapService;
use App\Modules\Customer\Services\CustomerMapService;
use App\Modules\Operator\Services\OperatorMapService;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\Route;
use App\Modules\Shared\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

class CockpitMapService
{
    public function __construct(
        private readonly AdminMapService $adminMapService,
        private readonly OperatorMapService $operatorMapService,
        private readonly CustomerMapService $customerMapService,
    ) {}

    public static function activeHubs(): Collection
    {
        return Cache::remember('cockpit:active_hubs', 60, fn () => Port::activeApproved()->orderBy('id')->get());
    }

    public static function activeCorridors(): Collection
    {
        return Cache::remember('cockpit:routes', 60, fn () => Route::where('is_active', true)
            ->whereHas('originPort', fn ($query) => $query->activeApproved())
            ->whereHas('destinationPort', fn ($query) => $query->activeApproved())
            ->with(['originPort', 'destinationPort'])->orderBy('id')->get());
    }

    /**
     * @return array<string, mixed>
     */
    public function buildAdminPayload(?string $focusBookingId = null): array
    {
        return $this->adminMapService->buildCockpitSummaryPayload($focusBookingId);
    }

    /**
     * @return array<string, mixed>
     */
    public function buildOperatorPayload(User $user, ?string $focusBookingId = null): array
    {
        if ($user->operatorProfile?->isCountryOperator()) {
            return $this->operatorMapService->buildCountryRoutesPayload($user, $focusBookingId);
        }

        return $this->operatorMapService->buildHubOperatorPayload($user, $focusBookingId);
    }

    /**
     * @return array<string, mixed>
     */
    public function buildCustomerPayload(User $user, ?string $focusBookingId = null): array
    {
        return $this->customerMapService->buildCustomerPayload($user, $focusBookingId);
    }
}
