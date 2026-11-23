<?php

namespace App\Modules\Shared\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class RouteGeometryCache extends Model
{
    use HasUuids;

    protected $table = 'route_geometry_caches';

    protected $fillable = [
        'cache_key',
        'transport_mode',
        'provider',
        'coordinates_json',
        'distance_km',
    ];

    protected function casts(): array
    {
        return [
            'coordinates_json' => 'array',
            'distance_km' => 'float',
        ];
    }
}
