<?php

namespace App\Modules\Customer\Controllers;

use App\Modules\Shared\Models\CargoInspectionPhoto;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\CargoPhotoService;
use App\Notifications\ShipmentStatusNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ClaimController
{
    public function store(Request $request, string $booking, CargoPhotoService $photoService): RedirectResponse
    {
        $customer = $request->user('customer');
        $owned = $customer->bookings()->findOrFail($booking);
        $data = $request->validate([
            'category' => ['required', 'in:DAMAGED,MISSING,DELAY,BILLING'],
            'description' => ['required', 'string', 'max:2500'],
            'photo' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:2048', 'dimensions:max_width=8000,max_height=8000'],
        ]);
        $storedPath = null;

        try {
            $incident = DB::transaction(function () use ($customer, $owned, $data, $photoService, &$storedPath): OpsIncidentEscalation {
                $booking = OpsCargoBooking::with(['escrowLedger', 'invoices', 'customerClaims', 'epod', 'shipmentLegs'])
                    ->lockForUpdate()
                    ->findOrFail($owned->id);
                $lockedCustomer = User::lockForUpdate()->findOrFail($customer->id);
                abort_unless($lockedCustomer->isActive() && ! $lockedCustomer->anonymized_at, 403);
                if (! $booking->canFileCustomerClaim()) {
                    throw ValidationException::withMessages([
                        'category' => __('This shipment is outside the claim window, already refunded, or already has an active claim.'),
                    ]);
                }

                $incident = $booking->customerClaims()->create([
                    'incident_ticket_no' => 'CLM-'.now()->format('Ymd').'-'.Str::upper(Str::random(12)),
                    'reported_by_role' => 'CUSTOMER',
                    'incident_type' => 'CUSTOMER_CLAIM',
                    'claim_category' => $data['category'],
                    'claim_description' => $data['description'],
                    'approval_status' => OpsIncidentEscalation::STATUS_PENDING_REVIEW,
                ]);

                if (isset($data['photo'])) {
                    $photo = $photoService->storeCompressedPhoto($data['photo'], $booking, $customer, CargoInspectionPhoto::STAGE_INCIDENT);
                    $storedPath = $photo->storage_path;
                    $photo->forceFill(['incident_escalation_id' => $incident->id])->save();
                }

                return $incident;
            });
        } catch (Throwable $error) {
            if ($storedPath !== null) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $error;
        }

        $this->notifyReviewers($owned, $incident);

        return redirect()->to(route('customer.bookings.show', $owned).'#epod')
            ->with('success', __('Claim :ticket submitted.', ['ticket' => $incident->incident_ticket_no]));
    }

    private function notifyReviewers(OpsCargoBooking $booking, OpsIncidentEscalation $incident): void
    {
        $operatorIds = $booking->shipmentLegs()->whereNotNull('assigned_operator_id')
            ->pluck('assigned_operator_id')->push($booking->assigned_operator_id)->filter()->unique();
        $title = __('Customer Claim Submitted');
        $message = $incident->incident_ticket_no.' · '.$incident->claim_category;

        User::where('status', 'ACTIVE')->where(function ($query) use ($operatorIds): void {
            $query->where('user_type', 'ADMIN_USER')
                ->orWhereHas('operatorProfile', fn ($profile) => $profile->whereIn('id', $operatorIds));
        })->chunkById(100, function ($reviewers) use ($booking, $incident, $title, $message): void {
            foreach ($reviewers as $reviewer) {
                $url = $reviewer->isAdmin() ? route('admin.incidents.show', $incident) : route('operator.bookings.show', $booking);

                try {
                    Notification::send($reviewer, new ShipmentStatusNotification($booking->tracking_number, 'CUSTOMER_CLAIM', $title, $message, $url));
                } catch (Throwable $error) {
                    report($error);
                }
            }
        });
    }
}
