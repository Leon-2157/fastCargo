<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Operator\Services\IncidentHandlingService;
use App\Modules\Operator\Services\ShipmentIncidentService;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

class IncidentController extends Controller
{
    private const STATUS_BUCKETS = [
        'pending' => ['PENDING', 'PENDING_REVIEW'],
        'approved' => ['APPROVED_BY_ADMIN', 'APPROVED_REFUND', 'APPROVED_PARTIAL_DEMURRAGE'],
        'rejected' => ['REJECTED'],
    ];

    public function index(Request $request)
    {
        $activeBucket = (string) $request->query('status', 'all');
        $term = trim((string) $request->query('q', ''));
        $query = $this->scopedIncidents()->when($term !== '', function (Builder $rows) use ($term): void {
            $pattern = '%'.addcslashes($term, '\\%_').'%';
            $rows->where(fn (Builder $search) => $search->where('incident_ticket_no', 'like', $pattern)
                ->orWhereHas('cargoBooking', fn (Builder $booking) => $booking->where('tracking_number', 'like', $pattern)));
        });
        $counts = (clone $query)->selectRaw('approval_status, COUNT(*) AS total')->groupBy('approval_status')->pluck('total', 'approval_status');
        $bucketCounts = ['all' => $counts->sum()];
        foreach (self::STATUS_BUCKETS as $bucket => $statuses) {
            $bucketCounts[$bucket] = $counts->only($statuses)->sum();
        }
        $incidents = $query->with(['cargoBooking.route', 'reporter.user'])
            ->when(isset(self::STATUS_BUCKETS[$activeBucket]), fn (Builder $rows) => $rows->whereIn('approval_status', self::STATUS_BUCKETS[$activeBucket]))
            ->latest()->paginate(15)->withQueryString();

        return view('operator.incident_escalations.index', [
            'role' => 'operator',
            'incidents' => $incidents,
            'activeBucket' => $activeBucket,
            'bucketCounts' => $bucketCounts,
            'term' => $term,
        ]);
    }

    public function create(Request $request, ?string $bookingId = null)
    {
        $profile = Auth::guard('operator')->user()?->operatorProfile;
        if ($bookingId === null && $request->filled('booking')) {
            $selected = $request->validate(['booking' => 'required|uuid']);

            return redirect()->route('operator.incidents.create', $selected['booking']);
        }
        if ($bookingId === null) {
            $bookings = OpsCargoBooking::forOperatorCountry($profile)->paidSettled()
                ->whereNotIn('cargo_status', ShipmentIncidentService::TERMINAL_STATUSES)
                ->latest()->get(['id', 'tracking_number']);

            return view('operator.incident_escalations.create', ['role' => 'operator', 'bookings' => $bookings, 'booking' => null]);
        }

        $booking = OpsCargoBooking::forOperatorCountry($profile)->paidSettled()
            ->with(['originHub', 'destinationHub', 'route.originPort', 'route.destinationPort', 'invoices'])
            ->findOrFail($bookingId);
        if (! app(ShipmentIncidentService::class)->canReport($booking)) {
            return redirect()->route('operator.incidents.index')
                ->with('error', __('This shipment is unavailable for incident reporting.'));
        }

        return view('operator.incident_escalations.create', [
            'role' => 'operator',
            'booking' => $booking,
        ]);
    }

    public function store(Request $request)
    {
        $incident = app(ShipmentIncidentService::class)->file($request, Auth::guard('operator')->user());

        return redirect()->route('operator.incidents.index')
            ->with('success', __('Incident ticket :ticket filed and escalated to Admin Governance.', ['ticket' => $incident->incident_ticket_no]));
    }

    public function advance(Request $request, string $id, IncidentHandlingService $handling)
    {
        $handling->advance($request, $request->user('operator'), $id);

        return back();
    }

    public function show(string $id)
    {
        $incident = $this->scopedIncidents()
            ->with(['cargoBooking.route.originPort', 'cargoBooking.route.destinationPort', 'cargoBooking.inspectionPhotos',
                'cargoBooking.trackingEvents' => fn ($query) => $query->latestTimeline()->with(['actor:id,name', 'operator.user:id,name'])->take(8), 'reporter.user'])
            ->findOrFail($id);

        return view('operator.incident_escalations.show', [
            'role' => 'operator',
            'incident' => $incident,
        ]);
    }

    private function scopedIncidents(): Builder
    {
        $profile = Auth::guard('operator')->user()?->operatorProfile;
        abort_unless($profile, 403);

        return OpsIncidentEscalation::where(fn (Builder $query) => $query
            ->where('reporter_operator_id', $profile->id)
            ->orWhereHas('cargoBooking', fn (Builder $booking) => $booking->forOperatorCountry($profile)));
    }
}
