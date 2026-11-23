<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Operator\Services\ManifestSealService;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsManifestItem;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\CustomsDocumentVault;
use App\Modules\Shared\Services\EscrowSettlementService;
use App\Modules\Shared\Services\ManifestCapacityService;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ManifestController extends Controller
{
    public function __construct(
        private readonly EscrowSettlementService $escrowService,
        private readonly ManifestCapacityService $capacity,
    ) {}

    public function index(Request $request)
    {
        $profile = Auth::guard('operator')->user()?->operatorProfile;
        $scopedManifests = OpsManifest::forOperatorHub($profile);

        $query = (clone $scopedManifests)->with(['originPort', 'destinationPort', 'items'])
            ->latest();

        if ($request->filled('status') && $request->status !== 'ALL') {
            $query->where('status', $request->status);
        }

        $manifests = $query->paginate(10)->withQueryString();

        $stats = [
            'preparing' => (clone $scopedManifests)->where('status', 'PREPARING')->count(),
            'sealed' => (clone $scopedManifests)->where('status', 'LOCKED_SEALED')->count(),
            'sailing' => (clone $scopedManifests)->where('status', 'SAILING')->count(),
            'arrived' => (clone $scopedManifests)->where('status', 'ARRIVED')->count(),
        ];

        return view('operator.manifests.index', [
            'role' => 'operator',
            'manifests' => $manifests,
            'stats' => $stats,
        ]);
    }

    public function create()
    {
        $ports = Port::activeApproved()->orderBy('name')->get();

        return view('operator.manifests.create', [
            'role' => 'operator',
            'ports' => $ports,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'origin_port_id' => 'required|string|exists:ports,id',
            'destination_port_id' => 'required|string|different:origin_port_id|exists:ports,id',
            'vessel_or_vehicle_name' => 'required|string|max:255',
            'voyage_number' => 'required|string|max:50',
            'departure_eta' => 'required|date',
            'arrival_eta' => 'required|date|after:departure_eta',
            'cut_off_at' => 'nullable|date|before_or_equal:departure_eta',
            'transport_mode' => 'nullable|in:SEA,TRUCK,AIR',
            'max_weight_kg' => 'nullable|numeric|min:0.01|max:99999999.99',
            'max_volume_cbm' => 'nullable|numeric|min:0.01|max:99999999.99',
            'segregation_type' => ['nullable', Rule::in(ManifestCapacityService::SEGREGATIONS)],
        ]);

        $manifestNumber = sprintf(
            'MMK-%s-%s-%s',
            $validated['origin_port_id'],
            $validated['destination_port_id'],
            date('Ymd').'-'.strtoupper(Str::random(3))
        );

        $manifest = OpsManifest::create(array_merge(array_filter($validated, fn ($value) => $value !== null), [
            'id' => Str::uuid()->toString(),
            'manifest_number' => $manifestNumber,
            'status' => 'PREPARING',
            'scheduled_etd' => $validated['departure_eta'],
            'scheduled_eta' => $validated['arrival_eta'],
        ]));

        return redirect()->route('operator.manifests.show', $manifest->id)
            ->with('success', "Voyage manifest {$manifestNumber} created. You can now allocate consignments.");
    }

    public function show(string $id)
    {
        $profile = Auth::guard('operator')->user()?->operatorProfile;

        $manifest = OpsManifest::forOperatorHub($profile)->with([
            'originPort',
            'destinationPort',
            'manifestItems.cargoBooking.route',
            'manifestItems.cargoBooking.shipper',
            'manifestItems.shipmentLeg',
        ])->findOrFail($id);

        // Fetch unassigned bookings on the same corridor available to load.
        $availableBookings = OpsCargoBooking::forOperatorHub($profile)
            ->where('cargo_status', 'BOOKED')
            ->whereHas('route', function ($q) use ($manifest) {
                $q->where('origin_port_id', $manifest->origin_port_id)
                    ->where('destination_port_id', $manifest->destination_port_id);
            })
            ->whereDoesntHave('manifests', function ($q) use ($manifest) {
                $q->where('manifest_id', $manifest->id);
            })
            ->get();

        // Hourglass Consolidation: fetch matching segment legs from any booking whose origin/final destinations differ.
        $availableLegs = OpsShipmentLeg::with(['cargoBooking.shipper', 'cargoBooking.originHub', 'cargoBooking.destinationHub'])
            ->where('from_hub_id', $manifest->origin_port_id)
            ->where('to_hub_id', $manifest->destination_port_id)
            ->whereNull('manifest_id')
            ->whereIn('status', [OpsShipmentLeg::STATUS_PENDING, OpsShipmentLeg::STATUS_ASSIGNED])
            ->orderBy('sequence_order')
            ->get();

        return view('operator.manifests.show', [
            'role' => 'operator',
            'manifest' => $manifest,
            'availableBookings' => $availableBookings,
            'availableLegs' => $availableLegs,
            'manifestLoad' => $this->capacity->totals($manifest),
            'requiresIsoContainer' => app(ManifestSealService::class)->requiresIsoContainer($manifest),
            'canVerifyArrivalSeal' => $profile?->assigned_hub_id === $manifest->destination_port_id,
        ]);
    }

    public function assignLeg(Request $request, string $id)
    {
        $validated = $request->validate([
            'shipment_leg_id' => 'required|uuid|exists:ops_shipment_legs,id',
            'container_serial_number' => 'required|string|max:20',
            'container_type' => 'required|in:DRY_20FT,DRY_40FT,REEFER_40HC',
        ]);

        return DB::transaction(fn () => $this->allocateLeg($id, $validated), 3);
    }

    private function allocateLeg(string $id, array $validated)
    {
        $profile = Auth::guard('operator')->user()?->operatorProfile;
        $manifest = OpsManifest::forOperatorHub($profile)->lockForUpdate()->findOrFail($id);

        $leg = OpsShipmentLeg::with(['cargoBooking.escrowLedger', 'cargoBooking.invoices', 'cargoBooking.shipmentLegs'])
            ->lockForUpdate()->findOrFail($validated['shipment_leg_id']);

        $booking = $leg->cargoBooking;
        if (
            in_array($leg->status, [OpsShipmentLeg::STATUS_FAILED, OpsShipmentLeg::STATUS_CANCELLED, OpsShipmentLeg::STATUS_COMPLETED], true)
            || ($booking && (
                $booking->isExecutionHalted()
                || ($booking->escrowLedger?->isFrozenOrRefunded() ?? false)
                || $booking->invoices->contains(fn ($inv) => $inv->isRefundedOrPartial() || $inv->payment_status === 'CANCELLED')
                || $booking->shipmentLegs->contains('status', OpsShipmentLeg::STATUS_FAILED)
            ))
        ) {
            return back()->with('error', 'Cannot consolidate a halted, failed, or refunded shipment leg.');
        }

        if ($leg->from_hub_id !== $manifest->origin_port_id || $leg->to_hub_id !== $manifest->destination_port_id) {
            return back()->with('error', 'Leg segment hubs do not match this manifest corridor.');
        }

        if ($leg->manifest_id !== null && $leg->manifest_id !== $manifest->id) {
            return back()->with('error', 'Shipment leg is already consolidated onto another manifest.');
        }

        $this->capacity->assertLoadable($manifest, $booking, $leg);

        OpsManifestItem::firstOrCreate(
            [
                'manifest_id' => $manifest->id,
                'shipment_leg_id' => $leg->id,
            ],
            [
                'cargo_booking_id' => $leg->cargo_booking_id,
                'container_serial_number' => $validated['container_serial_number'],
                'container_type' => $validated['container_type'],
                'seal_number' => 'PENDING_SEAL',
            ]
        );

        $leg->update([
            'manifest_id' => $manifest->id,
            'status' => $leg->status === OpsShipmentLeg::STATUS_PENDING ? OpsShipmentLeg::STATUS_ASSIGNED : $leg->status,
        ]);

        return back()->with('success', "Consolidated leg #{$leg->sequence_order} into container {$validated['container_serial_number']} on {$manifest->manifest_number}.");
    }

    public function seal(Request $request, string $id, CustomsDocumentVault $vault)
    {
        return DB::transaction(fn () => $this->sealManifest($request, $id, $vault), 3);
    }

    private function sealManifest(Request $request, string $id, CustomsDocumentVault $vault)
    {
        $profile = Auth::guard('operator')->user()?->operatorProfile;
        $manifest = OpsManifest::forOperatorHub($profile)->with(['manifestItems.cargoBooking.route', 'manifestItems.shipmentLeg', 'originPort', 'destinationPort'])->lockForUpdate()->findOrFail($id);

        if ($manifest->manifestItems->isEmpty()) {
            return back()->with('error', 'Cannot seal an empty manifest. Allocate at least one consignment first.');
        }

        if (! in_array($manifest->status, OpsManifest::LOADING_STATUSES, true)) {
            return back()->withErrors(['manifest' => 'Only an open manifest can be sealed.']);
        }
        $request->merge(['iso_container_number' => strtoupper((string) $request->input('iso_container_number')) ?: null]);
        $seal = $request->validate([
            'iso_container_number' => [Rule::requiredIf(app(ManifestSealService::class)->requiresIsoContainer($manifest)), 'nullable', 'regex:/^[A-Z]{4}\d{7}$/'],
            'origin_seal_number' => 'required|string|max:48',
        ]);
        $vault->assertManifestReady($manifest);

        $manifest->update([
            ...$seal,
            'seal_status' => 'SEALED_INTACT',
            'status' => 'LOCKED_SEALED',
        ]);

        // Generate tamper-evident seal and update bookings
        foreach ($manifest->manifestItems as $item) {
            $sealCode = $seal['origin_seal_number'];
            $item->update(['seal_number' => $sealCode]);

            if ($item->shipmentLeg) {
                $item->shipmentLeg->update(['manifest_id' => $manifest->id]);
            }

            if ($item->cargoBooking) {
                $item->cargoBooking->loadMissing(['escrowLedger', 'invoices', 'shipmentLegs']);
                if (
                    $item->cargoBooking->isExecutionHalted()
                    || ($item->cargoBooking->escrowLedger?->isFrozenOrRefunded() ?? false)
                    || $item->cargoBooking->invoices->contains(fn ($inv) => $inv->isRefundedOrPartial() || $inv->payment_status === 'CANCELLED')
                    || $item->cargoBooking->shipmentLegs->contains('status', OpsShipmentLeg::STATUS_FAILED)
                ) {
                    continue;
                }

                $item->cargoBooking->update(['cargo_status' => 'GATE_IN']);

                OpsTrackingEvent::create([
                    'cargo_booking_id' => $item->cargoBooking->id,
                    'event_name' => "Consignment Manifested & Sealed into Container {$item->container_serial_number} (Seal: {$sealCode})",
                    'current_status' => 'GATE_IN',
                    'latitude' => $manifest->originPort->latitude ?? -6.1050,
                    'longitude' => $manifest->originPort->longitude ?? 106.8847,
                    'operator_id' => $profile?->id,
                    'event_timestamp' => now(),
                ]);

                if ($item->shipmentLeg) {
                    $this->escrowService->syncFromLegProgress($item->cargoBooking, $item->shipmentLeg);
                }

                WaNotificationService::notifyBookingStatusUpdated(
                    $item->cargoBooking,
                    "Manifested & Sealed ({$item->container_serial_number} / {$sealCode})"
                );
            }
        }

        return back()->with('success', "Manifest {$manifest->manifest_number} locked and security seals affixed.");
    }
}
