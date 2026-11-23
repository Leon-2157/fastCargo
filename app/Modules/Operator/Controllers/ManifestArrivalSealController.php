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
        $actor = Auth::guard('operator')->user()->operatorProfile;
        $consignment = OpsManifest::where('destination_port_id', $actor->assigned_hub_id)->findOrFail($manifest);
        $data = $request->validate(['arrival_seal_number' => 'required|string|max:48', 'seal_damaged' => 'nullable|boolean']);
        $seals->verify($consignment, $actor, $data['arrival_seal_number'], $request->boolean('seal_damaged'));

        return back()->with('success', 'Arrival seal verification recorded.');
    }
}
