<?php

namespace App\Modules\Shared\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Carrier extends Model
{
    use HasUuids;

    protected $fillable = ['code', 'name'];
}
