<?php

namespace App\Modules\Shared\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OpsIncidentEscalation extends Model
{
    use HasUuids;

    protected $table = 'ops_incident_escalations';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'id',
        'incident_ticket_no',
        'cargo_booking_id',
        'reporter_operator_id',
        'reported_by_role',
        'claim_category',
        'claim_description',
        'incident_type',
        'severity',
        'handling_status',
        'detected_at',
        'resolved_at',
        'requested_amount',
        'bap_document_path',
        'approval_status',
        'admin_notes',
        'sla_response_minutes',
    ];

    protected $casts = [
        'detected_at' => 'datetime',
        'resolved_at' => 'datetime',
        'requested_amount' => 'decimal:2',
        'sla_response_minutes' => 'integer',
    ];

    const STATUS_PENDING_REVIEW = 'PENDING_REVIEW';

    const PENDING_STATUSES = ['PENDING', self::STATUS_PENDING_REVIEW];

    const STATUS_APPROVED_BY_ADMIN = 'APPROVED_BY_ADMIN';

    const STATUS_APPROVED_REFUND = 'APPROVED_REFUND';

    const STATUS_APPROVED_PARTIAL_DEMURRAGE = 'APPROVED_PARTIAL_DEMURRAGE';

    const STATUS_REJECTED = 'REJECTED';

    public const OPERATOR_TYPES = ['FIELD_COST', 'DAMAGE_CLAIM', 'SLA_BREACH', 'WEATHER_HOLD', 'WEATHER_DELAY', 'CUSTOMS_HOLD',
        'PORT_CONGESTION', 'DAMAGED', 'MISROUTED', 'DOCUMENTATION_ISSUE', 'SCHEDULE_CHANGE'];

    protected $attributes = ['handling_status' => 'OPEN'];

    public function isPending(): bool
    {
        return in_array($this->approval_status, self::PENDING_STATUSES, true);
    }

    public function isApprovedDecision(): bool
    {
        return in_array($this->approval_status, [
            self::STATUS_APPROVED_BY_ADMIN,
            self::STATUS_APPROVED_REFUND,
            self::STATUS_APPROVED_PARTIAL_DEMURRAGE,
        ], true);
    }

    public function isFinanciallyResolved(): bool
    {
        return in_array($this->approval_status, [
            self::STATUS_APPROVED_REFUND,
            self::STATUS_APPROVED_PARTIAL_DEMURRAGE,
        ], true);
    }

    public function cargoBooking(): BelongsTo
    {
        return $this->belongsTo(OpsCargoBooking::class, 'cargo_booking_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(OpsOperatorProfile::class, 'reporter_operator_id');
    }
}
