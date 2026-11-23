<?php

namespace App\Modules\Shared\Models;

use Illuminate\Database\Eloquent\Model;

class CountryTaxProfile extends Model
{
    public const COUNTRIES = ['ID', 'SG', 'MY', 'TH', 'VN', 'PH', 'MM', 'KH', 'LA', 'BN'];

    protected $primaryKey = 'country_code';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];
}
