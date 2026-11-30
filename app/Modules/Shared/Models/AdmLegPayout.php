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
        'incident_id',
        'operator_profile_id',
        'payout_amount_idr',
        'weight_ratio',
        'settled_at',
        'disbursement_reference',
        'disbursed_at',
        'disbursement_notes',
        'disbursed_by',
    ];

    protected function casts(): array
    {
        return [
            'payout_amount_idr' => 'decimal:2',
            'weight_ratio' => 'decimal:6',
            'settled_at' => 'datetime',
            'disbursed_at' => 'datetime',
        ];
    }

    public function payoutState(?AdmEscrowLedger $escrow = null): string
    {
        if ($this->disbursed_at) {
            return 'DISBURSED';
        }

        if ($this->incident_id !== null) {
            return $this->settled_at && $this->operator_profile_id ? 'READY' : 'HELD';
        }

        $escrow ??= $this->cargoBooking?->escrowLedger;

        return $this->settled_at && $this->operator_profile_id && in_array($escrow?->escrow_status, [
            AdmEscrowLedger::STATUS_FULLY_SETTLED,
            AdmEscrowLedger::STATUS_PARTIAL_REFUNDED,
        ], true) ? 'READY' : 'HELD';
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
