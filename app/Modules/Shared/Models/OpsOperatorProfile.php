<?php

namespace App\Modules\Shared\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OpsOperatorProfile extends Model
{
    use HasUuids;

    protected $table = 'ops_operator_profiles';

    const SCOPE_COUNTRY_OPERATOR = 'COUNTRY_OPERATOR';

    const SCOPE_HUB_OPERATOR = 'HUB_OPERATOR';

    protected $fillable = [
        'user_id',
        'employee_id',
        'scope_level',
        'country_code',
        'assigned_hub_id',
        'role_tier',
        'wireguard_pubkey',
        'device_fingerprint',
        'kpi_rating',
        'is_on_duty',
    ];

    protected $hidden = ['payout_account'];

    protected function casts(): array
    {
        return [
            'payout_account' => 'encrypted',
            'kpi_rating' => 'decimal:2',
            'is_on_duty' => 'boolean',
        ];
    }

    public function isCountryOperator(): bool
    {
        return $this->scope_level === self::SCOPE_COUNTRY_OPERATOR;
    }

    public function isHubOperator(): bool
    {
        return $this->scope_level === self::SCOPE_HUB_OPERATOR;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hub(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'assigned_hub_id');
    }

    public function cargoBookings(): HasMany
    {
        return $this->hasMany(OpsCargoBooking::class, 'assigned_operator_id');
    }
}
