<?php

namespace App\Modules\Shared\Controllers;

use App\Modules\Shared\Services\Geo\AseanGazetteerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GeoLookupController
{
    public function search(Request $request, AseanGazetteerService $gazetteer): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:180'],
            'scope' => ['nullable', 'in:customer_active,world_operator_apply'],
        ]);

        return response()->json($gazetteer->search(trim($data['q']), $data['scope'] ?? 'customer_active'));
    }

    public function reverse(Request $request, AseanGazetteerService $gazetteer): JsonResponse
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'scope' => ['nullable', 'in:customer_active,world_operator_apply'],
        ]);

        return response()->json($gazetteer->reverse((float) $data['lat'], (float) $data['lng'], $data['scope'] ?? 'customer_active'));
    }
}
