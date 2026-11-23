<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.User.{id}', function ($user, string $id): bool {
    return (string) ($user?->id ?? '') === (string) $id;
});

Broadcast::channel('App.Modules.Shared.Models.User.{id}', function ($user, string $id): bool {
    return (string) ($user?->id ?? '') === (string) $id;
});
