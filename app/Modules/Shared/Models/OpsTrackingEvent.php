<?php

namespace App\Modules\Shared\Models;

use App\Modules\Shared\Services\UserTimezoneService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OpsTrackingEvent extends Model
{
    protected $table = 'ops_tracking_events';

    // Tracking events are immutable append-only records without updated_at.
    const UPDATED_AT = null;

    public const POSITION_SOURCES = ['hub', 'device_gps', 'epod'];

    protected $hidden = ['actor_user_id', 'operator_id', 'actor', 'operator'];

    protected $fillable = [
        'cargo_booking_id',
        'event_name',
        'current_status',
        'latitude',
        'longitude',
        'operator_id',
        'event_timestamp',
        'event_type',
        'source',
        'location_source',
        'location_hub_id',
        'location_name',
        'actor_user_id',
        'actor_role',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'event_timestamp' => 'datetime',
        ];
    }

    public function scopeLatestTimeline(Builder $query): Builder
    {
        return $query->reorder()
            ->orderByRaw('COALESCE(event_timestamp, created_at) DESC')
            ->orderByDesc('id');
    }

    public function scopePositionEvidence(Builder $query): Builder
    {
        return $query->whereIn('location_source', self::POSITION_SOURCES)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude');
    }

    public function effectiveTimestamp(): ?CarbonInterface
    {
        return $this->event_timestamp ?? $this->created_at;
    }

    public function hasPositionEvidence(): bool
    {
        return in_array($this->location_source, self::POSITION_SOURCES, true)
            && $this->latitude !== null && $this->longitude !== null;
    }

    public function recordedRole(): ?string
    {
        return $this->actor_role ?? ($this->operator_id ? 'operator' : null);
    }

    public function recordedActorName(): ?string
    {
        return $this->actor?->name ?? ($this->actor_role === null ? $this->operator?->user?->name : null);
    }

    public function description(bool $staff = false): string
    {
        if ($staff) {
            return $this->event_name;
        }

        return match ($this->event_type) {
            'pickup_ready' => __('pickup.ready'),
            'packing_rejected' => __('pickup.rejected'),
            'pickup_accepted' => __('pickup.picked_up'),
            'manual_milestone' => __('tracking.manual_milestone'),
            'booking_rejected' => __('tracking.booking_rejected'),
            'customs_clearance' => __('tracking.customs_clearance'),
            'customs_document_reviewed' => __('tracking.customs_document_reviewed'),
            'manifest_seal_mismatch' => __('tracking.manifest_seal_mismatch'),
            'epod_signed' => __('tracking.epod_signed'),
            'refund_approved' => __('tracking.refund_approved'),
            'refund_transfer_recorded' => __('tracking.refund_transfer_recorded'),
            'demurrage_approved' => __('tracking.demurrage_approved'),
            null => __('tracking.legacy_milestone'),
            default => $this->event_name,
        };
    }

    public function displayMetadata(bool $staff = false): string
    {
        $location = $staff || $this->location_source !== 'operator_report' ? $this->location_name : null;
        $positionSource = $this->location_source ? __('tracking.positions.'.$this->location_source) : null;
        $role = $this->recordedRole();
        $actor = $staff ? $this->recordedActorName() : null;
        $recorded = $this->created_at;
        $recordedLabel = $recorded ? __('tracking.recorded_at', [
            'time' => app(UserTimezoneService::class)->format($recorded, format: 'd M, H:i T'),
        ]) : null;

        return implode(' · ', array_filter([
            $this->source ? __('tracking.sources.'.$this->source) : null,
            $role ? __('tracking.actors.'.$role) : null,
            $actor,
            $location,
            $positionSource,
            $recordedLabel,
        ]));
    }

    public static function hubLocation(?Port $hub): array
    {
        return $hub ? [
            'location_source' => 'hub',
            'location_hub_id' => $hub->id,
            'location_name' => $hub->name,
            'latitude' => $hub->latitude,
            'longitude' => $hub->longitude,
        ] : [];
    }

    public function timelineData(bool $staff = false): array
    {
        $showCoordinates = $this->hasPositionEvidence() || ($staff && in_array($this->location_source, ['operator_report', 'declared_origin'], true));
        $showLocation = $staff || $this->location_source !== 'operator_report';
        $data = [
            'id' => $this->id,
            'event_name' => $this->description($staff),
            'current_status' => $this->current_status,
            'event_timestamp' => $this->event_timestamp?->toISOString(),
            'latitude' => $showCoordinates ? $this->latitude : null,
            'longitude' => $showCoordinates ? $this->longitude : null,
            'event_type' => $this->event_type,
            'source' => $this->source,
            'recorded_at' => $this->created_at?->toISOString(),
            'location_source' => $this->location_source,
            'location_hub_id' => $this->location_hub_id,
            'location_name' => $showLocation ? $this->location_name : null,
            'actor_role' => $this->recordedRole(),
        ];

        if ($staff) {
            $data['actor_user_id'] = $this->actor_user_id ?? ($this->actor_role === null ? $this->operator?->user_id : null);
            $data['actor_name'] = $this->recordedActorName();
        }

        return $data;
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function cargoBooking(): BelongsTo
    {
        return $this->belongsTo(OpsCargoBooking::class, 'cargo_booking_id');
    }

    // Automated system milestones may not be tied to a specific operator.
    public function operator(): BelongsTo
    {
        return $this->belongsTo(OpsOperatorProfile::class, 'operator_id');
    }
}
