<?php

namespace App\Modules\Api\Controllers;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Services\ShipmentPickup;
use Illuminate\Http\Request;

class ShipmentPickupController
{
    public function ready(Request $request, string $id, ShipmentPickup $pickup): array
    {
        abort_unless($request->user()->isRetail(), 403);
        $data = $request->validate(['pickup_cycle' => ShipmentPickup::CYCLE]);
        $booking = $pickup->ready($request->user(), $id, (int) $data['pickup_cycle']);

        return ['data' => $this->result($booking)];
    }

    public function inspect(Request $request, string $id, ShipmentPickup $pickup): array
    {
        abort_unless($request->user()->isOperator(), 403);
        $data = $request->validate([
            'pickup_cycle' => ShipmentPickup::CYCLE,
            'outcome' => ShipmentPickup::OUTCOME,
            'reason' => ShipmentPickup::REASON,
        ]);
        $booking = $pickup->inspect($request->user(), $id, (int) $data['pickup_cycle'], $data['outcome'], $data['reason'] ?? null);

        return ['data' => $this->result($booking)];
    }

    private function result(OpsCargoBooking $booking): array
    {
        return $booking->only(['id', 'cargo_status', 'packing_rejection_reason']) + $booking->pickupSummary();
    }
}
