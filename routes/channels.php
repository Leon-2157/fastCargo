<?php

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.User.{id}', function ($user, string $id): bool {
    return (string) ($user?->id ?? '') === (string) $id;
});

Broadcast::channel('App.Modules.Shared.Models.User.{id}', function ($user, string $id): bool {
    return (string) ($user?->id ?? '') === (string) $id;
});

Broadcast::channel('cargo-fleet.admin', fn (User $user): bool => $user->isAdmin() && $user->isActive());

Broadcast::channel('cargo-fleet.country.{country}', fn (User $user, string $country): bool => $user->isOperator()
    && $user->isActive()
    && $country === strtoupper((string) $user->operatorProfile?->country_code));

Broadcast::channel('cargo-fleet.booking.{booking}', function (User $user, string $booking): bool {
    if (! $user->isActive()) {
        return false;
    }

    $query = OpsCargoBooking::query()->whereKey($booking)->paidSettled();
    if ($user->isOperator()) {
        return $query->forOperatorCountry($user->operatorProfile)->exists();
    }

    return $query->where('shipper_id', $user->id)->exists();
});
