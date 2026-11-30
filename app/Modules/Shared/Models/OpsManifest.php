<?php

namespace App\Modules\Shared\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OpsManifest extends Model
{
    use HasUuids;

    protected $table = 'ops_manifests';

    protected $fillable = [
        'manifest_number',
        'origin_port_id',
        'destination_port_id',
        'vessel_or_vehicle_name',
        'voyage_number',
        'departure_eta',
        'arrival_eta',
        'status',
        'max_weight_kg',
        'max_volume_cbm',
        'segregation_type',
        'transport_mode',
        'cut_off_at',
        'scheduled_etd',
        'scheduled_eta',
        'iso_container_number',
        'origin_seal_number',
        'arrival_seal_number',
        'seal_status',
    ];

    protected function casts(): array
    {
        return [
            'departure_eta' => 'datetime',
            'arrival_eta' => 'datetime',
            'cut_off_at' => 'datetime',
            'scheduled_etd' => 'datetime',
            'scheduled_eta' => 'datetime',
            'max_weight_kg' => 'decimal:2',
            'max_volume_cbm' => 'decimal:2',
        ];
    }

    // Avoid hardcoded manifest status strings across modules.
    const STATUS_PREPARING = 'PREPARING';

    public const LOADING_STATUSES = [self::STATUS_PREPARING, 'OPEN', 'SCHEDULED'];

    const STATUS_LOCKED_SEALED = 'LOCKED_SEALED';

    const STATUS_SAILING = 'SAILING';

    const STATUS_ARRIVED = 'ARRIVED';

    const STATUS_UNLOADED = 'UNLOADED';

    public function plannedDeparture(): ?CarbonInterface
    {
        return $this->scheduled_etd ?? $this->departure_eta;
    }

    public function plannedArrival(): ?CarbonInterface
    {
        return $this->scheduled_eta ?? $this->arrival_eta;
    }

    public function originPort(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'origin_port_id');
    }

    public function destinationPort(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'destination_port_id');
    }

    public function manifestItems(): HasMany
    {
        return $this->hasMany(OpsManifestItem::class, 'manifest_id');
    }

    public function items(): HasMany
    {
        return $this->manifestItems();
    }

    public function shipmentLegs(): HasMany
    {
        return $this->hasMany(OpsShipmentLeg::class, 'manifest_id');
    }

    public function scopeForOperatorHub(Builder $query, ?OpsOperatorProfile $profile): Builder
    {
        return $this->scopeForOperatorCountry($query, $profile);
    }

    public function scopeForOperatorCountry(Builder $query, ?OpsOperatorProfile $profile): Builder
    {
        $countryCode = $profile?->country_code;
        if (! $countryCode) {
            return $query->whereRaw('1 = 0');
        }

        $cc = strtoupper($countryCode);

        return $query->where(function (Builder $scoped) use ($cc): void {
            $scoped->whereHas('originPort', fn (Builder $p) => $p->where('country_code', $cc))
                ->orWhereHas('destinationPort', fn (Builder $p) => $p->where('country_code', $cc));
        });
    }

    public function fleetTelemetries(): HasMany
    {
        return $this->hasMany(OpsFleetTelemetry::class, 'manifest_id');
    }
}
