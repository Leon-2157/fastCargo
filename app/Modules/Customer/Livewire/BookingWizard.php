<?php

namespace App\Modules\Customer\Livewire;

use App\Modules\Customer\Livewire\Concerns\HandlesCargoCalculation;
use App\Modules\Customer\Livewire\Concerns\HandlesQrisCheckout;
use App\Modules\Customer\Livewire\Concerns\HandlesRouteGeocoding;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\PayGPaymentGatewayService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\Component;

class BookingWizard extends Component
{
    use HandlesCargoCalculation;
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

        return view('livewire.booking-wizard', [
            'serviceableHubCount' => Port::serviceable()->count(),
            'addressesReady' => $addressesReady,
            'regularEtaDays' => $addressesReady ? self::estimateTransitDays($resolvedScope, OpsCargoBooking::SERVICE_TIER_REGULAR) : null,
            'expressEtaDays' => $addressesReady ? self::estimateTransitDays($resolvedScope, OpsCargoBooking::SERVICE_TIER_EXPRESS) : null,
            'hsCodes' => DB::table('hs_codes')->get(),
            'previewPayload' => $this->buildPreviewPayload(),
            'hasDangerousGoods' => $this->hasDangerousGoods(),
            'expressConflictReason' => $this->detectExpressConflict(),
            'step3Invoice' => $step3Invoice,
            'qrisData' => $qrisData,
        ]);
    }
}
