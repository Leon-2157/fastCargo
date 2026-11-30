<?php

namespace App\Modules\Api\Controllers;

use App\Modules\Shared\Services\ShipmentEta;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class ShipmentEtaController
{
    public function update(Request $request, string $id, ShipmentEta $eta)
    {
        $operator = $request->user();
        abort_unless($operator->isOperator(), 403);
        $data = $request->validate([
            'eta' => ['present', 'nullable', 'date_format:Y-m-d\TH:i:sP'],
            'reason' => ShipmentEta::REASON,
        ]);

        $arrival = $data['eta'] === null ? null : CarbonImmutable::parse($data['eta'])->utc();
        $booking = $eta->correct($operator, $id, $arrival, $data['reason']);

        return ['data' => ShipmentEta::summary($booking) + ['needs_eta_check' => $booking->needsEtaCheck()]];
    }
}
