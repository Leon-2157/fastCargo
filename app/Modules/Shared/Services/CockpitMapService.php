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
