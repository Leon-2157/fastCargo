<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\AdmRevenueSplit;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Services\Escrow\EscrowHoldService;
use App\Modules\Shared\Services\Escrow\EscrowRefundService;
use App\Modules\Shared\Services\Escrow\EscrowReleaseService;

class EscrowSettlementService
{
    public function __construct(
        private readonly EscrowHoldService $holdService,
        private readonly EscrowReleaseService $releaseService,
        private readonly EscrowRefundService $refundService
    ) {}

    public function fundEscrowFromPaidInvoice(AdmInvoice $invoice): ?AdmEscrowLedger
    {
        return $this->holdService->fundEscrowFromPaidInvoice($invoice);
    }

    public function checkAndReleaseMilestone(OpsCargoBooking $booking, string $triggerStatus): ?AdmEscrowLedger
    {
        return $this->releaseService->checkAndReleaseMilestone($booking, $triggerStatus);
    }

    public function syncFromLegProgress(OpsCargoBooking $booking, OpsShipmentLeg $leg): ?AdmEscrowLedger
    {
        return $this->releaseService->syncFromLegProgress($booking, $leg);
    }

    public function executeRevenueSplit(OpsCargoBooking $booking, float $totalPaid): AdmRevenueSplit
    {
        return $this->releaseService->executeRevenueSplit($booking, $totalPaid);
    }

    public function distributeLegPayouts(OpsCargoBooking $booking, float $operatorPoolTotal): void
    {
        $this->releaseService->distributeLegPayouts($booking, $operatorPoolTotal);
    }

    /**
     * @return array{incident: OpsIncidentEscalation, booking: OpsCargoBooking, escrow: AdmEscrowLedger, invoice: ?AdmInvoice, refund_ref: string, refund_amount: float}
     */
    public function refundCustomerFromEscrow(
        OpsIncidentEscalation $incident,
        string $adminName,
        ?string $notes = null,
        bool $toWallet = false,
        ?string $adminUserId = null,
    ): array {
        return $this->refundService->refundCustomerFromEscrow($incident, $adminName, $notes, $toWallet, $adminUserId);
    }

    /**
     * @return array{incident: OpsIncidentEscalation, booking: OpsCargoBooking, escrow: AdmEscrowLedger, invoice: ?AdmInvoice, refund_ref: string, refund_amount: float, demurrage_amount: float}
     */
    public function settleHubDemurrageAndPartialRefund(
        OpsIncidentEscalation $incident,
        float $demurrageAmount,
        string $adminName,
        ?string $notes = null,
        bool $toWallet = false,
        ?string $adminUserId = null,
    ): array {
        return $this->refundService->settleHubDemurrageAndPartialRefund($incident, $demurrageAmount, $adminName, $notes, $toWallet, $adminUserId);
    }
}
