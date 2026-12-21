<?php

namespace App\Modules\Operator\Controllers;

use App\Events\FleetLocationUpdated;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\CargoInspectionPhoto;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsEpod;
use App\Modules\Shared\Models\OpsFleetTelemetry;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\CargoPhotoService;
use App\Modules\Shared\Services\CustomsDocumentPrerequisite;
use App\Modules\Shared\Services\EscrowSettlementService;
use App\Modules\Shared\Services\Geo\IslandReachabilityService;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use App\Notifications\ShipmentStatusNotification;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EpodController extends Controller
{
    private const RECIPIENT_RELATIONS = [
        'CONSIGNEE' => 'Receiver / Consignee',
        'WAREHOUSE' => 'Warehouse Staff',
        'FAMILY' => 'Family / Representative',
        'SECURITY' => 'Security Desk',
    ];

    public function __construct(
        protected EscrowSettlementService $escrowService
    ) {}

    private function resolveAuthorizedBooking(string $id, ?OpsOperatorProfile $profile, array $relations = []): OpsCargoBooking
    {
        $booking = OpsCargoBooking::forOperatorCountry($profile)->with($relations)->findOrFail($id);

        $destCountry = strtoupper((string) (
            $booking->destinationHub?->country_code
            ?? $booking->route?->destinationPort?->country_code
            ?? $booking->shipmentLegs->sortByDesc('sequence_order')->first()?->toHub?->country_code
            ?? ''
        ));
        $opCountry = strtoupper(trim((string) ($profile?->country_code ?? '')));

        if (! $profile?->isCountryOperator() || $destCountry === '' || $destCountry !== $opCountry) {
            abort(403, __('e-POD capture is restricted to the destination country operator (:country).', [
                'country' => $destCountry !== '' ? $destCountry : '-',
            ]));
        }

        return $booking;
    }

    /**
     * @return array{level: 'info'|'error', message: string}|null
     */
    private function evaluateEpodEligibility(OpsCargoBooking $booking): ?array
    {
        if ($booking->cargo_status === OpsCargoBooking::STATUS_DELIVERED || $booking->epod !== null) {
            return [
                'level' => 'info',
                'message' => __('e-POD has already been recorded for consignment :tracking.', [
                    'tracking' => $booking->tracking_number,
                ]),
            ];
        }

        if (
            $booking->isExecutionHalted()
            || $booking->cargo_status === 'CUSTOMS_HOLD'
            || $booking->escrowLedger?->isFrozenOrRefunded()
            || $booking->invoices->contains(fn ($inv): bool => $inv->isRefundedOrPartial() || $inv->payment_status === AdmInvoice::STATUS_CANCELLED)
            || $booking->shipmentLegs->contains(fn (OpsShipmentLeg $leg): bool => $leg->customs_status === 'CUSTOMS_HOLD'
                || in_array($leg->status, [OpsShipmentLeg::STATUS_FAILED, OpsShipmentLeg::STATUS_CANCELLED], true))
        ) {
            return [
                'level' => 'error',
                'message' => __('ePOD capture blocked: consignment :tracking is halted, failed, or financially refunded.', [
                    'tracking' => $booking->tracking_number,
                ]),
            ];
        }

        if (! $booking->invoices->contains(fn ($inv): bool => $inv->payment_status === AdmInvoice::STATUS_PAID_SETTLED)) {
            return [
                'level' => 'error',
                'message' => __('ePOD capture blocked: customer invoice for :tracking must reach PAID_SETTLED before delivery confirmation.', [
                    'tracking' => $booking->tracking_number,
                ]),
            ];
        }

        if (! app(CustomsDocumentPrerequisite::class)->status($booking)['ready']) {
            return ['level' => 'error', 'message' => __('Mandatory customs documents must be verified before delivery confirmation.')];
        }

        if (! $booking->hasPickupOrLegacyProgress()) {
            return ['level' => 'error', 'message' => __('pickup.handover_required')];
        }

        $legs = $booking->shipmentLegs->sortBy('sequence_order')->values();
        if ($legs->isNotEmpty()) {
            $finalLeg = $legs->last();
            $priorIncomplete = $legs->slice(0, -1)->contains(
                fn (OpsShipmentLeg $leg): bool => ! in_array($leg->status, [
                    OpsShipmentLeg::STATUS_COMPLETED,
                    OpsShipmentLeg::STATUS_HANDED_OVER,
                ], true)
            );

            if ($priorIncomplete) {
                return [
                    'level' => 'error',
                    'message' => __('ePOD capture blocked: all prior shipment legs for :tracking must be completed before final delivery sign-off.', [
                        'tracking' => $booking->tracking_number,
                    ]),
                ];
            }

            if ($finalLeg && in_array($finalLeg->status, [OpsShipmentLeg::STATUS_PENDING, OpsShipmentLeg::STATUS_ASSIGNED], true)) {
                return [
                    'level' => 'error',
                    'message' => __('ePOD capture blocked: final delivery leg #:seq for :tracking must be dispatched before signing e-POD.', [
                        'seq' => $finalLeg->sequence_order,
                        'tracking' => $booking->tracking_number,
                    ]),
                ];
            }
            if ($finalLeg->manifest_id !== null
                && (! in_array($finalLeg->manifest?->status, [OpsManifest::STATUS_ARRIVED, OpsManifest::STATUS_UNLOADED], true)
                    || $finalLeg->manifest->seal_status === 'SEALED_INTACT')) {
                return ['level' => 'error', 'message' => __('Record manifest arrival and verify the seal before confirming handover.')];
            }
        }

        return null;
    }

    /**
     * @return array{bytes: string, ext: string}|null
     */
    private function decodeSignatureImage(string $rawData): ?array
    {
        if (strlen($rawData) > 1048576 || ! preg_match('/^data:image\/(png|jpeg|jpg|webp);base64,(.+)$/is', trim($rawData), $matches)) {
            return null;
        }

        $decoded = base64_decode($matches[2], true);
        if ($decoded === false || $decoded === '') {
            return null;
        }

        $dimensions = @getimagesizefromstring($decoded);
        $extension = match ($dimensions[2] ?? null) {
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_WEBP => 'webp',
            default => null,
        };
        if ($extension === null || $dimensions[0] > 2048 || $dimensions[1] > 1024) {
            return null;
        }

        $image = @imagecreatefromstring($decoded);
        if ($image === false) {
            return null;
        }
        imagepalettetotruecolor($image);
        $ink = 0;
        $background = false;
        for ($y = 0; $y < $dimensions[1]; $y++) {
            for ($x = 0; $x < $dimensions[0]; $x++) {
                $pixel = imagecolorat($image, $x, $y);
                $brightness = (($pixel >> 16) & 255) + (($pixel >> 8) & 255) + ($pixel & 255);
                if (($pixel >> 24) < 100 && $brightness < 600) {
                    $ink++;
                } else {
                    $background = true;
                }
                if ($ink >= 5 && $background) {
                    return ['bytes' => $decoded, 'ext' => $extension];
                }
            }
        }

        return null;
    }

    /**
     * Show ePOD entry terminal for a consignment.
     */
    public function showForm(string $id)
    {
        $profile = Auth::guard('operator')->user()?->operatorProfile;
        $booking = $this->resolveAuthorizedBooking($id, $profile, [
            'originHub',
            'destinationHub',
            'route.originPort',
            'route.destinationPort',
            'shipper',
            'escrowLedger',
            'invoices',
            'shipmentLegs.toHub',
            'epod',
        ]);

        if ($block = $this->evaluateEpodEligibility($booking)) {
            return redirect()->route('operator.bookings.show', $booking->id)
                ->with($block['level'], $block['message']);
        }

        return view('operator.epods.form', [
            'role' => 'operator',
            'profile' => $profile,
            'booking' => $booking,
        ]);
    }

    /**
     * Store electronic proof of delivery & finalize cargo fulfillment.
     */
    public function store(Request $request, string $id)
    {
        $operatorUser = Auth::guard('operator')->user();
        $operatorProfile = $operatorUser?->operatorProfile;
        $booking = $this->resolveAuthorizedBooking($id, $operatorProfile, [
            'escrowLedger',
            'invoices',
            'shipmentLegs.toHub',
            'destinationHub',
            'route.destinationPort',
            'shipper',
            'epod',
        ]);

        if ($block = $this->evaluateEpodEligibility($booking)) {
            $redirect = $block['level'] === 'info'
                ? redirect()->route('operator.bookings.show', $booking->id)
                : back();

            return $redirect->with($block['level'], $block['message']);
        }

        $validated = $request->validate([
            'recipient_name' => 'required|string|max:255',
            'recipient_relation' => 'nullable|in:CONSIGNEE,WAREHOUSE,FAMILY,SECURITY',
            'recipient_phone' => 'required|string|max:50',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'signature_data' => 'required|string',
            'photo' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        $signature = $this->decodeSignatureImage($validated['signature_data']);
        if ($signature === null) {
            return back()
                ->withErrors(['signature_data' => __('Please capture a valid recipient electronic signature before confirming delivery.')])
                ->withInput($request->except(['signature_data', 'photo']));
        }

        $country = $booking->destinationHub?->country_code
            ?? $booking->route?->destinationPort?->country_code
            ?? $booking->shipmentLegs->sortByDesc('sequence_order')->first()?->toHub?->country_code;
        $pointCountry = app(IslandReachabilityService::class)->locateCountry((float) $validated['latitude'], (float) $validated['longitude']);
        if (! $country || $pointCountry !== strtoupper($country)) {
            return back()->withErrors(['latitude' => __('Choose a land location in the shipment destination country.')])->withInput();
        }

        $relationCode = $validated['recipient_relation'] ?? 'CONSIGNEE';
        $relationLabel = self::RECIPIENT_RELATIONS[$relationCode] ?? 'Receiver / Consignee';
        $uploadedPhoto = $request->hasFile('photo') ? $request->file('photo') : null;
        $signaturePath = 'epod_signatures/'.$booking->id.'/'.Str::uuid().'.'.$signature['ext'];

        $photoProofPath = null;
        try {
            $txResult = DB::transaction(function () use (
                $booking,
                $operatorUser,
                $operatorProfile,
                $validated,
                $relationCode,
                $relationLabel,
                $signaturePath,
                $signature,
                $uploadedPhoto,
                $request,
                &$photoProofPath
            ): array {
                $lockedBooking = OpsCargoBooking::with(['escrowLedger', 'invoices', 'shipmentLegs.toHub', 'shipmentLegs.manifest', 'epod'])
                    ->lockForUpdate()
                    ->findOrFail($booking->id);

                if ($recheck = $this->evaluateEpodEligibility($lockedBooking)) {
                    return ['blocked' => $recheck];
                }

                $previousStatus = $lockedBooking->cargo_status;
                if (! Storage::disk('local')->put($signaturePath, $signature['bytes'])) {
                    throw ValidationException::withMessages([
                        'signature_data' => __('The electronic signature could not be saved. Please try again.'),
                    ]);
                }

                if ($uploadedPhoto && $operatorUser) {
                    $photoRecord = app(CargoPhotoService::class)->storeCompressedPhoto(
                        $uploadedPhoto,
                        $lockedBooking,
                        $operatorUser,
                        CargoInspectionPhoto::STAGE_EPOD,
                        $lockedBooking->shipmentLegs->sortByDesc('sequence_order')->first()?->id,
                        "e-POD handover photo ({$validated['recipient_name']}, {$relationLabel})"
                    );
                    $photoProofPath = $photoRecord->storage_path;
                }

                $now = now();
                $epod = OpsEpod::create([
                    'cargo_booking_id' => $lockedBooking->id,
                    'recipient_name' => $validated['recipient_name'],
                    'recipient_relation' => $relationCode,
                    'recipient_phone' => $validated['recipient_phone'],
                    'signature_image_path' => $signaturePath,
                    'photo_proof_path' => $photoProofPath,
                    'latitude' => $validated['latitude'],
                    'longitude' => $validated['longitude'],
                    'confirmed_at' => $now,
                ]);

                $lockedBooking->update([
                    'cargo_status' => OpsCargoBooking::STATUS_DELIVERED,
                ]);

                $nonTerminalLegs = $lockedBooking->shipmentLegs()
                    ->whereNotIn('status', [
                        OpsShipmentLeg::STATUS_COMPLETED,
                        OpsShipmentLeg::STATUS_FAILED,
                        OpsShipmentLeg::STATUS_CANCELLED,
                    ])
                    ->orderBy('sequence_order')
                    ->get();

                $finalLegId = $nonTerminalLegs->last()?->id;
                foreach ($nonTerminalLegs as $leg) {
                    $leg->update([
                        'status' => OpsShipmentLeg::STATUS_COMPLETED,
                        'arrived_at' => $leg->arrived_at ?? $now,
                        'handed_over_at' => $leg->handed_over_at ?? $now,
                        'assigned_operator_id' => $leg->id === $finalLegId
                            ? ($operatorProfile?->id ?? $leg->assigned_operator_id)
                            : ($leg->assigned_operator_id ?? $operatorProfile?->id),
                    ]);
                }

                OpsTrackingEvent::create([
                    'cargo_booking_id' => $lockedBooking->id,
                    'event_type' => 'epod_signed',
                    'source' => 'operator',
                    'actor_role' => 'operator',
                    'actor_user_id' => $operatorUser?->id,
                    'location_source' => 'epod',
                    'location_name' => __('tracking.delivery_address'),
                    'event_name' => "Consignment Successfully Delivered & ePOD Signed by {$validated['recipient_name']} ({$relationLabel})",
                    'current_status' => OpsCargoBooking::STATUS_DELIVERED,
                    'latitude' => $validated['latitude'],
                    'longitude' => $validated['longitude'],
                    'operator_id' => $operatorProfile?->id,
                    'event_timestamp' => $now,
                ]);

                $this->escrowService->checkAndReleaseMilestone(
                    $lockedBooking->fresh(['shipmentLegs', 'escrowLedger']),
                    OpsCargoBooking::STATUS_DELIVERED
                );

                AuditLogService::record(
                    'EPOD_SIGNED',
                    'ops_epods',
                    (string) $epod->id,
                    ['cargo_status' => $previousStatus],
                    [
                        'cargo_booking_id' => $lockedBooking->id,
                        'tracking_number' => $lockedBooking->tracking_number,
                        'cargo_status' => OpsCargoBooking::STATUS_DELIVERED,
                        'recipient_name' => $validated['recipient_name'],
                        'recipient_relation' => $relationCode,
                        'recipient_phone' => $validated['recipient_phone'],
                        'signature_image_path' => $signaturePath,
                        'latitude' => (float) $validated['latitude'],
                        'longitude' => (float) $validated['longitude'],
                    ],
                    $request,
                    $operatorUser,
                    'OPERATOR'
                );

                return ['blocked' => null];
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete(array_filter([$signaturePath, $photoProofPath]));

            throw $e;
        }

        if (($txResult['blocked'] ?? null) !== null) {
            $recheck = $txResult['blocked'];
            $redirect = $recheck['level'] === 'info'
                ? redirect()->route('operator.bookings.show', $booking->id)
                : back();

            return $redirect->with($recheck['level'], $recheck['message']);
        }

        app(LiveTelemetryCacheService::class)->forgetBooking($booking->id);

        try {
            $freshBooking = $booking->fresh(['shipmentLegs']);
            $telemetry = new OpsFleetTelemetry([
                'device_id' => 'EPOD-'.strtoupper(substr($booking->id, 0, 8)),
                'latitude' => (float) $validated['latitude'],
                'longitude' => (float) $validated['longitude'],
                'speed_knots' => 0.0,
                'heading_degrees' => 0.0,
                'recorded_at' => now(),
            ]);
            broadcast(new FleetLocationUpdated($telemetry, [
                'position_source' => 'epod',
                'cargo_booking_id' => $booking->id,
                'tracking_number' => $booking->tracking_number,
                'cargo_status' => 'DELIVERED',
                'status' => 'DELIVERED',
                'fraction' => 1.0,
                'legs' => ($freshBooking?->shipmentLegs ?? collect())->sortBy('sequence_order')->map(fn (OpsShipmentLeg $item): array => [
                    'id' => $item->id,
                    'sequence_order' => $item->sequence_order,
                    'status' => $item->status,
                ])->values()->all(),
            ]));
        } catch (\Throwable $e) {
            Log::debug('ePOD delivered broadcast skipped', ['error' => $e->getMessage()]);
        }

        try {
            if ($booking->shipper) {
                $shipperLocale = $booking->shipper->locale;
                $booking->shipper->notify(new ShipmentStatusNotification(
                    $booking->tracking_number,
                    'DELIVERED',
                    __('Consignment Delivered & ePOD Signed', [], $shipperLocale),
                    __('Signed by :recipient. Final delivery confirmed.', ['recipient' => $validated['recipient_name']], $shipperLocale),
                    route('customer.bookings.show', $booking->id, false)
                ));
            }
        } catch (\Throwable) {
        }

        WaNotificationService::notifyDelivered(
            $booking,
            $validated['recipient_name'],
            $validated['recipient_phone']
        );

        return redirect()->route('operator.bookings.show', $booking->id)
            ->with('success', __('ePOD recorded and verified. Consignment :tracking marked as DELIVERED.', [
                'tracking' => $booking->tracking_number,
            ]));
    }
}
