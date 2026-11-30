<?php

namespace App\Modules\Shared\Controllers;

use App\Modules\Operator\Services\Legs\LegAuthorizationGuard;
use App\Modules\Shared\Models\CargoInspectionPhoto;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Services\CargoPhotoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CargoPhotoController extends Controller
{
    public function storeForOperator(Request $request, string $bookingId, CargoPhotoService $photoService): RedirectResponse
    {
        $user = Auth::guard('operator')->user();
        $profile = $user?->operatorProfile;
        if (! $user || ! $profile) {
            abort(403, __('Operator profile missing.'));
        }

        $validated = $request->validate([
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'stage' => ['nullable', 'string', 'in:RECEIVE_HUB,INCIDENT,EPOD'],
            'shipment_leg_id' => ['nullable', 'uuid', 'exists:ops_shipment_legs,id'],
            'caption' => ['nullable', 'string', 'max:255'],
        ]);

        $booking = OpsCargoBooking::forOperatorCountry($profile)->paidSettled()
            ->with(['shipmentLegs', 'escrowLedger'])->findOrFail($bookingId);
        abort_if($booking->cargo_status === 'CUSTOMS_HOLD' || app(LegAuthorizationGuard::class)->isExecutionBlocked($booking), 403, __('This shipment is unavailable for photo changes.'));
        $leg = isset($validated['shipment_leg_id'])
            ? $booking->shipmentLegs()->forOperatorCountry($profile)->findOrFail($validated['shipment_leg_id'])
            : null;
        $photoService->storeCompressedPhoto(
            $request->file('photo'),
            $booking,
            $user,
            $validated['stage'] ?? CargoInspectionPhoto::STAGE_RECEIVE_HUB,
            $leg?->id,
            $validated['caption'] ?? null
        );

        return back()->with('success', __('Cargo inspection photo saved.'));
    }

    public function destroyForOperator(string $bookingId, string $photoId): RedirectResponse
    {
        $user = Auth::guard('operator')->user();
        DB::transaction(function () use ($user, $bookingId, $photoId): void {
            $booking = OpsCargoBooking::forOperatorCountry($user?->operatorProfile)->paidSettled()
                ->with(['shipmentLegs', 'escrowLedger'])->lockForUpdate()->findOrFail($bookingId);
            abort_if($booking->cargo_status === 'CUSTOMS_HOLD' || app(LegAuthorizationGuard::class)->isExecutionBlocked($booking), 403, __('This shipment is unavailable for photo changes.'));
            $photo = $booking->inspectionPhotos()->where('uploaded_by', $user->id)
                ->where('stage', CargoInspectionPhoto::STAGE_RECEIVE_HUB)->lockForUpdate()->findOrFail($photoId);
            $photo->delete();
            DB::afterCommit(fn () => Storage::disk('local')->delete($photo->storage_path));
        }, 3);

        return back()->with('success', __('Cargo inspection photo removed.'));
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
                    ->forOperatorCountry($profile)
                    ->exists();
            }
        }

        if (! $authorized) {
            abort(403, __('Unauthorized access to private cargo inspection photo.'));
        }

        if (! Storage::disk('local')->exists($photo->storage_path)) {
            abort(404, __('Photo file not found.'));
        }

        return Storage::disk('local')->response($photo->storage_path, null, [
            'Content-Type' => $photo->mime_type,
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
