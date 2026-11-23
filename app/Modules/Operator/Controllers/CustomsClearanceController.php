<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Services\CustomsClearanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CustomsClearanceController
{
    public function update(Request $request, string $leg, CustomsClearanceService $customs)
    {
        $profile = Auth::guard('operator')->user()->operatorProfile;
        $shipmentLeg = OpsShipmentLeg::where(fn ($q) => $q->where('from_hub_id', $profile->assigned_hub_id)
            ->orWhere('to_hub_id', $profile->assigned_hub_id))
            ->whereHas('cargoBooking', fn ($q) => $q->paidSettled())->findOrFail($leg);
        $data = $request->validate([
            'customs_status' => 'required|in:CUSTOMS_HOLD,GREEN_CLEARED',
            'customs_reference' => 'nullable|string|max:100',
            'customs_notes' => 'required_if:customs_status,CUSTOMS_HOLD|nullable|string|max:3000',
        ]);
        $customs->update($shipmentLeg, $data);

        return back()->with('success', 'Customs status updated.');
    }
}
