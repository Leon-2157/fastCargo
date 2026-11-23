<?php

namespace App\Modules\Shared\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class BookingCustomsDocument extends Model
{
    use HasUuids;

    public const TYPES = ['PACKING_LIST', 'COO_ATIGA', 'MSDS', 'QUARANTINE', 'OTHER'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime', 'size_bytes' => 'integer'];
    }
}
