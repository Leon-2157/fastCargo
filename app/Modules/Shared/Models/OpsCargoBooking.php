<?php

namespace App\Modules\Shared\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OpsCargoBooking extends Model
{
    use HasUuids;

    protected $table = 'ops_cargo_bookings';

    protected $fillable = [
        'tracking_number',
        'shipper_id',
        'route_id',
        'hs_code',
        'booking_type',
        'service_tier',
        'origin_address',
        'origin_lat',
        'origin_lng',
        'origin_hub_id',
        'destination_address',
        'destination_lat',
        'destination_lng',
        'destination_hub_id',
        'cargo_type',
        'recipient_email',
        'recipient_phone',
        'total_weight_kg',
        'total_volume_cbm',
        'total_distance_km',
        'declared_goods_value',
        'currency',
        'cargo_status',
        'customs_channel',
        'assigned_operator_id',
        'pre_alert_sent_at',
    ];

    protected function casts(): array
    {
        return [
            'total_distance_km' => 'decimal:2',
            'delivery_slot_confirmed_at' => 'datetime',
            'delivery_preference_sent_at' => 'datetime',
            'total_weight_kg' => 'decimal:2',
            'total_volume_cbm' => 'decimal:2',
            'declared_goods_value' => 'decimal:2',
            'origin_lat' => 'decimal:7',
            'origin_lng' => 'decimal:7',
            'destination_lat' => 'decimal:7',
            'destination_lng' => 'decimal:7',
            'pre_alert_sent_at' => 'datetime',
        ];
    }

    // Avoid hardcoded status strings across modules.
    const SERVICE_TIER_EXPRESS = 'EXPRESS';

    const SERVICE_TIER_REGULAR = 'REGULAR';

    const STATUS_DRAFT = 'DRAFT';

    const STATUS_BOOKED = 'BOOKED';

    const STATUS_GATE_IN = 'GATE_IN';

    const STATUS_IN_TRANSIT = 'IN_TRANSIT';

    const STATUS_SAILING = 'SAILING';

    const STATUS_DELIVERED = 'DELIVERED';

    const STATUS_CANCELLED = 'CANCELLED';

    const STATUS_WEATHER_HOLD = 'WEATHER_HOLD';

    const STATUS_CLAIM_HOLD = 'CLAIM_HOLD';

    const STATUS_FAILED = 'FAILED';

    public function isExecutionHalted(): bool
    {
        return in_array($this->cargo_status, [
            self::STATUS_FAILED,
            self::STATUS_CANCELLED,
            self::STATUS_DELIVERED,
            self::STATUS_WEATHER_HOLD,
            self::STATUS_CLAIM_HOLD,
        ], true);
    }

    public function shipper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shipper_id');
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    public function originHub(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'origin_hub_id');
    }

    public function destinationHub(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'destination_hub_id');
    }

    public function shipmentLegs(): HasMany
    {
        return $this->hasMany(OpsShipmentLeg::class, 'cargo_booking_id')->orderBy('sequence_order');
    }

    public function legPayouts(): HasMany
    {
        return $this->hasMany(AdmLegPayout::class, 'cargo_booking_id');
    }

    public function assignedOperator(): BelongsTo
    {
        return $this->belongsTo(OpsOperatorProfile::class, 'assigned_operator_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OpsCargoItem::class, 'cargo_booking_id');
    }

    public function trackingEvents(): HasMany
    {
        return $this->hasMany(OpsTrackingEvent::class, 'cargo_booking_id')->orderBy('event_timestamp');
    }

    public function epod(): HasOne
    {
        return $this->hasOne(OpsEpod::class, 'cargo_booking_id');
    }

    public function customerClaims(): HasMany
    {
        return $this->hasMany(OpsIncidentEscalation::class, 'cargo_booking_id')->where('reported_by_role', 'CUSTOMER');
    }

    public function canFileCustomerClaim(): bool
    {
        if ($this->cargo_status === self::STATUS_DELIVERED) {
            $deliveredAt = $this->epod?->confirmed_at ?? $this->epod?->created_at;
            if (! $deliveredAt || $deliveredAt->lt(now()->subDays(7)) || $deliveredAt->isFuture()) {
                return false;
            }
        } elseif (! in_array($this->cargo_status, ['BREACHED', 'CUSTOMS_HOLD', self::STATUS_IN_TRANSIT], true)
            && ($this->isExecutionHalted() || ! $this->shipmentLegs()->where('sla_status', 'BREACHED')->exists())) {
            return false;
        }

        $statuses = ['PENDING', OpsIncidentEscalation::STATUS_PENDING_REVIEW];

        return $this->relationLoaded('customerClaims')
            ? $this->customerClaims->whereIn('approval_status', $statuses)->isEmpty()
            : ! $this->customerClaims()->whereIn('approval_status', $statuses)->exists();
    }

    public function rating(): HasOne
    {
        return $this->hasOne(ShipmentRating::class, 'cargo_booking_id');
    }

    public function customsDocuments(): HasMany
    {
        return $this->hasMany(BookingCustomsDocument::class, 'cargo_booking_id')->latest();
    }

    public function inspectionPhotos(): HasMany
    {
        return $this->hasMany(CargoInspectionPhoto::class, 'cargo_booking_id')->latest();
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(AdmInvoice::class, 'cargo_booking_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(AdmInvoice::class, 'cargo_booking_id');
    }

    public function escrowLedger(): HasOne
    {
        return $this->hasOne(AdmEscrowLedger::class, 'cargo_booking_id');
    }

    public function revenueSplit(): HasOne
    {
        return $this->hasOne(AdmRevenueSplit::class, 'cargo_booking_id');
    }

    public function manifestItems(): HasMany
    {
        return $this->hasMany(OpsManifestItem::class, 'cargo_booking_id');
    }

    public function manifests(): BelongsToMany
    {
        return $this->belongsToMany(
            OpsManifest::class,
            'ops_manifest_items',
            'cargo_booking_id',
            'manifest_id'
        )->withPivot(['container_serial_number', 'container_type', 'seal_number'])
            ->withTimestamps();
    }

    public function scopeForOperatorHub(Builder $query, ?OpsOperatorProfile $profile): Builder
    {
        $hubId = $profile?->assigned_hub_id;
        $profileId = $profile?->id;

        return $query->where(function (Builder $scoped) use ($hubId, $profileId): void {
            if ($profileId) {
                $scoped->orWhere('assigned_operator_id', $profileId)
                    ->orWhereHas('shipmentLegs', fn (Builder $lq) => $lq->where('assigned_operator_id', $profileId));
            }
            if ($hubId) {
                $scoped->orWhere('origin_hub_id', $hubId)
                    ->orWhere('destination_hub_id', $hubId)
                    ->orWhereHas('route', function (Builder $routeQuery) use ($hubId): void {
                        $routeQuery->where('origin_port_id', $hubId)
                            ->orWhere('destination_port_id', $hubId);
                    })
                    ->orWhereHas('shipmentLegs', function (Builder $legQuery) use ($hubId): void {
                        $legQuery->where('from_hub_id', $hubId)
                            ->orWhere('to_hub_id', $hubId);
                    });
            }
            if (! $profileId && ! $hubId) {
                $scoped->whereRaw('1 = 0');
            }
        });
    }

    public function scopePaidSettled(Builder $query): Builder
    {
        return $query->whereHas(
            'invoices',
            fn (Builder $invoiceQuery): Builder => $invoiceQuery->where('payment_status', AdmInvoice::STATUS_PAID_SETTLED)
        );
    }

    public function scopeForOperatorCountry(Builder $query, ?OpsOperatorProfile $profile): Builder
    {
        $countryCode = $profile?->country_code;
        if (! $countryCode) {
            return $query->whereRaw('1 = 0');
        }

        $cc = strtoupper($countryCode);

        return $query->where(function (Builder $scoped) use ($cc, $profile): void {
            $scoped->orWhere('assigned_operator_id', $profile->id)
                ->orWhereHas('originHub', fn (Builder $p) => $p->where('country_code', $cc))
                ->orWhereHas('destinationHub', fn (Builder $p) => $p->where('country_code', $cc))
                ->orWhereHas('route.originPort', fn (Builder $p) => $p->where('country_code', $cc))
                ->orWhereHas('route.destinationPort', fn (Builder $p) => $p->where('country_code', $cc))
                ->orWhereHas('shipmentLegs.fromHub', fn (Builder $p) => $p->where('country_code', $cc))
                ->orWhereHas('shipmentLegs.toHub', fn (Builder $p) => $p->where('country_code', $cc));
        });
    }

    public const INACTIVE = ['DELIVERED', 'CANCELLED', 'FAILED', 'DRAFT'];

    public const HOLDS = ['CUSTOMS_HOLD', 'WEATHER_HOLD', 'CLAIM_HOLD', 'BREACHED'];

    public function scopeOnHold(Builder $query): Builder
    {
        return $query->whereNotIn('cargo_status', self::INACTIVE)
            ->where(fn ($q) => $q->whereIn('cargo_status', self::HOLDS)->orWhereIn('customs_channel', ['RED', 'RED_CHANNEL']));
    }

    public function isRetailLcl(): bool
    {
        return $this->booking_type === 'RETAIL_LCL';
    }
}
