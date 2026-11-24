<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Shared\Models\CargoInspectionPhoto;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsEpod;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Services\CargoPhotoService;
use App\Modules\Shared\Services\EscrowSettlementService;
use App\Modules\Shared\Services\Geo\IslandReachabilityService;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class EpodController extends Controller
{
    public function __construct(
        protected EscrowSettlementService $escrowService
    ) {}

    /**
     * Show ePOD entry terminal for a consignment.
     */
    public function showForm(string $id)
    {
        $profile = Auth::guard('operator')->user()?->operatorProfile;

        $booking = OpsCargoBooking::forOperatorHub($profile)
            ->with(['route.originPort', 'route.destinationPort', 'shipper'])
            ->findOrFail($id);

        return view('operator.epods.form', [
            'role' => 'operator',
            'booking' => $booking,
        ]);
    }

    /**
     * Store electronic proof of delivery & finalize cargo fulfillment.
     */
    public function store(Request $request, string $id)
    {
        $validated = $request->validate([
            'recipient_name' => 'required|string|max:255',
            'recipient_phone' => 'required|string|max:50',
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
            'signature_data' => 'nullable|string',
            'photo' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        $operatorProfile = Auth::guard('operator')->user()->operatorProfile;
        $booking = OpsCargoBooking::forOperatorHub($operatorProfile)
            ->with(['escrowLedger', 'invoices', 'shipmentLegs', 'destinationHub', 'route.destinationPort'])
            ->findOrFail($id);

        if (
            in_array($booking->cargo_status, [OpsCargoBooking::STATUS_FAILED, OpsCargoBooking::STATUS_CANCELLED, OpsCargoBooking::STATUS_CLAIM_HOLD], true)
            || $booking->escrowLedger?->isFrozenOrRefunded()
            || $booking->invoices->contains(fn ($inv) => $inv->isRefundedOrPartial() || $inv->payment_status === 'CANCELLED')
            || $booking->shipmentLegs->contains('status', OpsShipmentLeg::STATUS_FAILED)
        ) {
            return back()->with('error', "ePOD capture blocked: consignment {$booking->tracking_number} is halted, failed, or financially refunded.");
        }

        $country = $booking->destinationHub?->country_code ?? $booking->route?->destinationPort?->country_code;
        $pointCountry = app(IslandReachabilityService::class)->locateCountry((float) $validated['latitude'], (float) $validated['longitude']);
        if (! $country || $pointCountry !== $country) {
            return back()->withErrors(['latitude' => 'Choose a land location in the shipment destination country.'])->withInput();
        }

        // Persist base64 recipient signature PNG when provided by the canvas widget.
        $signaturePath = null;
        if (! empty($validated['signature_data']) && str_contains($validated['signature_data'], 'data:image')) {
            $base64 = substr($validated['signature_data'], strpos($validated['signature_data'], ',') + 1);
            $decoded = base64_decode($base64);
            if ($decoded !== false) {
                $signaturePath = 'epod_signatures/'.$booking->tracking_number.'_'.time().'.png';
                Storage::disk('public')->put($signaturePath, $decoded);
            }
        }

        // 1. Create ePOD
        OpsEpod::updateOrCreate(
            ['cargo_booking_id' => $booking->id],
            [
                'recipient_name' => $validated['recipient_name'],
                'recipient_phone' => $validated['recipient_phone'],
                'signature_image_path' => $signaturePath ?? ('epod_signatures/'.$booking->tracking_number.'.png'),
                'latitude' => $validated['latitude'],
                'longitude' => $validated['longitude'],
                'confirmed_at' => now(),
            ]
        );

        if ($request->hasFile('photo')) {
            $user = Auth::guard('operator')->user();
            if ($user) {
                app(CargoPhotoService::class)->storeCompressedPhoto(
                    $request->file('photo'),
                    $booking,
                    $user,
                    CargoInspectionPhoto::STAGE_EPOD,
                    $booking->shipmentLegs->sortByDesc('sequence_order')->first()?->id,
                    "e-POD handover photo ({$validated['recipient_name']})"
                );
            }
        }

        // 2. Mark booking and any open final delivery leg as DELIVERED / COMPLETED
        $now = now();
        $booking->update([
            'cargo_status' => 'DELIVERED',
        ]);

        $booking->shipmentLegs()
            ->where('status', '!=', OpsShipmentLeg::STATUS_COMPLETED)
            ->orderByDesc('sequence_order')
            ->limit(1)
            ->update([
                'status' => OpsShipmentLeg::STATUS_COMPLETED,
                'arrived_at' => $now,
                'handed_over_at' => $now,
                'assigned_operator_id' => $operatorProfile?->id,
            ]);

        // 3. Create Delivered Tracking Event
        OpsTrackingEvent::create([
            'cargo_booking_id' => $booking->id,
            'event_name' => "Consignment Successfully Delivered & ePOD Signed by {$validated['recipient_name']}",
            'current_status' => 'DELIVERED',
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
            'operator_id' => $operatorProfile?->id,
            'event_timestamp' => now(),
        ]);

        // 4. Update Escrow Ledger to FULLY_SETTLED & calculate revenue split (78% operator, 12% platform fee, 10% tax/port)
        $this->escrowService->checkAndReleaseMilestone($booking, 'DELIVERED');

        WaNotificationService::notifyDelivered(
            $booking,
            $validated['recipient_name'],
            $validated['recipient_phone']
        );

        return redirect()->route('operator.bookings.show', $booking->id)
            ->with('success', "ePOD recorded and verified. Consignment {$booking->tracking_number} marked as DELIVERED.");
    }
}
