<?php

namespace App\Modules\Shared\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdmLegPayout extends Model
{
    use HasUuids;

    protected $table = 'adm_leg_payouts';

    protected $fillable = [
        'cargo_booking_id',
        'shipment_leg_id',
        'operator_profile_id',
        'payout_amount_idr',
        'weight_ratio',
        'settled_at',
    ];

    protected function casts(): array
    {
        return [
            'payout_amount_idr' => 'decimal:2',
            'weight_ratio' => 'decimal:6',
            'settled_at' => 'datetime',
        ];
    }

    public function cargoBooking(): BelongsTo
    {
        return $this->belongsTo(OpsCargoBooking::class, 'cargo_booking_id');
    }

    public function shipmentLeg(): BelongsTo
    {
        return $this->belongsTo(OpsShipmentLeg::class, 'shipment_leg_id');
    }

    public function operatorProfile(): BelongsTo
    {
        return $this->belongsTo(OpsOperatorProfile::class, 'operator_profile_id');
    }
}
