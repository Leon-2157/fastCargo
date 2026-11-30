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
        $rows = Cache::remember(
            'cockpit:active_hubs',
            60,
            fn (): array => Port::activeApproved()->orderBy('id')->get()
                ->map(fn (Port $p): array => $p->getRawOriginal())
                ->all()
        );

        return Port::hydrate(is_array($rows) ? $rows : []);
    }

    public static function activeCorridors(): Collection
    {
        $rows = Cache::remember(
            'cockpit:routes',
            60,
            fn (): array => Route::where('is_active', true)
                ->whereHas('originPort', fn ($query) => $query->activeApproved())
                ->whereHas('destinationPort', fn ($query) => $query->activeApproved())
                ->with(['originPort', 'destinationPort'])
                ->orderBy('id')
                ->get()
                ->map(fn (Route $r): array => [
                    'route' => $r->getRawOriginal(),
                    'origin' => $r->originPort?->getRawOriginal(),
                    'destination' => $r->destinationPort?->getRawOriginal(),
                ])
                ->all()
        );

        if (! is_array($rows)) {
            return new Collection;
        }

        $routes = new Collection;
        foreach ($rows as $row) {
            if (! is_array($row) || ! isset($row['route'])) {
                continue;
            }
            $route = (new Route)->newFromBuilder($row['route']);
            if (is_array($row['origin'] ?? null)) {
                $route->setRelation('originPort', (new Port)->newFromBuilder($row['origin']));
            }
            if (is_array($row['destination'] ?? null)) {
                $route->setRelation('destinationPort', (new Port)->newFromBuilder($row['destination']));
            }
            $routes->push($route);
        }

        return $routes;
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
        return $this->operatorMapService->buildCountryOverviewPayload($user, $focusBookingId);
    }

    /**
     * @return array<string, mixed>
     */
    public function buildCustomerPayload(User $user, ?string $focusBookingId = null): array
    {
        return $this->customerMapService->buildCustomerPayload($user, $focusBookingId);
    }
}
