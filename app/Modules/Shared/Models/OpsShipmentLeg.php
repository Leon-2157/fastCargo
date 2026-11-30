<?php

namespace App\Modules\Shared\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OpsShipmentLeg extends Model
{
    use HasUuids;

    public const TYPE_FIRST_MILE = 'FIRST_MILE';

    public const TYPE_FEEDER = 'FEEDER';

    public const TYPE_DOMESTIC_LINEHAUL = 'DOMESTIC_LINEHAUL';

    public const TYPE_INTERNATIONAL_LINEHAUL = 'INTERNATIONAL_LINEHAUL';

    public const TYPE_LAST_MILE = 'LAST_MILE';

    public const LOCAL_DELIVERY_TYPES = [self::TYPE_FIRST_MILE, self::TYPE_LAST_MILE];

    public const MODE_TRUCK = 'TRUCK';

    public const MODE_SEA = 'SEA';

    public const MODE_AIR = 'AIR';

    public const STATUS_PENDING = 'PENDING';

    public const STATUS_ASSIGNED = 'ASSIGNED';

    public const STATUS_IN_TRANSIT = 'IN_TRANSIT';

    public const STATUS_ARRIVED_HUB = 'ARRIVED_HUB';

    public const STATUS_HANDED_OVER = 'HANDED_OVER';

    public const STATUS_COMPLETED = 'COMPLETED';

    public const STATUS_FAILED = 'FAILED';

    public const STATUS_CANCELLED = 'CANCELLED';

    protected $table = 'ops_shipment_legs';

    protected $fillable = [
        'cargo_booking_id',
        'sequence_order',
        'leg_type',
        'from_hub_id',
        'to_hub_id',
        'transport_mode',
        'distance_km',
        'manifest_id',
        'estimated_duration_seconds',
        'assigned_operator_id',
        'leg_fee_idr',
        'customs_type',
        'customs_cleared_at',
        'customs_status',
        'customs_reference',
        'customs_notes',
        'sla_paused_at',
        'status',
        'original_expected_departure_at',
        'expected_departure_at',
        'scheduled_arrival_at',
        'departed_at',
        'telemetry_started_at',
        'telemetry_duration_ms',
        'arrived_at',
        'arrived_at_hub_at',
        'handed_over_at',
        'sla_due_at',
        'sla_status',
        'sla_escalated_at',
    ];

    protected function casts(): array
    {
        return [
            'distance_km' => 'decimal:2',
            'sequence_order' => 'integer',
            'leg_fee_idr' => 'decimal:2',
            'customs_cleared_at' => 'datetime',
            'sla_paused_at' => 'datetime',
            'original_expected_departure_at' => 'datetime',
            'expected_departure_at' => 'datetime',
            'scheduled_arrival_at' => 'datetime',
            'departed_at' => 'datetime',
            'telemetry_started_at' => 'datetime',
            'telemetry_duration_ms' => 'integer',
            'arrived_at' => 'datetime',
            'arrived_at_hub_at' => 'datetime',
            'handed_over_at' => 'datetime',
            'sla_due_at' => 'datetime',
            'sla_escalated_at' => 'datetime',
        ];
    }

    public function cargoBooking(): BelongsTo
    {
        return $this->belongsTo(OpsCargoBooking::class, 'cargo_booking_id');
    }

    public function fromHub(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'from_hub_id');
    }

    public function toHub(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'to_hub_id');
    }

    public function manifest(): BelongsTo
    {
        return $this->belongsTo(OpsManifest::class, 'manifest_id');
    }

    public function assignedOperator(): BelongsTo
    {
        return $this->belongsTo(OpsOperatorProfile::class, 'assigned_operator_id');
    }

    public function legPayout(): HasOne
    {
        return $this->hasOne(AdmLegPayout::class, 'shipment_leg_id');
    }

    public function isLocalDeliveryStep(): bool
    {
        return in_array($this->leg_type, self::LOCAL_DELIVERY_TYPES, true);
    }

    public function scopeForOperatorCountry(Builder $query, ?OpsOperatorProfile $profile): Builder
    {
        $countryCode = strtoupper(trim((string) ($profile?->country_code ?? '')));
        if ($countryCode === '') {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($countryCode, $profile): void {
            if ($profile?->id) {
                $q->orWhere('assigned_operator_id', $profile->id);
            }
            $q->orWhereHas('fromHub', fn (Builder $hq) => $hq->where('country_code', $countryCode))
                ->orWhereHas('toHub', fn (Builder $hq) => $hq->where('country_code', $countryCode));
        });
    }

    public function scopeForHubStation(Builder $query, ?OpsOperatorProfile $profile): Builder
    {
        return $this->scopeForOperatorCountry($query, $profile);
    }
}
