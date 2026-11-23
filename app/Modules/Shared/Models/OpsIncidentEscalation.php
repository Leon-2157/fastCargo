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
        'requested_amount',
        'bap_document_path',
        'approval_status',
        'admin_notes',
        'sla_response_minutes',
    ];

    protected $casts = [
        'requested_amount' => 'decimal:2',
        'sla_response_minutes' => 'integer',
    ];

    const STATUS_PENDING_REVIEW = 'PENDING_REVIEW';

    const STATUS_APPROVED_BY_ADMIN = 'APPROVED_BY_ADMIN';

    const STATUS_APPROVED_REFUND = 'APPROVED_REFUND';

    const STATUS_APPROVED_PARTIAL_DEMURRAGE = 'APPROVED_PARTIAL_DEMURRAGE';

    const STATUS_REJECTED = 'REJECTED';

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
