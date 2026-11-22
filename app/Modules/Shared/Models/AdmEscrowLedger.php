<?php

namespace App\Modules\Shared\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
        ];
    }

    // Avoid hardcoded escrow status strings across modules.
    const STATUS_HELD_IN_ESCROW = 'HELD_IN_ESCROW';

    const STATUS_PARTIALLY_RELEASED = 'PARTIALLY_RELEASED';

    const STATUS_FULLY_SETTLED = 'FULLY_SETTLED';

    const STATUS_DISPUTE_FROZEN = 'DISPUTE_FROZEN';

    const STATUS_REFUNDED = 'REFUNDED';

    const STATUS_PARTIAL_REFUNDED = 'PARTIAL_REFUNDED';

    public function isFrozenOrRefunded(): bool
    {
        return in_array($this->escrow_status, [
            self::STATUS_DISPUTE_FROZEN,
            self::STATUS_REFUNDED,
            self::STATUS_PARTIAL_REFUNDED,
            'PARTIALLY_REFUNDED',
        ], true);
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
