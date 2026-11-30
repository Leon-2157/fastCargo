<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\WhatsApp\WaGatewayClient;

class PilotAudience
{
    public static function allowsEmail(?string $email): bool
    {
        return ! config('pilot.enabled') || in_array(strtolower(trim((string) $email)), config('pilot.emails'), true);
    }

    public static function allowsPhone(string $phone): bool
    {
        return ! config('pilot.enabled') || in_array(WaGatewayClient::normalizePhone($phone), config('pilot.phones'), true);
    }
}
