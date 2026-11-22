<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\WhatsApp\WaGatewayClient;
use Illuminate\Support\Facades\Cache;
use Throwable;

// Resolve dynamic public portal support contact and demo tracking metadata without hardcoded values.
class PublicPortalContextService
{
    public static function waSupportPhone(): ?string
    {
        try {
            $configured = AdmSystemSetting::get('wa_support_phone')
                ?? AdmSystemSetting::get('wag_support_phone');

            if (is_string($configured)) {
                $digits = WaGatewayClient::normalizePhone($configured);
                if (strlen($digits) >= 8) {
                    return $digits;
                }
            }
        } catch (Throwable) {
        }

        try {
            $cached = Cache::get('wag_live_support_phone');
            if (is_string($cached)) {
                $digits = WaGatewayClient::normalizePhone($cached);
                if (strlen($digits) >= 8) {
                    return $digits;
                }
            }

            if (config('wagateway.enabled', true) && ! app()->runningUnitTests()) {
                $resolved = Cache::remember('wag_live_support_phone', 60, function (): ?string {
                    $status = app(WaGatewayClient::class)->status();
                    $raw = (string) ($status['user']['phone'] ?? '');
                    $digits = WaGatewayClient::normalizePhone($raw);

                    return strlen($digits) >= 8 ? $digits : null;
                });

                if (is_string($resolved) && strlen($resolved) >= 8) {
                    return $resolved;
                }
            }
        } catch (Throwable) {
        }

        return null;
    }

    public static function demoTrackingNumber(): ?string
    {
        try {
            $active = OpsCargoBooking::query()
                ->whereNotIn('cargo_status', [
                    OpsCargoBooking::STATUS_CANCELLED,
                    'EXPIRED',
                    OpsCargoBooking::STATUS_FAILED,
                    OpsCargoBooking::STATUS_DRAFT,
                ])
                ->latest('created_at')
                ->value('tracking_number');

            if (is_string($active) && trim($active) !== '') {
                return trim($active);
            }

            $latest = OpsCargoBooking::query()
                ->latest('created_at')
                ->value('tracking_number');

            return is_string($latest) && trim($latest) !== '' ? trim($latest) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
