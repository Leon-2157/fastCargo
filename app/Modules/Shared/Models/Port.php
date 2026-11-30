<?php

namespace App\Modules\Shared\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Port extends Model
{
    protected $table = 'ports';

    // Port IDs use IATA/UN LOCODE strings rather than auto-increment integers.
    public $incrementing = false;

    protected $keyType = 'string';

    const TIER_GATEWAY = 'GATEWAY';

    const TIER_PROVINCIAL_HUB = 'PROVINCIAL_HUB';

    const TIER_LOCAL_HUB = 'LOCAL_HUB';

    const APPROVAL_APPROVED = 'APPROVED';

    const APPROVAL_PENDING = 'PENDING';

    const APPROVAL_REJECTED = 'REJECTED';

    protected $fillable = [
        'id',
        'name',
        'city',
        'country_code',
        'port_type',
        'hub_tier',
        'parent_hub_id',
        'parent_sea_gateway_id',
        'parent_air_gateway_id',
        'parent_land_gateway_id',
        'latitude',
        'longitude',
        'service_radius_km',
        'approval_status',
        'is_active',
        'proposed_by_user_id',
        'approved_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'service_radius_km' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function parentHub(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'parent_hub_id');
    }

    public function deactivationBlockReason(): ?string
    {
        $activeShipmentExists = OpsCargoBooking::query()
            ->whereNotIn('cargo_status', ['DELIVERED', 'CANCELLED', 'FAILED'])
            ->where(fn (Builder $query) => $query
                ->where('origin_hub_id', $this->id)
                ->orWhere('destination_hub_id', $this->id)
                ->orWhereHas('shipmentLegs', fn (Builder $leg) => $leg
                    ->whereNotIn('status', ['COMPLETED', 'HANDED_OVER', 'CANCELLED', 'FAILED'])
                    ->where(fn (Builder $endpoint) => $endpoint->where('from_hub_id', $this->id)->orWhere('to_hub_id', $this->id))))
            ->exists();
        if ($activeShipmentExists) {
            return 'Move or complete active shipments before deactivating this hub.';
        }

        $openManifestExists = OpsManifest::whereIn('status', [...OpsManifest::LOADING_STATUSES, OpsManifest::STATUS_LOCKED_SEALED, OpsManifest::STATUS_SAILING])
            ->where(fn (Builder $query) => $query->where('origin_port_id', $this->id)->orWhere('destination_port_id', $this->id))
            ->exists();
        if ($openManifestExists) {
            return 'Close or move open manifests before deactivating this hub.';
        }

        if ($this->hub_tier === self::TIER_GATEWAY
            && self::activeApproved()->where('country_code', $this->country_code)
                ->where('hub_tier', self::TIER_GATEWAY)->where('port_type', $this->port_type)
                ->whereKeyNot($this->id)->doesntExist()) {
            return 'Keep at least one active gateway for this transport mode in the country.';
        }

        return null;
    }

    public function childHubs(): HasMany
    {
        return $this->hasMany(Port::class, 'parent_hub_id');
    }

    public function seaGateway(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'parent_sea_gateway_id');
    }

    public function airGateway(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'parent_air_gateway_id');
    }

    public function landGateway(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'parent_land_gateway_id');
    }

    public function proposedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by_user_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    public function originRoutes(): HasMany
    {
        return $this->hasMany(Route::class, 'origin_port_id');
    }

    public function destinationRoutes(): HasMany
    {
        return $this->hasMany(Route::class, 'destination_port_id');
    }

    public function operatorProfiles(): HasMany
    {
        return $this->hasMany(OpsOperatorProfile::class, 'assigned_hub_id');
    }

    public function scopeActiveApproved(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where('approval_status', self::APPROVAL_APPROVED);
    }

    // Restrict selectable hubs to active approved ports covered by an active Country Operator.
    public function scopeWithActiveOperator(Builder $query): Builder
    {
        return $query->serviceable();
    }

    // Hubs stay serviceable even when the Country Operator is off-duty so bookings queue for the next shift.
    public function scopeServiceable(Builder $query): Builder
    {
        return $query->activeApproved()
            ->whereExists(function ($sub): void {
                $sub->select(DB::raw(1))
                    ->from('ops_operator_profiles as on_op')
                    ->join('users as on_u', 'on_u.id', '=', 'on_op.user_id')
                    ->whereColumn('on_op.country_code', 'ports.country_code')
                    ->where('on_u.status', 'ACTIVE');
            });
    }

    public function hasOperationalReferences(): bool
    {
        return $this->originRoutes()->exists()
            || $this->destinationRoutes()->exists()
            || $this->operatorProfiles()->exists()
            || $this->childHubs()->exists()
            || OpsManifest::where('origin_port_id', $this->id)->orWhere('destination_port_id', $this->id)->exists();
    }
}
