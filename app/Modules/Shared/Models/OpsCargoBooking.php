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
        'carrier_id',
        'original_eta_at',
        'current_eta_at',
        'eta_reason',
        'eta_source',
        'eta_revised_at',
        'last_known_eta_at',
        'delay_notification_sent',
        'route_id',
        'hs_code',
        'booking_type',
        'service_tier',
        'origin_address',
        'pickup_instructions',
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
        'pickup_cycle',
        'ready_for_pickup_at',
        'actual_pickup_at',
        'packing_rejection_reason',
        'customs_channel',
        'assigned_operator_id',
        'pre_alert_sent_at',
    ];

    protected function casts(): array
    {
        return [
            'pickup_cycle' => 'integer',
            'ready_for_pickup_at' => 'immutable_datetime',
            'actual_pickup_at' => 'immutable_datetime',
            'original_eta_at' => 'immutable_datetime',
            'current_eta_at' => 'immutable_datetime',
            'eta_revised_at' => 'immutable_datetime',
            'last_known_eta_at' => 'immutable_datetime',
            'delay_notification_sent' => 'boolean',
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

    const STATUS_PICKED_UP = 'PICKED_UP';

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

    public function carrier(): BelongsTo
    {
        return $this->belongsTo(Carrier::class);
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

    public function departureSummary(): array
    {
        $leg = $this->shipmentLegs->first(fn (OpsShipmentLeg $leg) => ! $leg->isLocalDeliveryStep());
        $manifest = $leg?->expected_departure_at ? null : $leg?->manifest;
        $legacyDeparture = $manifest?->plannedDeparture();

        return [
            'local_only' => ! $leg && $this->origin_hub_id !== null && $this->origin_hub_id === $this->destination_hub_id,
            'original_expected_departure_at' => $leg?->original_expected_departure_at,
            'expected_departure_at' => $leg?->expected_departure_at ?? $legacyDeparture,
            'departure_schedule_source' => $leg?->expected_departure_at ? 'manifest' : ($legacyDeparture ? 'legacy_manifest' : null),
            'scheduled_linehaul_arrival_at' => $leg?->scheduled_arrival_at ?? $manifest?->plannedArrival(),
            'actual_departure_at' => $leg?->departed_at,
        ];
    }

    public function pickupSummary(): array
    {
        $firstMile = $this->shipmentLegs->firstWhere('leg_type', OpsShipmentLeg::TYPE_FIRST_MILE);

        return [
            'pickup_cycle' => (int) $this->pickup_cycle,
            'pickup_status' => $this->pickupState(),
            'ready_for_pickup_at' => $this->ready_for_pickup_at,
            'actual_pickup_at' => $this->actual_pickup_at,
            'pickup_dispatched_at' => $firstMile?->departed_at,
        ];
    }

    public const PICKUP_PREPARATION_STATUSES = [self::STATUS_BOOKED, self::STATUS_GATE_IN];

    public function pickupState(): ?string
    {
        if ($this->actual_pickup_at) {
            return self::STATUS_PICKED_UP;
        }
        if (! in_array($this->cargo_status, self::PICKUP_PREPARATION_STATUSES, true) || $this->hasPickupOrLegacyProgress()) {
            return null;
        }

        return $this->ready_for_pickup_at ? 'READY_FOR_PICKUP' : 'IN_PREPARATION';
    }

    public function hasPickupOrLegacyProgress(): bool
    {
        if ($this->actual_pickup_at) {
            return true;
        }

        if ((int) $this->pickup_cycle !== 0) {
            return false;
        }
        if (in_array($this->cargo_status, [self::STATUS_IN_TRANSIT, self::STATUS_SAILING, 'OUT_FOR_DELIVERY'], true)) {
            return true;
        }

        return $this->shipmentLegs->contains(
            fn (OpsShipmentLeg $leg): bool => $leg->departed_at !== null || in_array($leg->status, [
                OpsShipmentLeg::STATUS_IN_TRANSIT,
                OpsShipmentLeg::STATUS_ARRIVED_HUB,
                OpsShipmentLeg::STATUS_HANDED_OVER,
                OpsShipmentLeg::STATUS_COMPLETED,
            ], true)
        );
    }

    public function shipmentLegs(): HasMany
    {
        return $this->hasMany(OpsShipmentLeg::class, 'cargo_booking_id')->orderBy('sequence_order')->orderBy('id');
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
        return $this->hasMany(OpsTrackingEvent::class, 'cargo_booking_id')->latestTimeline();
    }

    public function positionEvents(): HasMany
    {
        return $this->trackingEvents()->positionEvidence();
    }

    public function physicalHubEvents(): HasMany
    {
        return $this->positionEvents()
            ->where('location_source', 'hub')
            ->where('source', 'operator')
            ->whereNotNull('location_hub_id')
            ->whereIn('event_type', ['leg_arrived', 'leg_handed_over', 'leg_dispatched', 'manifest_sealed', 'manifest_seal_mismatch']);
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
        if (in_array($this->cargo_status, [self::STATUS_DRAFT, self::STATUS_CANCELLED], true)) {
            return false;
        }

        $hasRefundedEscrow = $this->relationLoaded('escrowLedger')
            ? ($this->escrowLedger?->isRefunded() ?? false)
            : $this->escrowLedger()->whereIn('escrow_status', [
                AdmEscrowLedger::STATUS_REFUNDED,
                AdmEscrowLedger::STATUS_PARTIAL_REFUNDED,
                'PARTIALLY_REFUNDED',
            ])->exists();

        $hasRefundedInvoice = $this->relationLoaded('invoices')
            ? $this->invoices->contains(fn (AdmInvoice $inv): bool => $inv->isRefundedOrPartial())
            : $this->invoices()->whereIn('payment_status', [
                AdmInvoice::STATUS_REFUNDED,
                AdmInvoice::STATUS_PARTIALLY_REFUNDED,
            ])->exists();

        if ($hasRefundedEscrow || $hasRefundedInvoice) {
            return false;
        }

        if ($this->cargo_status === self::STATUS_DELIVERED) {
            $deliveredAt = $this->epod?->confirmed_at ?? $this->epod?->created_at ?? $this->updated_at;
            if (! $deliveredAt || $deliveredAt->lt(now()->subDays(7)) || $deliveredAt->isFuture()) {
                return false;
            }
        } else {
            $claimableActiveStatuses = [
                self::STATUS_IN_TRANSIT,
                self::STATUS_SAILING,
                'OUT_FOR_DELIVERY',
                'CUSTOMS_INSPECTION',
                'CUSTOMS_HOLD',
                self::STATUS_WEATHER_HOLD,
                self::STATUS_CLAIM_HOLD,
                self::STATUS_FAILED,
                'BREACHED',
            ];

            if (! in_array($this->cargo_status, $claimableActiveStatuses, true)) {
                $hasSlaBreach = $this->relationLoaded('shipmentLegs')
                    ? $this->shipmentLegs->contains('sla_status', 'BREACHED')
                    : $this->shipmentLegs()->where('sla_status', 'BREACHED')->exists();

                if (! $hasSlaBreach) {
                    return false;
                }
            }
        }

        $blockingStatuses = [
            'PENDING',
            OpsIncidentEscalation::STATUS_PENDING_REVIEW,
            OpsIncidentEscalation::STATUS_APPROVED_REFUND,
            OpsIncidentEscalation::STATUS_APPROVED_PARTIAL_DEMURRAGE,
        ];

        return $this->relationLoaded('customerClaims')
            ? $this->customerClaims->whereIn('approval_status', $blockingStatuses)->isEmpty()
            : ! $this->customerClaims()->whereIn('approval_status', $blockingStatuses)->exists();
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
        return $this->scopeForOperatorCountry($query, $profile);
    }

    public function scopeWithComparableEta(Builder $query): Builder
    {
        return $query->whereNotNull('original_eta_at')->whereNotNull('current_eta_at');
    }

    public function scopeDelayed(Builder $query, bool $delayed = true): Builder
    {
        return $query->withComparableEta()->whereColumn('current_eta_at', $delayed ? '>' : '<=', 'original_eta_at');
    }

    public function scopeNeedsEtaCheck(Builder $query, bool $required = true): Builder
    {
        // Keep the first inter-hub leg and legacy manifest fallback aligned with departureSummary().
        $scheduledArrival = OpsShipmentLeg::query()
            ->selectRaw('COALESCE(ops_shipment_legs.scheduled_arrival_at,
                CASE WHEN ops_shipment_legs.expected_departure_at IS NULL
                THEN COALESCE(ops_manifests.scheduled_eta, ops_manifests.arrival_eta) END)')
            ->leftJoin('ops_manifests', 'ops_manifests.id', '=', 'ops_shipment_legs.manifest_id')
            ->whereColumn('ops_shipment_legs.cargo_booking_id', 'ops_cargo_bookings.id')
            ->whereNotIn('ops_shipment_legs.leg_type', OpsShipmentLeg::LOCAL_DELIVERY_TYPES)
            ->orderBy('ops_shipment_legs.sequence_order')->orderBy('ops_shipment_legs.id')
            ->limit(1);

        $matches = fn (Builder $booking): Builder => $booking->whereNotIn('ops_cargo_bookings.cargo_status', self::INACTIVE)
            ->whereNull('ops_cargo_bookings.current_eta_at')
            ->whereRaw('COALESCE(('.$scheduledArrival->toSql().') < ?, 0) = 1', [...$scheduledArrival->getBindings(), now()]);

        return $required ? $query->where($matches) : $query->whereNot($matches);
    }

    public function needsEtaCheck(): bool
    {
        return $this->current_eta_at === null
            && ! in_array($this->cargo_status, self::INACTIVE, true)
            && ($this->departureSummary()['scheduled_linehaul_arrival_at']?->lt(now()->startOfSecond()) ?? false);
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
