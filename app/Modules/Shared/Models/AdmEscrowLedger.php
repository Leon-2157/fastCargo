<?php

namespace App\Modules\Shared\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class AdmEscrowLedger extends Model
{
    use HasUuids;

    protected $table = 'adm_escrow_ledgers';

    protected $fillable = [
        'cargo_booking_id',
        'total_paid_amount',
        'milestone_1_pickup_amount',
        'milestone_1_released_at',
        'milestone_2_sailing_amount',
        'milestone_2_released_at',
        'milestone_3_delivered_amount',
        'milestone_3_released_at',
        'escrow_status',
        'refunded_amount',
        'demurrage_amount',
        'refunded_at',
        'refund_transaction_ref',
        'refund_method',
        'approved_refund_amount',
        'refund_approved_at',
        'refund_transfer_reference',
        'refund_transfer_recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'total_paid_amount' => 'decimal:2',
            'milestone_1_pickup_amount' => 'decimal:2',
            'milestone_1_released_at' => 'datetime',
            'milestone_2_sailing_amount' => 'decimal:2',
            'milestone_2_released_at' => 'datetime',
            'milestone_3_delivered_amount' => 'decimal:2',
            'milestone_3_released_at' => 'datetime',
            'refunded_amount' => 'decimal:2',
            'demurrage_amount' => 'decimal:2',
            'refunded_at' => 'datetime',
            'approved_refund_amount' => 'decimal:2',
            'refund_approved_at' => 'datetime',
        ];
    }

    // Avoid hardcoded escrow status strings across modules.
    const STATUS_HELD_IN_ESCROW = 'HELD_IN_ESCROW';

    const STATUS_PARTIALLY_RELEASED = 'PARTIALLY_RELEASED';

    const STATUS_FULLY_SETTLED = 'FULLY_SETTLED';

    const STATUS_DISPUTE_FROZEN = 'DISPUTE_FROZEN';

    const STATUS_REFUNDED = 'REFUNDED';

    const STATUS_PARTIAL_REFUNDED = 'PARTIAL_REFUNDED';

    public const REFUND_EXTERNAL = 'external';

    public const REFUND_WALLET = 'wallet';

    public function scopeAwaitingRefundTransfer(Builder $query): Builder
    {
        return $query->where('refund_method', self::REFUND_EXTERNAL)->whereNull('refunded_at');
    }

    public function scopeVerifiedRefunds(Builder $query): Builder
    {
        return $query->whereNotNull('refunded_at')->where(fn ($records) => $records
            ->where('refund_method', self::REFUND_WALLET)->orWhereNotNull('refund_transfer_reference'));
    }

    public function refundDisbursementState(): ?string
    {
        if (! $this->isRefunded()) {
            return null;
        }

        return match ($this->refund_method) {
            self::REFUND_WALLET => 'wallet',
            self::REFUND_EXTERNAL => $this->refund_transfer_reference && $this->refunded_at ? 'recorded' : 'pending',
            default => 'legacy',
        };
    }

    public function isFrozenOrRefunded(): bool
    {
        return $this->escrow_status === self::STATUS_DISPUTE_FROZEN || $this->isRefunded();
    }

    public function isRefunded(): bool
    {
        return in_array($this->escrow_status, [
            self::STATUS_REFUNDED,
            self::STATUS_PARTIAL_REFUNDED,
            'PARTIALLY_REFUNDED',
        ], true);
    }

    public function allowsIncidentRefund(OpsIncidentEscalation $incident, OpsCargoBooking $booking): bool
    {
        return $incident->isPending()
            && ! $this->isRefunded()
            && ($this->escrow_status !== self::STATUS_FULLY_SETTLED
                || $incident->reported_by_role === 'CUSTOMER'
                || in_array($booking->cargo_status, [OpsCargoBooking::STATUS_FAILED, OpsCargoBooking::STATUS_CLAIM_HOLD, OpsCargoBooking::STATUS_WEATHER_HOLD], true));
    }

    public function allowsManualMilestone(OpsCargoBooking $booking): bool
    {
        return ! $this->isFrozenOrRefunded() && ! in_array($booking->cargo_status, [
            OpsCargoBooking::STATUS_CANCELLED,
            OpsCargoBooking::STATUS_FAILED,
            OpsCargoBooking::STATUS_WEATHER_HOLD,
            OpsCargoBooking::STATUS_CLAIM_HOLD,
            'CUSTOMS_HOLD',
            'BREACHED',
        ], true);
    }

    public function releasedAmount(): float
    {
        if ($this->isRefunded()) {
            return 0.0;
        }

        return ($this->milestone_1_released_at ? (float) $this->milestone_1_pickup_amount : 0.0)
            + ($this->milestone_2_released_at ? (float) $this->milestone_2_sailing_amount : 0.0)
            + ($this->milestone_3_released_at ? (float) $this->milestone_3_delivered_amount : 0.0);
    }

    public function heldAmount(): float
    {
        if ($this->refundDisbursementState() === 'pending') {
            return 0.0;
        }

        return max(0.0, round((float) $this->total_paid_amount - $this->releasedAmount()
            - (float) $this->refunded_amount - (float) $this->demurrage_amount, 2));
    }

    public static function totalHeldAmount(): float
    {
        return (float) static::query()->whereIn('escrow_status', [
            self::STATUS_HELD_IN_ESCROW,
            self::STATUS_PARTIALLY_RELEASED,
            self::STATUS_DISPUTE_FROZEN,
        ])->sum(DB::raw('GREATEST(0, total_paid_amount
            - IF(milestone_1_released_at IS NULL, 0, milestone_1_pickup_amount)
            - IF(milestone_2_released_at IS NULL, 0, milestone_2_sailing_amount)
            - IF(milestone_3_released_at IS NULL, 0, milestone_3_delivered_amount)
            - COALESCE(refunded_amount, 0) - COALESCE(demurrage_amount, 0))'));
    }

    public function cargoBooking(): BelongsTo
    {
        return $this->belongsTo(OpsCargoBooking::class, 'cargo_booking_id');
    }

    public function legPayouts(): HasMany
    {
        return $this->hasMany(AdmLegPayout::class, 'cargo_booking_id', 'cargo_booking_id');
    }
}
