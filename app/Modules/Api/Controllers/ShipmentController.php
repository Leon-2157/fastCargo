<?php

namespace App\Modules\Api\Controllers;

use App\Modules\Api\ShipmentAccess;
use App\Modules\Customer\Services\BookingCancellation;
use App\Modules\Customer\Services\BookingOrderService;
use App\Modules\Customer\Services\HubBookingQuote;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\CustomsDocumentPrerequisite;
use App\Modules\Shared\Services\ShipmentEta;
use App\Modules\Shared\Services\ShipmentFilters;
use App\Modules\Shared\Services\ShipmentPickup;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShipmentController
{
    private const FIELDS = ['id', 'tracking_number', 'shipper_id', 'assigned_operator_id', 'carrier_id',
        'origin_hub_id', 'destination_hub_id', 'service_tier', 'cargo_status', 'created_at'];

    private const DETAIL = [...self::FIELDS, 'origin_address', 'pickup_instructions', 'destination_address', 'cargo_type', 'hs_code',
        'total_weight_kg', 'total_volume_cbm', 'declared_goods_value', 'currency', 'recipient_email', 'recipient_phone'];

    public function index(Request $request)
    {
        [$query, $pageSize] = app(ShipmentFilters::class)->apply($request, ShipmentAccess::visible($request->user()));

        return $query->paginate($pageSize, [
            ...self::FIELDS, 'original_eta_at', 'current_eta_at', 'eta_reason', 'eta_source', 'eta_revised_at',
        ])->withQueryString()->through(fn ($booking) => $booking->only(self::FIELDS) + ShipmentEta::summary($booking));
    }

    public function show(Request $request, string $id)
    {
        $booking = ShipmentAccess::visible($request->user())->findOrFail($id);

        return ['data' => $this->detail($booking, $request->user())];
    }

    public function store(Request $request, HubBookingQuote $quotes, BookingOrderService $orders)
    {
        $actor = $request->user();
        abort_unless($actor->isOperator(), 403);
        $data = $request->validate(['shipper_id' => 'required|uuid', 'carrier_id' => 'nullable|uuid|exists:carriers,id']);
        [$booking, $invoice] = DB::transaction(function () use ($request, $actor, $data, $quotes, $orders) {
            $shipper = User::where('user_type', 'RETAIL_CUSTOMER')->where('status', 'ACTIVE')
                ->whereNotNull('email_verified_at')->whereNull('anonymized_at')->lockForUpdate()->find($data['shipper_id']);
            if (! $shipper) {
                throw ValidationException::withMessages(['shipper_id' => 'Choose a verified, active customer.']);
            }
            [$from, $to, $plan, $cargo, $item] = $quotes->prepare($request->all());
            abort_unless($from->country_code === $actor->operatorProfile->country_code, 403);
            [$booking, $invoice] = $orders->create($shipper, $from, $to, $plan, $cargo + ['carrier_id' => $data['carrier_id'] ?? null], [$item], actor: $actor);
            AuditLogService::record('SHIPMENT_CREATED', 'OpsCargoBooking', $booking->id, null,
                $booking->only(['shipper_id', 'assigned_operator_id', 'carrier_id']), $request, $actor, 'OPERATOR');

            return [$booking, $invoice];
        }, 3);
        WaNotificationService::notifyBookingCreated($booking, $invoice);

        return response()->json(['data' => $this->detail($booking, $actor) + ['invoice_id' => $invoice->id]], 201);
    }

    public function update(Request $request, string $id)
    {
        $actor = $request->user();
        abort_unless($actor->isOperator(), 403);
        $rules = [
            'recipient_email' => 'sometimes|nullable|email|max:255', 'recipient_phone' => 'sometimes|nullable|string|max:50',
            'carrier_id' => 'sometimes|nullable|uuid|exists:carriers,id',
        ];
        if (array_diff(array_keys($request->all()), array_keys($rules)) || ! $request->all()) {
            throw ValidationException::withMessages(['shipment' => 'Supply only recipient_email, recipient_phone or carrier_id.']);
        }
        $data = $request->validate($rules);

        return DB::transaction(function () use ($request, $actor, $id, $data) {
            $booking = ShipmentAccess::visible($actor)->lockForUpdate()->findOrFail($id);
            abort_unless(in_array($booking->cargo_status, ['DRAFT', 'BOOKED'], true), 422, 'Shipment processing has already started.');
            $before = $booking->only(array_keys($data));
            $booking->update($data);
            AuditLogService::record('SHIPMENT_UPDATED', 'OpsCargoBooking', $id, $before, $data, $request, $actor, 'OPERATOR');

            return ['data' => $this->detail($booking, $actor)];
        }, 3);
    }

    private function detail(OpsCargoBooking $booking, User $viewer): array
    {
        $mayViewRejection = $viewer->isRetail() || $viewer->isAdmin() || app(ShipmentPickup::class)->canInspect($booking, $viewer);

        return $booking->only(self::DETAIL) + $booking->departureSummary() + $booking->pickupSummary()
            + ShipmentEta::summary($booking) + [
                'needs_eta_check' => $booking->needsEtaCheck(),
                'customs_documents' => app(CustomsDocumentPrerequisite::class)->status($booking),
                'actual_arrival_at' => $booking->epod?->confirmed_at,
                'carrier_name' => $booking->carrier?->name,
            ] + ($mayViewRejection ? $booking->only('packing_rejection_reason') : []);
    }

    public function cancel(Request $request, string $id, BookingCancellation $cancellation)
    {
        $owner = $request->user();
        abort_unless($owner->isRetail(), 403);
        if ($error = $cancellation->cancel($owner, $id)) {
            abort(422, $error);
        }

        return ['data' => ['id' => $id, 'cargo_status' => 'CANCELLED']];
    }
}
