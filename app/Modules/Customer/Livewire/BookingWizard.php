<?php

namespace App\Modules\Customer\Livewire;

use App\Modules\Customer\Livewire\Concerns\HandlesCargoCalculation;
use App\Modules\Customer\Livewire\Concerns\HandlesCustomsScreening;
use App\Modules\Customer\Livewire\Concerns\HandlesQrisCheckout;
use App\Modules\Customer\Livewire\Concerns\HandlesRouteGeocoding;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\ManifestCapacityService;
use App\Modules\Shared\Services\PayGPaymentGatewayService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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

    public float $handlingFee = 350000.0;

    public float $grandTotal = 0.0;

    public ?string $createdBookingId = null;

    #[Url(as: 'invoice', except: '')]
    public ?string $createdInvoiceId = null;

    public string $createdTrackingNumber = '';

    public bool $isPaid = false;

    public bool $showSuccessModal = false;

    public function mount(): void
    {
        if (! empty($this->createdInvoiceId) && $this->restoreStep3FromInvoice($this->createdInvoiceId)) {
            return;
        }

        $this->createdInvoiceId = null;
        $this->items = [$this->blankItem()];
        $this->prefillFromEstimatorQuery();
        $this->prepareTierGeometry();

        $this->recalculateSummary();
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
            $this->currentStep = 1;
            $this->recalculateSummary();
            $this->dispatch('wizard-step-changed', step: 1);
            $this->dispatchPreviewUpdate();
        }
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
                } else {
                    $qrisData = app(PayGPaymentGatewayService::class)->resolveOrGenerateCheckout($step3Invoice, $user);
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
            'usesSampleCargo' => $this->usesSampleCargo(),
            'hsCodes' => $this->currentStep === 2 ? DB::table('hs_codes')->get() : collect(),
            'upcomingDepartures' => $this->currentStep === 1 ? app(ManifestCapacityService::class)->upcoming($this->originPortId, $this->destinationPortId) : [],
            'previewPayload' => $this->buildPreviewPayload(),
            'hasDangerousGoods' => $this->hasDangerousGoods(),
            'expressConflictReason' => $this->detectExpressConflict(),
            'step3Invoice' => $step3Invoice,
            'customsScreening' => $this->currentStep === 2 ? $this->customsScreening() : [],
            'landedCost' => $this->currentStep === 3 || $this->reviewingCheckout ? $this->landedCostEstimate() : null,
            'qrisData' => $qrisData,
        ]);
    }
}
