<?php

namespace App\Modules\Customer\Livewire;

use App\Modules\Customer\Livewire\Concerns\HandlesCargoCalculation;
use App\Modules\Customer\Livewire\Concerns\HandlesCustomsScreening;
use App\Modules\Customer\Livewire\Concerns\HandlesQrisCheckout;
use App\Modules\Customer\Livewire\Concerns\HandlesRouteGeocoding;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\ExchangeRateService;
use App\Modules\Shared\Services\ManifestCapacityService;
use App\Modules\Shared\Services\PayGPaymentGatewayService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

class BookingWizard extends Component
{
    use HandlesCargoCalculation;
    use HandlesCustomsScreening;
    use HandlesQrisCheckout;
    use HandlesRouteGeocoding;

    public int $currentStep = 1;

    public string $serviceTier = '';

    public string $pickupInstructions = '';

    public string $originAddress = '';

    #[Locked]
    public ?float $originLat = null;

    #[Locked]
    public ?float $originLng = null;

    public ?string $originCountry = null;

    public ?string $originPortId = null;

    #[Locked]
    public ?float $originHubDistanceKm = null;

    public bool $originExceedsRadius = false;

    public string $destinationAddress = '';

    #[Locked]
    public ?float $destinationLat = null;

    #[Locked]
    public ?float $destinationLng = null;

    public ?string $destinationCountry = null;

    public ?string $destinationPortId = null;

    #[Locked]
    public ?float $destinationHubDistanceKm = null;

    public bool $destinationExceedsRadius = false;

    public int $transitDays = 2;

    public float $totalDistanceKm = 0;

    public float $outOfRadiusSurcharge = 0;

    public string $routeScope = 'PENDING';

    /** @var list<array<string, mixed>> */
    public array $plannedLegs = [];

    public string $cargoType = '';

    public ?string $hsCode = '';

    public ?float $declaredValue = null;

    public string $currency = 'IDR';

    public array $items = [];

    public float $totalWeight = 0.0;

    public float $totalVolume = 0.0;

    public float $estimatedFreight = 0.0;

    public float $estimatedInsurance = 0.0;

    public float $handlingFee = 0.0;

    public float $grandTotal = 0.0;

    public ?string $createdBookingId = null;

    #[Url(as: 'invoice', except: '')]
    public ?string $createdInvoiceId = null;

    public string $createdTrackingNumber = '';

    public bool $isPaid = false;

    public bool $showSuccessModal = false;

    public function mount(): void
    {
        $this->currency = app(ExchangeRateService::class)->activeCurrency();

        if (! empty($this->createdInvoiceId) && $this->restoreStep3FromInvoice($this->createdInvoiceId)) {
            $this->forgetWizardDraft();

            return;
        }

        $this->createdInvoiceId = null;

        if (request()->hasAny(['origin', 'destination', 'tier'])) {
            $this->forgetWizardDraft();
            $this->items = [$this->blankItem()];
            $this->prefillFromEstimatorQuery();
            $this->prepareTierGeometry();
            $this->recalculateSummary();

            return;
        }

        if (! $this->restoreWizardDraft()) {
            $this->items = [$this->blankItem()];
        }

        $this->prepareTierGeometry();
        $this->recalculateSummary();
    }

    public function hydrate(): void
    {
        $this->currency = app(ExchangeRateService::class)->activeCurrency();
    }

    public function dehydrate(): void
    {
        if ($this->createdBookingId === null && $this->createdInvoiceId === null && $this->hasDraftContent()) {
            $this->persistWizardDraft();

            return;
        }

        if ($this->createdBookingId !== null || $this->createdInvoiceId !== null) {
            $this->forgetWizardDraft();
        }
    }

    private function prefillFromEstimatorQuery(): void
    {
        $originCode = strtoupper(trim((string) request()->query('origin', '')));
        $destCode = strtoupper(trim((string) request()->query('destination', '')));
        $tier = strtoupper(trim((string) request()->query('tier', '')));

        if ($originCode !== '') {
            $origHub = Port::serviceable()->find($originCode);
            if ($origHub) {
                $this->originPortId = $origHub->id;
                $this->originAddress = "{$origHub->name}, {$origHub->city}";
                $this->syncPortCoordinates('origin');
            }
        }

        if ($destCode !== '') {
            $destHub = Port::serviceable()->find($destCode);
            if ($destHub) {
                $this->destinationPortId = $destHub->id;
                $this->destinationAddress = "{$destHub->name}, {$destHub->city}";
                $this->syncPortCoordinates('destination');
            }
        }

        if ($this->originPortId && $this->destinationPortId
            && in_array($tier, [OpsCargoBooking::SERVICE_TIER_REGULAR, OpsCargoBooking::SERVICE_TIER_EXPRESS], true)) {
            $this->serviceTier = $tier;
        }
    }

    public function nextStep(): void
    {
        $this->validateCurrentStep();
        if ($this->currentStep === 1) {
            $this->validate(['pickupInstructions' => 'nullable|string|max:500']);
            $this->currentStep = 2;
            $this->recalculateSummary();
            $this->dispatch('wizard-step-changed', step: 2);

            return;
        }

        if ($this->currentStep === 2) {
            $this->proceedToPayment();
        }
    }

    public function prevStep(): void
    {
        if ($this->currentStep === 2) {
            if ($this->hasDangerousGoods() && $this->serviceTier === OpsCargoBooking::SERVICE_TIER_EXPRESS) {
                $this->serviceTier = '';
            }
            $this->reviewingCheckout = false;
            $this->reviewingPayment = false;
            $this->currentStep = 1;
            $this->recalculateSummary();
            $this->dispatch('wizard-step-changed', step: 1);
            $this->dispatchPreviewUpdate();
        }
    }

    public function goToStep(int $targetStep): void
    {
        if ($this->currentStep >= 3) {
            return;
        }

        $displayedStep = ($this->reviewingCheckout || $this->reviewingPayment) ? 3 : $this->currentStep;
        if ($targetStep < 1 || $targetStep >= $displayedStep) {
            return;
        }

        if ($targetStep === 1) {
            $this->currentStep = 2;
            $this->prevStep();

            return;
        }

        if ($targetStep === 2 && ($this->reviewingCheckout || $this->reviewingPayment)) {
            $this->currentStep = 2;
            $this->reviewingCheckout = false;
            $this->reviewingPayment = false;
            $this->recalculateSummary();
            $this->dispatch('wizard-step-changed', step: 2);
        }
    }

    public function swapRouteAddresses(): void
    {
        if ($this->createdBookingId !== null || $this->createdInvoiceId !== null) {
            return;
        }

        $this->pickupInstructions = '';
        [$this->originAddress, $this->destinationAddress] = [$this->destinationAddress, $this->originAddress];
        [$this->originLat, $this->destinationLat] = [$this->destinationLat, $this->originLat];
        [$this->originLng, $this->destinationLng] = [$this->destinationLng, $this->originLng];
        [$this->originCountry, $this->destinationCountry] = [$this->destinationCountry, $this->originCountry];
        [$this->originPortId, $this->destinationPortId] = [$this->destinationPortId, $this->originPortId];
        [$this->originHubDistanceKm, $this->destinationHubDistanceKm] = [$this->destinationHubDistanceKm, $this->originHubDistanceKm];
        [$this->originExceedsRadius, $this->destinationExceedsRadius] = [$this->destinationExceedsRadius, $this->originExceedsRadius];

        $this->prepareTierGeometry();
        $this->resetErrorBag(['serviceTier', 'originPortId', 'destinationPortId']);
        $this->recalculateSummary();
        $this->dispatchPreviewUpdate();
        $this->dispatch('wizard-addresses-synced', originAddress: $this->originAddress, destinationAddress: $this->destinationAddress);
    }

    public function resetWizardDraft(): void
    {
        $this->forgetWizardDraft();
        $this->reset([
            'currentStep',
            'serviceTier',
            'pickupInstructions',
            'originAddress',
            'originLat',
            'originLng',
            'originCountry',
            'originPortId',
            'originHubDistanceKm',
            'originExceedsRadius',
            'destinationAddress',
            'destinationLat',
            'destinationLng',
            'destinationCountry',
            'destinationPortId',
            'destinationHubDistanceKm',
            'destinationExceedsRadius',
            'cargoType',
            'hsCode',
            'declaredValue',
            'recipientEmail',
            'recipientPhone',
            'promoCode',
            'promoAppliedCode',
            'applyCreditWallet',
            'reviewingCheckout',
            'reviewingPayment',
            'createdBookingId',
            'createdInvoiceId',
            'createdTrackingNumber',
            'isPaid',
            'isCheckoutTerminated',
            'showSuccessModal',
        ]);
        $this->currentStep = 1;
        $this->items = [$this->blankItem()];
        $this->resetErrorBag();
        $this->recalculateSummary();
        $this->dispatchPreviewUpdate();
        $this->dispatch('wizard-addresses-synced', originAddress: '', destinationAddress: '');
        $this->dispatch('wizard-step-changed', step: 1);
    }

    public function validateCurrentStep(): void
    {
        if ($this->currentStep === 1) {
            $this->validateActiveHubSelection();
        } elseif ($this->currentStep === 2) {
            $this->validateStepTwoFields();
            $this->validateRoutingSafety();
            $this->validateCustomsScreening();
        }
    }

    public function isDomesticRoute(): bool
    {
        $orig = strtoupper(trim((string) ($this->originCountry ?? '')));
        $dest = strtoupper(trim((string) ($this->destinationCountry ?? '')));

        if ($orig === '' && $this->originPortId) {
            $orig = strtoupper(trim((string) Port::whereKey($this->originPortId)->value('country_code')));
        }
        if ($dest === '' && $this->destinationPortId) {
            $dest = strtoupper(trim((string) Port::whereKey($this->destinationPortId)->value('country_code')));
        }

        return $orig !== '' && $dest !== '' && $orig === $dest;
    }

    protected function usesSampleCargo(): bool
    {
        return $this->currentStep === 1 && $this->totalWeight === 0.0 && $this->totalVolume === 0.0;
    }

    public function render()
    {
        $user = Auth::guard('customer')->user();
        $step3Invoice = null;
        $qrisData = null;

        if ($this->currentStep === 3 && $this->createdInvoiceId && $user) {
            $step3Invoice = AdmInvoice::where('id', $this->createdInvoiceId)
                ->where('user_id', $user->id)
                ->with(['booking.shipmentLegs', 'booking.items', 'booking.originHub', 'booking.destinationHub', 'paymentTransactions'])
                ->first();

            if ($step3Invoice) {
                if ($step3Invoice->payment_status === AdmInvoice::STATUS_PAID_SETTLED) {
                    $this->isPaid = true;
                } elseif (in_array($step3Invoice->payment_status, [
                    AdmInvoice::STATUS_CANCELLED,
                    AdmInvoice::STATUS_REFUNDED,
                    AdmInvoice::STATUS_PARTIALLY_REFUNDED,
                ], true)) {
                    $this->isCheckoutTerminated = true;
                } else {
                    $qrisData = app(PayGPaymentGatewayService::class)->currentCheckout($step3Invoice);
                }
            }
        }

        $addressesReady = $this->originPortId !== null
            && $this->destinationPortId !== null
            && $this->originLat !== null
            && $this->destinationLat !== null;

        return view('livewire.booking-wizard', [
            'serviceableHubCount' => Port::serviceable()->count(),
            'addressesReady' => $addressesReady,
            'hasDraftContent' => $this->hasDraftContent(),
            'isDomesticRoute' => $this->isDomesticRoute(),
            'usesSampleCargo' => $this->usesSampleCargo(),
            'hsCodes' => $this->currentStep === 2 ? DB::table('hs_codes')->get() : collect(),
            'upcomingDepartures' => $this->currentStep === 1 ? app(ManifestCapacityService::class)->upcoming($this->originPortId, $this->destinationPortId) : [],
            'previewPayload' => $this->buildPreviewPayload(),
            'hasDangerousGoods' => $this->hasDangerousGoods(),
            'expressConflictReason' => $this->detectExpressConflict(),
            'step3Invoice' => $step3Invoice,
            'customsScreening' => $this->currentStep === 2 ? $this->customsScreening() : [],
            'landedCost' => $this->currentStep === 3 || $this->reviewingCheckout ? $this->landedCostEstimate() : null,
            'checkoutPreview' => ($this->currentStep === 2 && $this->reviewingPayment) ? $this->checkoutPreview() : null,
            'qrisData' => $qrisData,
        ]);
    }

    protected function draftSessionKey(): ?string
    {
        $userId = Auth::guard('customer')->id();

        return $userId ? 'booking_wizard_draft.'.$userId : null;
    }

    protected function hasDraftContent(): bool
    {
        if ($this->currentStep > 1 || $this->reviewingCheckout || $this->reviewingPayment) {
            return true;
        }

        if ($this->originPortId !== null || $this->destinationPortId !== null
            || trim($this->originAddress) !== '' || trim($this->destinationAddress) !== ''
            || $this->serviceTier !== '') {
            return true;
        }

        if (trim((string) $this->hsCode) !== '' || $this->cargoType !== '' || $this->declaredValue !== null) {
            return true;
        }

        if (count($this->items) > 1) {
            return true;
        }

        $first = $this->items[0] ?? [];

        return trim((string) ($first['item_name'] ?? '')) !== ''
            || ! empty($first['package_type'])
            || ! empty($first['weight_kg'])
            || ! empty($first['quantity'])
            || ! empty($first['is_dangerous_good']);
    }

    protected function persistWizardDraft(): void
    {
        $key = $this->draftSessionKey();
        if (! $key) {
            return;
        }

        session()->put($key, [
            'currentStep' => $this->currentStep,
            'serviceTier' => $this->serviceTier,
            'pickupInstructions' => $this->pickupInstructions,
            'originAddress' => $this->originAddress,
            'originLat' => $this->originLat,
            'originLng' => $this->originLng,
            'originCountry' => $this->originCountry,
            'originPortId' => $this->originPortId,
            'originHubDistanceKm' => $this->originHubDistanceKm,
            'originExceedsRadius' => $this->originExceedsRadius,
            'destinationAddress' => $this->destinationAddress,
            'destinationLat' => $this->destinationLat,
            'destinationLng' => $this->destinationLng,
            'destinationCountry' => $this->destinationCountry,
            'destinationPortId' => $this->destinationPortId,
            'destinationHubDistanceKm' => $this->destinationHubDistanceKm,
            'destinationExceedsRadius' => $this->destinationExceedsRadius,
            'cargoType' => $this->cargoType,
            'hsCode' => $this->hsCode,
            'declaredValue' => $this->declaredValue,
            'items' => $this->items,
            'recipientEmail' => $this->recipientEmail,
            'recipientPhone' => $this->recipientPhone,
            'promoCode' => $this->promoCode,
            'promoAppliedCode' => $this->promoAppliedCode,
            'applyCreditWallet' => $this->applyCreditWallet,
            'reviewingCheckout' => $this->reviewingCheckout,
            'reviewingPayment' => $this->reviewingPayment,
        ]);
    }

    protected function restoreWizardDraft(): bool
    {
        $key = $this->draftSessionKey();
        if (! $key || ! session()->has($key)) {
            return false;
        }

        $draft = session()->get($key);
        if (! is_array($draft) || $draft === []) {
            return false;
        }

        $this->currentStep = max(1, min(2, (int) ($draft['currentStep'] ?? 1)));
        $this->serviceTier = (string) ($draft['serviceTier'] ?? '');
        $this->pickupInstructions = (string) ($draft['pickupInstructions'] ?? '');
        $this->originAddress = (string) ($draft['originAddress'] ?? '');
        $this->originLat = isset($draft['originLat']) ? (float) $draft['originLat'] : null;
        $this->originLng = isset($draft['originLng']) ? (float) $draft['originLng'] : null;
        $this->originCountry = $draft['originCountry'] ?? null;
        $this->originPortId = $draft['originPortId'] ?? null;
        $this->originHubDistanceKm = isset($draft['originHubDistanceKm']) ? (float) $draft['originHubDistanceKm'] : null;
        $this->originExceedsRadius = (bool) ($draft['originExceedsRadius'] ?? false);
        $this->destinationAddress = (string) ($draft['destinationAddress'] ?? '');
        $this->destinationLat = isset($draft['destinationLat']) ? (float) $draft['destinationLat'] : null;
        $this->destinationLng = isset($draft['destinationLng']) ? (float) $draft['destinationLng'] : null;
        $this->destinationCountry = $draft['destinationCountry'] ?? null;
        $this->destinationPortId = $draft['destinationPortId'] ?? null;
        $this->destinationHubDistanceKm = isset($draft['destinationHubDistanceKm']) ? (float) $draft['destinationHubDistanceKm'] : null;
        $this->destinationExceedsRadius = (bool) ($draft['destinationExceedsRadius'] ?? false);
        $this->cargoType = (string) ($draft['cargoType'] ?? '');
        $this->hsCode = $draft['hsCode'] ?? '';
        $this->declaredValue = isset($draft['declaredValue']) && $draft['declaredValue'] !== '' ? (float) $draft['declaredValue'] : null;
        $items = $draft['items'] ?? [];
        $this->items = is_array($items) && $items !== []
            ? array_values(array_map(fn (array $item): array => array_merge($this->blankItem(), $item, ['uid' => $item['uid'] ?? Str::uuid()->toString()]), $items))
            : [$this->blankItem()];
        $this->recipientEmail = $draft['recipientEmail'] ?? null;
        $this->recipientPhone = $draft['recipientPhone'] ?? null;
        $this->promoCode = $draft['promoCode'] ?? null;
        $this->promoAppliedCode = $draft['promoAppliedCode'] ?? null;
        $this->applyCreditWallet = (bool) ($draft['applyCreditWallet'] ?? false);
        $this->reviewingCheckout = (bool) ($draft['reviewingCheckout'] ?? false);
        $this->reviewingPayment = (bool) ($draft['reviewingPayment'] ?? false);

        return true;
    }

    protected function forgetWizardDraft(): void
    {
        $key = $this->draftSessionKey();
        if ($key) {
            session()->forget($key);
        }
    }
}
