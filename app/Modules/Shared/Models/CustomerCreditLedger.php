<?php

namespace App\Modules\Shared\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CustomerCreditLedger extends Model
{
    use HasUuids;

    protected $guarded = ['id'];
}
