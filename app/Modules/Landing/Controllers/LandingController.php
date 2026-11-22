<?php

namespace App\Modules\Landing\Controllers;

use App\Modules\Shared\Services\PublicPortalContextService;
use Illuminate\Routing\Controller;

class LandingController extends Controller
{
    public function index()
    {
        return view('landing.index', [
            'waSupportPhone' => PublicPortalContextService::waSupportPhone(),
            'demoTrackingNumber' => PublicPortalContextService::demoTrackingNumber(),
            'aseanGateways' => PublicPortalContextService::aseanGateways(),
            'globeCorridors' => PublicPortalContextService::globeCorridors(),
        ]);
    }
}
