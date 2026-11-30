<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Shared\Services\ShipmentEta;
use App\Modules\Shared\Services\UserTimezoneService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BookingEtaController
{
    public function edit(Request $request, string $id, ShipmentEta $eta, UserTimezoneService $timezone): View
    {
        $operator = $request->user('operator');
        $booking = $eta->bookingForCorrection($operator, $id);

        return view('operator.cargo_bookings.eta', [
            'role' => 'operator',
            'booking' => $booking,
            'timezone' => $timezone->resolve($operator),
            'localEta' => $timezone->format($booking->current_eta_at, $operator, 'Y-m-d\TH:i:s'),
            'scheduledArrival' => $timezone->format($booking->departureSummary()['scheduled_linehaul_arrival_at'], $operator, 'd M Y H:i T'),
        ]);
    }

    public function update(Request $request, string $id, ShipmentEta $eta, UserTimezoneService $timezone): RedirectResponse
    {
        $operator = $request->user('operator');
        $data = $request->validate([
            'eta' => ['present', 'nullable', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s'],
            'reason' => ShipmentEta::REASON,
        ]);
        $arrival = $timezone->parseLocalInputToUtc($data['eta'], $operator)?->toImmutable();
        $eta->correct($operator, $id, $arrival, $data['reason']);

        return redirect()->route('operator.dashboard', ['eta_page' => 1])->with('success', __('eta_check.saved'));
    }
}
