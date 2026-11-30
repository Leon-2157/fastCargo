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
        $profile = Auth::guard('operator')->user()?->operatorProfile;
        $country = strtoupper(trim((string) $profile?->country_code));
        abort_unless($profile?->isCountryOperator() && $country !== '', 403, __('Customs clearance requires a country operator.'));

        $shipmentLeg = OpsShipmentLeg::query()
            ->where(fn ($query) => $query
                ->whereHas('fromHub', fn ($hub) => $hub->where('country_code', $country))
                ->orWhereHas('toHub', fn ($hub) => $hub->where('country_code', $country)))
            ->whereHas('cargoBooking', fn ($q) => $q->paidSettled())
            ->findOrFail($leg);

        $request->merge(['leg_id' => $shipmentLeg->id]);
        $data = $request->validate([
            'customs_status' => 'required|in:CUSTOMS_HOLD,GREEN_CLEARED,RELEASED',
            'customs_reference' => 'nullable|string|max:100',
            'customs_notes' => 'required_if:customs_status,CUSTOMS_HOLD|nullable|string|max:3000',
        ]);

        $customs->update($shipmentLeg, $data, $profile);

        return back()->with('success', __('Customs status updated.'));
    }
}
