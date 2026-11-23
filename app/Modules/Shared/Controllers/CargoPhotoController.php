<?php

namespace App\Modules\Shared\Controllers;

use App\Modules\Shared\Models\CargoInspectionPhoto;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Services\CargoPhotoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CargoPhotoController extends Controller
{
    public function storeForOperator(Request $request, string $bookingId, CargoPhotoService $photoService): RedirectResponse
    {
        $user = Auth::guard('operator')->user();
        $profile = $user?->operatorProfile;
        if (! $user || ! $profile) {
            abort(403, 'Operator profile missing.');
        }

        $validated = $request->validate([
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'stage' => ['nullable', 'string', 'in:RECEIVE_HUB,INCIDENT,EPOD'],
            'shipment_leg_id' => ['nullable', 'uuid', 'exists:ops_shipment_legs,id'],
            'caption' => ['nullable', 'string', 'max:255'],
        ]);

        $booking = OpsCargoBooking::forOperatorHub($profile)->findOrFail($bookingId);
        $photoService->storeCompressedPhoto(
            $request->file('photo'),
            $booking,
            $user,
            $validated['stage'] ?? CargoInspectionPhoto::STAGE_RECEIVE_HUB,
            $validated['shipment_leg_id'] ?? null,
            $validated['caption'] ?? null
        );

        return back()->with('success', 'Cargo inspection photo compressed and stored.');
    }

    public function stream(Request $request, string $photoId): StreamedResponse
    {
        $photo = CargoInspectionPhoto::with('cargoBooking')->findOrFail($photoId);
        $booking = $photo->cargoBooking;
        if (! $booking) {
            abort(404);
        }

        $authorized = false;
        if (Auth::guard('admin')->check()) {
            $authorized = true;
        } elseif ($customer = Auth::guard('customer')->user()) {
            $authorized = (string) $booking->shipper_id === (string) $customer->id;
        } elseif ($operator = Auth::guard('operator')->user()) {
            $profile = $operator->operatorProfile;
            if ($profile) {
                $authorized = OpsCargoBooking::where('id', $booking->id)
                    ->where(function ($q) use ($profile): void {
                        $q->forOperatorHub($profile);
                        if ($profile->isCountryOperator()) {
                            $q->orWhere(fn ($cq) => $cq->forOperatorCountry($profile));
                        }
                    })->exists();
            }
        }

        if (! $authorized) {
            abort(403, 'Unauthorized access to private cargo inspection photo.');
        }

        if (! Storage::disk('local')->exists($photo->storage_path)) {
            abort(404, 'Photo file not found.');
        }

        return Storage::disk('local')->response($photo->storage_path, null, [
            'Content-Type' => $photo->mime_type,
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
