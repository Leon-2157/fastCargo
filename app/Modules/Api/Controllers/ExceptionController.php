<?php

namespace App\Modules\Api\Controllers;

use App\Modules\Admin\Services\IncidentDecisionService;
use App\Modules\Api\ShipmentAccess;
use App\Modules\Operator\Services\IncidentHandlingService;
use App\Modules\Operator\Services\ShipmentIncidentService;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ExceptionController
{
    private const FIELDS = ['id', 'incident_ticket_no', 'incident_type', 'approval_status', 'created_at', 'severity', 'handling_status', 'detected_at', 'resolved_at'];

    public function index(Request $request, string $id)
    {
        $actor = $request->user();
        $booking = ShipmentAccess::visible($actor)->findOrFail($id);
        $incidents = OpsIncidentEscalation::where('cargo_booking_id', $booking->id)
            ->when($actor->isRetail(), fn ($q) => $q->where('reported_by_role', 'CUSTOMER'));

        return ['data' => $incidents->latest()->orderByDesc('id')->get(self::FIELDS)->map($this->serialize(...))];
    }

    public function store(Request $request, string $id, ShipmentIncidentService $service)
    {
        abort_unless($request->user()->isOperator(), 403);
        $request->merge(['cargo_booking_id' => $id]);
        $incident = $service->file($request, $request->user());

        return response()->json(['data' => $this->serialize($incident)], 201);
    }

    public function update(Request $request, string $id, IncidentDecisionService $service)
    {
        if ($request->has('handling_status')) {
            abort_unless($request->user()->isOperator(), 403);
            if ($request->has('approval_status')) {
                throw ValidationException::withMessages(['approval_status' => 'Submit adjudication and handling as separate requests.']);
            }
            $incident = app(IncidentHandlingService::class)->advance($request, $request->user(), $id);

            return ['data' => $this->serialize($incident)];
        }
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate(['approval_status' => 'required|in:APPROVED_BY_ADMIN,REJECTED']);
        $incident = $service->applyDecision($request, $request->user(), $id, $data['approval_status']);

        return ['data' => $this->serialize($incident)];
    }

    private function serialize(OpsIncidentEscalation $incident): array
    {
        return array_replace($incident->only(self::FIELDS), ['detected_at' => $incident->detected_at ?? $incident->created_at]);
    }
}
