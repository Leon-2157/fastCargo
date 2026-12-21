<?php

namespace App\Modules\Shared\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AdmCorporateCreditLedger extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'wallet_debit_id', 'amount_idr'];

    protected $casts = ['amount_idr' => 'decimal:2'];
}
