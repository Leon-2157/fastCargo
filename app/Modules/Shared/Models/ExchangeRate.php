<?php

namespace App\Modules\Shared\Models;

use Illuminate\Database\Eloquent\Model;

class ExchangeRate extends Model
{
    protected $table = 'exchange_rates';

    protected $fillable = [
        'currency_code',
        'currency_pair',
        'rate',
        'rate_to_idr',
        'source',
        'is_manual_override',
        'synced_at',
        'locked_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:4',
            'rate_to_idr' => 'decimal:6',
            'is_manual_override' => 'boolean',
            'synced_at' => 'datetime',
            'locked_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }
}
