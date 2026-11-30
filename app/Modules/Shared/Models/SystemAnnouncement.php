<?php

namespace App\Modules\Shared\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class SystemAnnouncement extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_active' => 'boolean'];
    }

    public function scopeForAudience(Builder $query, string $audience): Builder
    {
        $now = now();

        return $query->where('is_active', true)->whereIn('target_audience', ['ALL', $audience])
            ->where(fn ($window) => $window->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($window) => $window->whereNull('ends_at')->orWhere('ends_at', '>=', $now));
    }
}
