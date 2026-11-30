<?php

namespace App\Modules\Operator\Services;

use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IncidentHandlingService
{
    public function advance(Request $request, User $operator, string $id): OpsIncidentEscalation
    {
        $data = $request->validate(['handling_status' => 'required|in:INVESTIGATING,RESOLVED']);

        return DB::transaction(function () use ($request, $operator, $id, $data) {
            $incident = OpsIncidentEscalation::whereHas('cargoBooking', fn ($booking) => $booking->forOperatorCountry($operator->operatorProfile))
                ->lockForUpdate()->findOrFail($id);
            $expected = ['OPEN' => 'INVESTIGATING', 'INVESTIGATING' => 'RESOLVED'][$incident->handling_status] ?? null;
            if ($data['handling_status'] !== $expected) {
                throw ValidationException::withMessages(['handling_status' => 'Advance an open incident to investigation before resolving it.']);
            }

            $before = $incident->only(['handling_status', 'resolved_at']);
            $incident->update(['handling_status' => $expected, 'resolved_at' => $expected === 'RESOLVED' ? now() : null]);
            AuditLogService::record('INCIDENT_HANDLING_UPDATED', 'OpsIncidentEscalation', $incident->id, $before,
                $incident->only(['handling_status', 'resolved_at']), $request, $operator, 'OPERATOR');

            return $incident;
        }, 3);
    }
}
