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
use App\Modules\Shared\Services\RoutingEngineService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\Component;
use Throwable;

class BookingWizard extends Component
{
    use HandlesCargoCalculation;
    use HandlesCustomsScreening;
    use HandlesQrisCheckout;
    use HandlesRouteGeocoding;

    public int $currentStep = 1;

    public string $serviceTier = '';

    public string $originAddress = '';

    public ?float $originLat = null;

    public ?float $originLng = null;

    public ?string $originCountry = null;

    public ?string $originPortId = null;

    public float $originHubDistanceKm = 0.0;

    public bool $originExceedsRadius = false;

    public string $destinationAddress = '';

    public ?float $destinationLat = null;

    public ?float $destinationLng = null;

    public ?string $destinationCountry = null;

    public ?string $destinationPortId = null;

    public float $destinationHubDistanceKm = 0.0;

    public bool $destinationExceedsRadius = false;

    public int $transitDays = 2;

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

        $this->recalculateSummary();
    }

    public function nextStep(): void
    {
        $this->validateCurrentStep();
        $this->recalculateSummary();

        if ($this->currentStep === 1) {
            $this->currentStep = 2;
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
        $resolvedScope = $addressesReady ? $this->resolveCurrentScope() : 'CROSS_BORDER';
        $tierComparisons = $this->buildTierComparisons($addressesReady);

        return view('livewire.booking-wizard', [
            'serviceableHubCount' => Port::serviceable()->count(),
            'addressesReady' => $addressesReady,
            'regularEtaDays' => $addressesReady ? self::estimateTransitDays($resolvedScope, OpsCargoBooking::SERVICE_TIER_REGULAR) : null,
            'expressEtaDays' => $addressesReady ? self::estimateTransitDays($resolvedScope, OpsCargoBooking::SERVICE_TIER_EXPRESS) : null,
            'tierComparisons' => $tierComparisons,
            'hsCodes' => DB::table('hs_codes')->get(),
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

    /**
     * @return array<string, array{chain: list<array{hub: string, mode: string}>, total_idr: float}|null>
     */
    private function buildTierComparisons(bool $addressesReady): array
    {
        if (! $addressesReady) {
            return ['REGULAR' => null, 'EXPRESS' => null];
        }
        $orig = Port::find($this->originPortId);
        $dest = Port::find($this->destinationPortId);
        if (! $orig || ! $dest) {
            return ['REGULAR' => null, 'EXPRESS' => null];
        }
        $engine = app(RoutingEngineService::class);
        $weight = max(10.0, $this->totalWeight);
        $vol = max(0.1, $this->totalVolume);
        $out = ['REGULAR' => null, 'EXPRESS' => null];

        foreach ([OpsCargoBooking::SERVICE_TIER_REGULAR, OpsCargoBooking::SERVICE_TIER_EXPRESS] as $tier) {
            try {
                $plan = $engine->planRoute($orig, $dest, $tier, $tier === 'EXPRESS' ? 'GENERAL_CARGO' : ($this->cargoType ?: 'GENERAL_CARGO'), $weight, $vol, $this->originHubDistanceKm, $this->destinationHubDistanceKm, (float) ($this->declaredValue ?: 0));
                $chain = [];
                foreach ($plan['legs'] as $leg) {
                    $chain[] = ['hub' => $leg['from_hub_id'].'->'.$leg['to_hub_id'], 'mode' => $leg['transport_mode']];
                }
                $out[$tier] = ['chain' => $chain, 'total_idr' => (float) $plan['total_fee_idr']];
            } catch (Throwable) {
                $out[$tier] = null;
            }
        }

        return $out;
    }
}
