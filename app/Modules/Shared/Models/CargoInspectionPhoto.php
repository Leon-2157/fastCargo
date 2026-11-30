<?php

namespace App\Modules\Shared\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CargoInspectionPhoto extends Model
{
    use HasUuids;

    public const STAGE_RECEIVE_HUB = 'RECEIVE_HUB';

    public const STAGE_INCIDENT = 'INCIDENT';

    public const STAGE_EPOD = 'EPOD';

    protected $table = 'cargo_inspection_photos';

    protected $fillable = [
        'cargo_booking_id',
        'shipment_leg_id',
        'uploaded_by',
        'stage',
        'storage_path',
        'mime_type',
        'size_bytes',
        'caption',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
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

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
