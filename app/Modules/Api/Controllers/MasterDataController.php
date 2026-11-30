<?php

namespace App\Modules\Api\Controllers;

use App\Modules\Admin\Services\CorridorCacheService;
use App\Modules\Shared\Models\Carrier;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\HubInput;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MasterDataController
{
    private const LOCATION = ['id', 'name', 'country_code', 'city', 'hub_tier', 'port_type', 'latitude', 'longitude', 'is_active', 'approval_status'];

    public function carriers()
    {
        return ['data' => Carrier::orderBy('code')->get(['id', 'code', 'name'])];
    }

    public function storeCarrier(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate(['code' => ['required', 'string', 'regex:/^[A-Z0-9_-]{1,20}$/D', 'unique:carriers,code'], 'name' => 'required|string|max:150']);

        return DB::transaction(function () use ($data, $request) {
            $carrier = Carrier::create($data);
            AuditLogService::record('CARRIER_CREATED', 'carriers', $carrier->id, null, $data, $request, $request->user());

            return response()->json(['data' => $carrier->only(['id', 'code', 'name'])], 201);
        });
    }

    public function locations(Request $request)
    {
        $query = $request->user()->isAdmin() ? Port::query() : Port::serviceable();

        return ['data' => $query->orderBy('id')->get(self::LOCATION)];
    }

    public function storeLocation(Request $request, HubInput $input, CorridorCacheService $cache)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $country = $request->validate(['country_code' => ['required', 'string', 'regex:/^[A-Z]{2}$/D']])['country_code'];

        return DB::transaction(function () use ($request, $country, $input, $cache) {
            $data = $input->validate($request, $country);
            $data['port_type'] ??= 'SEAPORT';
            $hub = Port::create($data + ['country_code' => $country, 'approval_status' => Port::APPROVAL_APPROVED,
                'is_active' => true, 'approved_by_user_id' => $request->user()->id]);
            AuditLogService::record('HUB_CREATED', 'ports', $hub->id, null, $hub->only(self::LOCATION), $request, $request->user());
            DB::afterCommit(fn () => $cache->forgetAll());

            return response()->json(['data' => $hub->only(self::LOCATION)], 201);
        });
    }
}
