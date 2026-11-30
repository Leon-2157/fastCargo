<?php

namespace App\Modules\Shared\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OpsFleetTelemetry extends Model
{
    protected $table = 'ops_fleet_telemetry';

    // Telemetry rows are append-only time-series points without updated_at.
    const UPDATED_AT = null;

    protected $fillable = [
        'manifest_id',
        'device_id',
        'latitude',
        'longitude',
        'speed_knots',
        'heading_degrees',
        'recorded_at',
        'measured_at_ms',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'speed_knots' => 'decimal:2',
            'heading_degrees' => 'decimal:2',
            'recorded_at' => 'datetime',
        'measured_at_ms' => 'integer',
        ];
    }

    public function manifest(): BelongsTo
    {
        return $this->belongsTo(OpsManifest::class, 'manifest_id');
    }
}
