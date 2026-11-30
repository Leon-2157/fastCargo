<?php

namespace App\Modules\Shared\Controllers;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Services\Routing\SmartRerouteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SmartRerouteController
{
    private const TERMINAL_BOOKING_STATUSES = [
        OpsCargoBooking::STATUS_DELIVERED,
        OpsCargoBooking::STATUS_CANCELLED,
        OpsCargoBooking::STATUS_FAILED,
    ];

    public function __construct(private readonly SmartRerouteService $reroute) {}

    public function forIncident(Request $request, OpsIncidentEscalation $incident): RedirectResponse
    {
        $booking = $incident->cargoBooking;
        abort_unless($booking, 404);

        $redirectUrl = route('admin.incidents.show', $incident);
        $isPaid = $booking->invoices()->where('payment_status', AdmInvoice::STATUS_PAID_SETTLED)->exists();
        $isTerminal = in_array($booking->cargo_status, self::TERMINAL_BOOKING_STATUSES, true);

        if (! $isPaid || $isTerminal) {
            return redirect()
                ->to($redirectUrl)
                ->with('error', __('Alternate route rerouting is only available for paid, non-terminal shipments.'));
        }

        return $this->apply($request, $booking, 'admin', $redirectUrl);
    }

    public function forOperatorBooking(Request $request, string $booking): RedirectResponse
    {
        $profile = $request->user('operator')->operatorProfile;
        $row = OpsCargoBooking::forOperatorCountry($profile)->paidSettled()->findOrFail($booking);
        $redirectUrl = route('operator.bookings.show', $row->id);

        if (in_array($row->cargo_status, self::TERMINAL_BOOKING_STATUSES, true)) {
            return redirect()
                ->to($redirectUrl)
                ->with('error', __('Alternate route rerouting is only available for paid, non-terminal shipments.'));
        }

        return $this->apply($request, $row, 'operator', $redirectUrl);
    }

    private function apply(Request $request, OpsCargoBooking $booking, string $scope, string $redirectUrl): RedirectResponse
    {
        $data = $request->validate([
            'excluded_hub' => ['nullable', 'string', 'exists:ports,id'],
            'excluded_route' => ['nullable', 'uuid', 'exists:routes,id'],
            'choice' => ['required', 'regex:/^[0-9a-f]{64}$/'],
            'confirm' => ['accepted'],
        ]);
        $this->reroute->apply($booking, $data['excluded_hub'] ?? null, $data['excluded_route'] ?? null, $data['choice'], $request, $scope);

        return redirect()->to($redirectUrl)->with('success', __('Alternate route applied.'));
    }
}
