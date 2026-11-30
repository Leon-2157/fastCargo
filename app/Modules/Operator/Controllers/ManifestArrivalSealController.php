<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Operator\Services\ManifestSealService;
use App\Modules\Shared\Models\OpsManifest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ManifestArrivalSealController
{
    public function verify(Request $request, string $manifest, ManifestSealService $seals)
    {
        $actor = Auth::guard('operator')->user()?->operatorProfile;
        if (! $actor) {
            abort(403, __('Operator profile missing.'));
        }

        $countryCode = strtoupper((string) ($actor->country_code ?? ''));
        $consignment = OpsManifest::whereHas('destinationPort', fn ($q) => $q->where('country_code', $countryCode))
            ->findOrFail($manifest);
        $data = $request->validate(['arrival_seal_number' => 'required|string|max:48', 'seal_damaged' => 'nullable|boolean']);
        $result = $seals->verify($consignment, $actor, $data['arrival_seal_number'], $request->boolean('seal_damaged'));

        if ($result === 'SEAL_TAMPER_ALERT') {
            return back()->with('error', __('Security Alert: Arrival seal discrepancy or damage detected. Affected consignments are on CLAIM_HOLD, escrow frozen, and Admin, Origin Desk, and Customer have been notified.'));
        }

        return back()->with('success', __('Arrival seal verified and matched origin seal.'));
    }
}
