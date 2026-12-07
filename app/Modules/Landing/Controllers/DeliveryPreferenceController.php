<?php

namespace App\Modules\Landing\Controllers;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Services\DeliveryPreferenceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DeliveryPreferenceController
{
    public function show(Request $request, string $booking, DeliveryPreferenceService $service)
    {
        $shipment = OpsCargoBooking::findOrFail($booking);
        abort_unless($service->available($shipment), 410);

        if ($request->isMethod('post')) {
            $data = $request->validate([
                'delivery_slot_preference' => ['required', Rule::in(array_keys(DeliveryPreferenceService::OPTIONS))],
                'delivery_slot_notes' => 'nullable|string|max:255',
            ]);
            DB::transaction(function () use ($shipment, $service, $data): void {
                $locked = OpsCargoBooking::lockForUpdate()->findOrFail($shipment->id);
                abort_unless($service->available($locked), 410);
                $locked->forceFill(['delivery_slot_notes' => null, ...$data, 'delivery_slot_confirmed_at' => now()])->save();
            });

            return redirect($request->getRequestUri())
                ->with('success', __('Delivery preference saved.'))
                ->header('Cache-Control', 'no-store')
                ->header('Referrer-Policy', 'no-referrer');
        }

        return response()->view('landing.delivery-preference', [
            'booking' => $shipment, 'slots' => DeliveryPreferenceService::OPTIONS,
        ])->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }
}
