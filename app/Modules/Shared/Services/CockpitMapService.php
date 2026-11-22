<?php

namespace App\Modules\Shared\Services;

use App\Modules\Admin\Services\AdminMapService;
use App\Modules\Customer\Services\CustomerMapService;
use App\Modules\Operator\Services\OperatorMapService;
use App\Modules\Shared\Models\User;

class CockpitMapService
{
    public function __construct(
        private readonly AdminMapService $adminMapService,
        private readonly OperatorMapService $operatorMapService,
        private readonly CustomerMapService $customerMapService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function buildAdminPayload(): array
    {
        return $this->adminMapService->buildCockpitSummaryPayload();
    }

    /**
     * @return array<string, mixed>
     */
    public function buildOperatorPayload(User $user): array
    {
        if ($user->operatorProfile?->isCountryOperator()) {
            return $this->operatorMapService->buildCountryRoutesPayload($user);
        }

        return $this->operatorMapService->buildHubOperatorPayload($user);
    }

    /**
     * @return array<string, mixed>
     */
    public function buildCustomerPayload(User $user): array
    {
        return $this->customerMapService->buildCustomerPayload($user);
    }
}
