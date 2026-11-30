<?php

namespace App\Modules\Customer\Livewire\Concerns;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
use App\Modules\Shared\Services\RoutingEngineService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

trait HandlesCargoCalculation
{
    public function updatedHsCode(?string $value = null): void
    {
        $code = trim((string) ($value ?? $this->hsCode));
        if ($code === '') {
            $this->recalculateSummary();

            return;
        }

        $hsRow = DB::table('hs_codes')->where('code', $code)->first();
        if ($hsRow) {
            $this->resetErrorBag('cargoType');
            $isReefer = Str::contains(
                strtolower((string) $hsRow->category.' '.(string) $hsRow->description),
                ['reefer', 'cold-chain', 'dairy', 'seafood', 'perishable', 'frozen']
            );

            if ((bool) $hsRow->is_dangerous) {
                $this->cargoType = 'DANGEROUS_GOODS';
                foreach ($this->items as $i => $item) {
                    $this->items[$i]['is_dangerous_good'] = true;
                }
            } else {
                foreach ($this->items as $i => $item) {
                    $this->items[$i]['is_dangerous_good'] = false;
                }

                if ($isReefer) {
                    $this->cargoType = 'REEFER_PERISHABLE';
                } elseif ($this->cargoType === 'DANGEROUS_GOODS' || $this->cargoType === '') {
                    $this->cargoType = 'GENERAL_CARGO';
                }
            }
        }

        $this->recalculateSummary();
    }

    public function updatedCargoType(): void
    {
        $currentHsCode = trim((string) $this->hsCode);
        if ($currentHsCode !== '') {
            $isDangerousHs = DB::table('hs_codes')->where('code', $currentHsCode)->value('is_dangerous');
            if ($isDangerousHs && $this->cargoType !== 'DANGEROUS_GOODS') {
                $this->cargoType = 'DANGEROUS_GOODS';
                $this->addError('cargoType', __('Selected HS Code (:code) is classified as Hazardous Material. Cargo classification is locked to Dangerous Goods.', ['code' => $currentHsCode]));
            }
        }

        if ($this->cargoType !== 'DANGEROUS_GOODS') {
            foreach ($this->items as $i => $item) {
                $this->items[$i]['is_dangerous_good'] = false;
            }
        }

        $this->recalculateSummary();
    }

    public function updatedDeclaredValue(): void
    {
        $this->recalculateSummary();
    }

    public function updatedItems(mixed $value = null, ?string $key = null): void
    {
        if ($key !== null && str_ends_with($key, '.is_dangerous_good')) {
            $anyItemDg = collect($this->items)->contains(fn (array $item): bool => ! empty($item['is_dangerous_good']));
            if ($anyItemDg) {
                $this->cargoType = 'DANGEROUS_GOODS';
            } elseif ($this->cargoType === 'DANGEROUS_GOODS') {
                $code = trim((string) $this->hsCode);
                $hsRow = $code !== '' ? DB::table('hs_codes')->where('code', $code)->first() : null;
                if (! $hsRow || ! (bool) $hsRow->is_dangerous) {
                    $isReefer = $hsRow && Str::contains(
                        strtolower((string) $hsRow->category.' '.(string) $hsRow->description),
                        ['reefer', 'cold-chain', 'dairy', 'seafood', 'perishable', 'frozen']
                    );
                    $this->cargoType = $isReefer ? 'REEFER_PERISHABLE' : 'GENERAL_CARGO';
                }
            }
        }

        $this->recalculateSummary();
    }

    public function addItem(): void
    {
        $this->items[] = $this->blankItem();
        $this->recalculateSummary();
    }

    protected function blankItem(): array
    {
        return [
            'uid' => Str::uuid()->toString(),
            'item_name' => '',
            'package_type' => '',
            'quantity' => null,
            'weight_kg' => null,
            'length_cm' => null,
            'width_cm' => null,
            'height_cm' => null,
            'volume_cbm' => 0.0,
            'is_dangerous_good' => false,
        ];
    }

    public function removeItem(int $index): void
    {
        if (count($this->items) > 1) {
            unset($this->items[$index]);
            $this->items = array_values($this->items);
            $this->recalculateSummary();
        }
    }

    public function recalculateSummary(): void
    {
        $this->memoizedPreviewPayload = null;
        $totalWeight = 0.0;
        $totalVolume = 0.0;
        $hasDg = false;

        foreach ($this->items as $i => $item) {
            $qty = max(0, (int) ($item['quantity'] ?? 0));
            $weight = max(0.0, (float) ($item['weight_kg'] ?? 0));
            $length = max(0.0, (float) ($item['length_cm'] ?? 0));
            $width = max(0.0, (float) ($item['width_cm'] ?? 0));
            $height = max(0.0, (float) ($item['height_cm'] ?? 0));
            $cbm = ($length * $width * $height * $qty) / 1000000.0;
            $this->items[$i]['volume_cbm'] = round($cbm, 4);

            $totalWeight += ($weight * $qty);
            $totalVolume += $cbm;

            if (! empty($item['is_dangerous_good'])) {
                $hasDg = true;
            }
        }

        $this->totalWeight = round($totalWeight, 2);
        $this->totalVolume = round($totalVolume, 4);

        if ($hasDg) {
            $this->cargoType = 'DANGEROUS_GOODS';
        }

        $originHub = $this->originPortId ? Port::find($this->originPortId) : null;
        $destHub = $this->destinationPortId ? Port::find($this->destinationPortId) : null;
        $validTier = in_array($this->serviceTier, [OpsCargoBooking::SERVICE_TIER_EXPRESS, OpsCargoBooking::SERVICE_TIER_REGULAR], true);

        if ($originHub && $destHub && $this->originLat !== null && $this->destinationLat !== null) {
            $this->originHubDistanceKm ??= app(RouteGeometryService::class)->resolveSegment('TRUCK', $this->originLat, $this->originLng, $originHub->latitude, $originHub->longitude)['distance_km'];
            $this->destinationHubDistanceKm ??= app(RouteGeometryService::class)->resolveSegment('TRUCK', $destHub->latitude, $destHub->longitude, $this->destinationLat, $this->destinationLng)['distance_km'];
            $this->originExceedsRadius = $this->originHubDistanceKm > ($originHub->service_radius_km ?? 50);
            $this->destinationExceedsRadius = $this->destinationHubDistanceKm > ($destHub->service_radius_km ?? 50);
            if (! $validTier) {
                $this->resetPricingSummary('TIER_PENDING');

                return;
            }

            $usesSampleCargo = $this->usesSampleCargo();

            try {
                $plan = app(RoutingEngineService::class)->planRoute(
                    $originHub, $destHub, $this->serviceTier, $this->cargoType,
                    $usesSampleCargo ? 0.0 : max(0.1, $this->totalWeight),
                    $usesSampleCargo ? 0.0 : max(0.01, $this->totalVolume),
                    $this->originHubDistanceKm, $this->destinationHubDistanceKm, (float) ($this->declaredValue ?: 0),
                    $usesSampleCargo
                );

                $this->plannedLegs = $plan['legs'];
                $this->routeScope = $plan['scope'];
                $this->estimatedFreight = $plan['base_freight_idr'];
                $this->estimatedInsurance = $plan['insurance_idr'];
                $this->handlingFee = $plan['handling_fee_idr'];
                $this->grandTotal = $plan['total_fee_idr'];
                $this->transitDays = $plan['transit_days'];
                $this->totalDistanceKm = $plan['total_distance_km'];
                $this->outOfRadiusSurcharge = $plan['out_of_radius_surcharge_idr'];

                return;
            } catch (ValidationException $exception) {
                $this->addError('serviceTier', $exception->validator->errors()->first());
            }
        }

        $this->resetPricingSummary('PENDING');
    }

    protected function validateStepTwoFields(): void
    {
        $this->validate([
            'cargoType' => 'required|string|in:GENERAL_CARGO,DANGEROUS_GOODS,REEFER_PERISHABLE',
            'hsCode' => ['required', 'string', 'max:50', Rule::exists('hs_codes', 'code')],
            'declaredValue' => 'required|numeric|min:1000',
            'items' => 'required|array|min:1',
            'items.*.item_name' => 'required|string|max:255',
            'items.*.package_type' => 'required|string|in:CARTON,PALLET,WOODEN_CRATE,DRUM,BUNDLE',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.weight_kg' => 'required|numeric|min:0.1',
            'items.*.length_cm' => 'nullable|numeric|min:0|max:2000',
            'items.*.width_cm' => 'nullable|numeric|min:0|max:2000',
            'items.*.height_cm' => 'nullable|numeric|min:0|max:2000',
        ], [
            'cargoType.required' => __('Please select a cargo category.'),
            'hsCode.required' => __('Please select a commodity HS code.'),
            'declaredValue.required' => __('Please enter the declared cargo value.'),
            'declaredValue.min' => __('Declared cargo value must be at least IDR 1,000.'),
            'items.*.item_name.required' => __('Commodity description is required.'),
            'items.*.package_type.required' => __('Package unit is required.'),
            'items.*.quantity.required' => __('Quantity is required.'),
            'items.*.quantity.min' => __('Quantity must be at least 1.'),
            'items.*.weight_kg.required' => __('Weight per unit is required.'),
            'items.*.weight_kg.min' => __('Weight per unit must be at least 0.1 kg.'),
            'items.*.length_cm.min' => __('Length must be 0 or greater.'),
            'items.*.width_cm.min' => __('Width must be 0 or greater.'),
            'items.*.height_cm.min' => __('Height must be 0 or greater.'),
        ]);

        $isDangerousHs = DB::table('hs_codes')->where('code', $this->hsCode)->value('is_dangerous');
        if ($isDangerousHs && $this->cargoType !== 'DANGEROUS_GOODS') {
            throw ValidationException::withMessages([
                'cargoType' => __('Selected HS Code (:code) is classified as Hazardous Material and requires DANGEROUS_GOODS cargo classification.', ['code' => $this->hsCode]),
            ]);
        }
    }

    protected function validateRoutingSafety(): void
    {
        $originHub = Port::find($this->originPortId);
        $destHub = Port::find($this->destinationPortId);
        if (! $originHub || ! $destHub) {
            return;
        }

        $totalWt = 0.0;
        $hasDg = strtoupper($this->cargoType) === 'DANGEROUS_GOODS';
        foreach ($this->items as $item) {
            $qty = max(1, (int) ($item['quantity'] ?? 1));
            $totalWt += ((float) ($item['weight_kg'] ?? 0) * $qty);
            if (! empty($item['is_dangerous_good'])) {
                $hasDg = true;
            }
        }

        app(RoutingEngineService::class)->validateSafety(
            $this->serviceTier,
            $hasDg ? 'DANGEROUS_GOODS' : $this->cargoType,
            $totalWt,
            $originHub,
            $destHub
        );
    }

    protected function hasDangerousGoods(): bool
    {
        return strtoupper($this->cargoType) === 'DANGEROUS_GOODS'
            || collect($this->items)->contains(fn (array $item): bool => ! empty($item['is_dangerous_good']));
    }

    protected function detectExpressConflict(): ?string
    {
        if ($this->serviceTier !== OpsCargoBooking::SERVICE_TIER_EXPRESS) {
            return null;
        }

        if ($this->hasDangerousGoods()) {
            return __('EXPRESS air priority cannot carry Dangerous Goods. Switch to REGULAR or uncheck Hazardous / DG.');
        }

        if ($this->totalWeight > RoutingEngineService::EXPRESS_MAX_WEIGHT_KG) {
            return __('EXPRESS air priority is limited to 2,000 kg total weight. Switch to REGULAR consolidation.');
        }

        return null;
    }

    private function resetPricingSummary(string $scope): void
    {
        $this->plannedLegs = [];
        $this->totalDistanceKm = 0;
        $this->outOfRadiusSurcharge = 0;
        $this->routeScope = $scope;
        $this->estimatedFreight = 0.0;
        $this->estimatedInsurance = 0.0;
        $this->handlingFee = 0.0;
        $this->grandTotal = 0.0;
    }
}
