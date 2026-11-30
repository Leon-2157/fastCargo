<?php

namespace App\Modules\Customer\Controllers;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\ShipmentRating;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ShipmentRatingController
{
    public function store(Request $request, string $booking)
    {
        $data = $request->validate(['rating' => 'required|integer|between:1,5', 'comment' => 'nullable|string|max:2000']);
        DB::transaction(function () use ($booking, $data): void {
            $shipment = OpsCargoBooking::where('shipper_id', Auth::guard('customer')->id())
                ->with('route')->lockForUpdate()->findOrFail($booking);
            abort_unless($shipment->cargo_status === OpsCargoBooking::STATUS_DELIVERED, 409);
            ShipmentRating::updateOrCreate(['cargo_booking_id' => $shipment->id], [
                'user_id' => $shipment->shipper_id,
                'origin_hub_id' => $shipment->origin_hub_id ?? $shipment->route?->origin_port_id ?? '',
                'destination_hub_id' => $shipment->destination_hub_id ?? $shipment->route?->destination_port_id ?? '',
                'comment' => null, ...$data,
            ]);
        });

        return back()->with('success', __('Shipment rating saved.'));
    }
}
