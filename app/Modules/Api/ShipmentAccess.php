<?php

namespace App\Modules\Api;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\User;
use Illuminate\Database\Eloquent\Builder;

class ShipmentAccess
{
    public static function visible(User $user): Builder
    {
        $query = OpsCargoBooking::query();

        return match (true) {
            $user->isRetail() => $query->where('shipper_id', $user->id),
            $user->isOperator() => $query->forOperatorCountry($user->operatorProfile),
            $user->isAdmin() => $query,
            default => abort(403),
        };
    }
}
