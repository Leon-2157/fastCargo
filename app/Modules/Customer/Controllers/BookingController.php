<?php

namespace App\Modules\Customer\Controllers;

use App\Modules\Customer\Services\BookingCancellation;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Services\CustomsDocumentPrerequisite;
use App\Modules\Shared\Services\DeliveryPreferenceService;
use App\Modules\Shared\Services\Documents\ShipmentDocumentGenerator;
use App\Modules\Shared\Services\ShipmentPickup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BookingController extends Controller
{
    /**
     * Display a listing of the customer's cargo bookings.
     */
    public function index(Request $request)
    {
        $user = Auth::guard('customer')->user();

        $query = OpsCargoBooking::where('shipper_id', $user->id)
            ->with(['originHub', 'destinationHub', 'route.originPort', 'route.destinationPort', 'items', 'shipmentLegs', 'invoices'])
            ->latest();

        $statusFilter = strtoupper((string) $request->input('status', 'ALL'));
        if ($statusFilter === 'UNPAID') {
            $query->where('cargo_status', '!=', 'CANCELLED')
                ->whereHas('invoices', fn ($q) => $q->whereIn('payment_status', ['UNPAID', 'PENDING', 'PARTIALLY_PAID', 'OVERDUE']));
        } elseif ($statusFilter === 'ACTIVE_TRANSIT') {
            $query->whereNotIn('cargo_status', OpsCargoBooking::INACTIVE);
        } elseif ($statusFilter === 'HOLD') {
            $query->onHold();
        } elseif ($statusFilter === 'CUSTOMS_HOLD') {
            $query->whereIn('cargo_status', ['CUSTOMS_INSPECTION', 'WEATHER_HOLD', 'CLAIM_HOLD']);
        } elseif ($statusFilter !== '' && $statusFilter !== 'ALL') {
            $query->where('cargo_status', $statusFilter);
        }

        if ($request->filled('search')) {
            $term = addcslashes(trim((string) $request->search), '\\%_');
            $query->where('tracking_number', 'LIKE', "%{$term}%");
        }

        $bookings = $query->paginate(10)->withQueryString();

        $counts = [
            'total' => OpsCargoBooking::where('shipper_id', $user->id)->count(),
            'unpaid' => OpsCargoBooking::where('shipper_id', $user->id)
                ->where('cargo_status', '!=', 'CANCELLED')
                ->whereHas('invoices', fn ($q) => $q->whereIn('payment_status', ['UNPAID', 'PENDING', 'PARTIALLY_PAID', 'OVERDUE']))
                ->count(),
            'booked' => OpsCargoBooking::where('shipper_id', $user->id)->where('cargo_status', 'BOOKED')->count(),
            'in_transit' => OpsCargoBooking::where('shipper_id', $user->id)
                ->whereNotIn('cargo_status', OpsCargoBooking::INACTIVE)
                ->count(),
            'on_hold' => OpsCargoBooking::where('shipper_id', $user->id)->onHold()->count(),
            'customs_hold' => OpsCargoBooking::where('shipper_id', $user->id)->whereIn('cargo_status', ['CUSTOMS_INSPECTION', 'WEATHER_HOLD', 'CLAIM_HOLD'])->count(),
            'delivered' => OpsCargoBooking::where('shipper_id', $user->id)->where('cargo_status', 'DELIVERED')->count(),
            'cancelled' => OpsCargoBooking::where('shipper_id', $user->id)->where('cargo_status', 'CANCELLED')->count(),
        ];

        return view('customer.cargo_bookings.index', [
            'role' => 'customer',
            'bookings' => $bookings,
            'counts' => $counts,
        ]);
    }

    /**
     * Show the booking wizard.
     */
    public function create()
    {
        return view('customer.cargo_bookings.create', [
            'role' => 'customer',
        ]);
    }

    /**
     * Display details of a specific cargo booking.
     */
    public function show(string $id)
    {
        $user = Auth::guard('customer')->user();

        $booking = OpsCargoBooking::where('shipper_id', $user->id)
            ->where('id', $id)
            ->with([
                'originHub',
                'destinationHub',
                'shipmentLegs.fromHub',
                'shipmentLegs.toHub',
                'route.originPort',
                'route.destinationPort',
                'items',
                'trackingEvents' => fn ($events) => $events->where('event_type', 'booking_created'),
                'invoices',
                'manifests',
                'epod',
                'inspectionPhotos',
                'customsDocuments',
                'rating',
                'customerClaims' => fn ($query) => $query->latest(),
                'escrowLedger',
            ])
            ->firstOrFail();

        $signaturePath = $booking->epod?->signature_image_path;

        return view('customer.cargo_bookings.show', [
            'role' => 'customer',
            'booking' => $booking,
            'hasSignatureImage' => is_string($signaturePath) && $signaturePath !== '' && Storage::disk('local')->exists($signaturePath),
        ]);
    }

    public function readyForPickup(Request $request, string $id, ShipmentPickup $pickup): RedirectResponse
    {
        $data = $request->validate(['pickup_cycle' => $pickup::CYCLE]);
        $pickup->ready(Auth::guard('customer')->user(), $id, (int) $data['pickup_cycle']);

        return back()->with('success', __('pickup.saved'));
    }

    /**
     * Cancel an eligible cargo booking.
     */
    public function cancel(string $id)
    {
        $user = Auth::guard('customer')->user();
        $error = app(BookingCancellation::class)->cancel($user, $id);
        if ($error) {
            return back()->with('error', $error);
        }

        $tracking = $user->bookings()->whereKey($id)->value('tracking_number');

        return redirect()->route('customer.bookings.index')
            ->with('success', __('Booking :tracking has been cancelled successfully.', ['tracking' => $tracking]));
    }

    public function downloadLabel(string $id, ShipmentDocumentGenerator $generator): Response
    {
        $user = Auth::guard('customer')->user();
        $booking = OpsCargoBooking::where('shipper_id', $user->id)
            ->where('id', $id)
            ->firstOrFail();

        abort_if(
            in_array($booking->cargo_status, [OpsCargoBooking::STATUS_CANCELLED, OpsCargoBooking::STATUS_FAILED], true),
            409,
            __('Shipping labels cannot be downloaded for cancelled or failed consignments.')
        );

        $binary = $generator->renderShippingLabelPdf($booking);

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$generator->shippingLabelFilename($booking).'"',
        ]);
    }

    public function epodSignature(string $id): StreamedResponse
    {
        $user = Auth::guard('customer')->user();
        $booking = OpsCargoBooking::where('shipper_id', $user->id)
            ->with('epod')
            ->findOrFail($id);

        $path = $booking->epod?->signature_image_path;
        if (! is_string($path) || $path === '' || ! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        $mimeType = Storage::disk('local')->mimeType($path) ?: 'image/png';

        return Storage::disk('local')->response($path, null, [
            'Content-Type' => $mimeType,
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function updateDeliveryPreference(Request $request, string $id): RedirectResponse
    {
        $user = Auth::guard('customer')->user();
        $data = $request->validate([
            'delivery_slot_preference' => ['required', Rule::in(array_keys(DeliveryPreferenceService::OPTIONS))],
            'delivery_slot_notes' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($user, $id, $data): void {
            $locked = OpsCargoBooking::where('shipper_id', $user->id)
                ->with('invoices')
                ->lockForUpdate()
                ->findOrFail($id);

            $isPaid = $locked->invoices->contains('payment_status', AdmInvoice::STATUS_PAID_SETTLED);
            if (! $isPaid || $locked->isExecutionHalted() || $locked->cargo_status === 'OUT_FOR_DELIVERY') {
                throw ValidationException::withMessages([
                    'delivery_slot_preference' => __('Delivery slot preferences can no longer be changed for this shipment.'),
                ]);
            }

            $locked->forceFill([
                'delivery_slot_preference' => $data['delivery_slot_preference'],
                'delivery_slot_notes' => ($data['delivery_slot_notes'] ?? null) ?: null,
                'delivery_slot_confirmed_at' => now(),
            ])->save();
        });

        return redirect()->to(route('customer.bookings.show', $id).'#delivery-slot')
            ->with('success', __('Delivery preference saved.'));
    }

    public function deleteCustomsDocument(string $id, string $document): RedirectResponse
    {
        $user = Auth::guard('customer')->user();

        DB::transaction(function () use ($user, $id, $document): void {
            $booking = OpsCargoBooking::where('shipper_id', $user->id)
                ->lockForUpdate()
                ->findOrFail($id);

            if (in_array($booking->cargo_status, [
                OpsCargoBooking::STATUS_DELIVERED,
                OpsCargoBooking::STATUS_CANCELLED,
                OpsCargoBooking::STATUS_FAILED,
            ], true)) {
                throw ValidationException::withMessages([
                    'document' => __('Customs document changes are closed for :status shipments.', [
                        'status' => $booking->cargo_status,
                    ]),
                ]);
            }

            $doc = $booking->customsDocuments()->lockForUpdate()->findOrFail($document);
            if ($doc->verification_status === 'VERIFIED') {
                throw ValidationException::withMessages([
                    'document' => __('Verified customs documents cannot be removed.'),
                ]);
            }

            $current = app(CustomsDocumentPrerequisite::class)->currentDocuments($booking)->get($doc->document_type);
            if ($current?->id === $doc->id && $booking->customsDocuments->where('document_type', $doc->document_type)->contains('verification_status', 'VERIFIED')) {
                throw ValidationException::withMessages([
                    'document' => __('Upload a replacement rather than removing the current version of a previously verified document.'),
                ]);
            }

            $storagePath = $doc->storage_path;
            $doc->delete();

            if (is_string($storagePath) && $storagePath !== '') {
                DB::afterCommit(fn () => Storage::disk('local')->delete($storagePath));
            }
        });

        return redirect()->to(route('customer.bookings.show', $id).'#customs')
            ->with('success', __('Customs document removed.'));
    }
}
