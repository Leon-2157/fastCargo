<?php

namespace App\Modules\Customer\Livewire\Concerns;

use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\ComplianceScreeningService;
use App\Modules\Shared\Services\LandedCostEstimatorService;

trait HandlesCustomsScreening
{
    public bool $reviewingCheckout = false;

    public function openCustomsReview(): void
    {
        $this->validateActiveHubSelection();
        $this->validateStepTwoFields();
        $this->recalculateSummary();
        $this->validateRoutingSafety();
        $this->validateCustomsScreening();
        if ($this->isDomesticRoute()) {
            $this->reviewingCheckout = false;
            $this->reviewingPayment = true;
            $this->dispatch('wizard-step-changed', step: 3);

            return;
        }
        $this->reviewingCheckout = true;
        $this->dispatch('wizard-step-changed', step: 3);
    }

    public function editCustomsReview(): void
    {
        $this->reviewingCheckout = false;
        $this->reviewingPayment = false;
        $this->dispatch('wizard-step-changed', step: 2);
    }

    protected function customsScreening(?array $plannedLegs = null): array
    {
        if (! $this->hsCode && ! array_filter(array_column($this->items, 'item_name'))) {
            return [];
        }

        $modes = array_column($plannedLegs ?? $this->plannedLegs, 'transport_mode');
        if ($modes === [] && $this->serviceTier === 'EXPRESS' && $this->originPortId !== $this->destinationPortId) {
            $modes = ['AIR'];
        }

        return app(ComplianceScreeningService::class)->screen(
            $this->hsCode,
            array_column($this->items, 'item_name'),
            $modes,
            $this->destinationPortId ? Port::find($this->destinationPortId)?->country_code : null,
        );
    }

    protected function validateCustomsScreening(?array $plannedLegs = null): void
    {
        app(ComplianceScreeningService::class)->assertAllowed($this->customsScreening($plannedLegs));
    }

    protected function landedCostEstimate(): ?array
    {
        if (! $this->originPortId || ! $this->destinationPortId) {
            return null;
        }

        $ports = Port::query()->whereKey([$this->originPortId, $this->destinationPortId])->pluck('country_code', 'id');

        return app(LandedCostEstimatorService::class)->estimate(
            $ports->get($this->originPortId),
            $ports->get($this->destinationPortId),
            (float) $this->declaredValue,
            (float) $this->estimatedFreight,
        );
    }
}
