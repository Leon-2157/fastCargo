<?php

namespace App\Modules\Admin\Services\Settings;

use App\Modules\Shared\AI\AiManager;
use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Services\MailSettingsService;
use Illuminate\Support\Facades\Cache;

class MailSettingsManager
{
    /**
     * Retrieve mail configuration summary for the admin settings screen.
     *
     * @return array<string, mixed>
     */
    public function getSummary(): array
    {
        return MailSettingsService::getAdminSummary();
    }

    /**
     * Validate and canonicalize a JSON CIDR whitelist string; returns null when invalid.
     */
    public function normalizeVpnWhitelist(string $raw): ?string
    {
        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return null;
        }

        return (string) json_encode($decoded);
    }

    /**
     * Persist validated settings while preserving masked/blank secret values and building audit diffs.
     *
     * @param  array<string, mixed>  $validated
     * @param  list<string>  $secretKeys
     * @return array<string, string>
     */
    public function persistValidatedSettings(array $validated, array $secretKeys): array
    {
        $auditChanges = [];

        foreach ($validated as $key => $value) {
            if ($value === null) {
                continue;
            }

            $stringValue = trim((string) $value);
            if (in_array($key, $secretKeys, true) && ($stringValue === '' || str_starts_with($stringValue, '••••'))) {
                continue;
            }

            AdmSystemSetting::updateOrCreate(
                ['key' => $key],
                [
                    'value' => $stringValue,
                    'type' => str_contains($key, 'percent') ? 'integer' : ($key === 'operator_vpn_whitelist' ? 'json' : 'string'),
                ]
            );

            $auditChanges[$key] = in_array($key, $secretKeys, true) ? '[REDACTED]' : $stringValue;
        }

        return $auditChanges;
    }

    /**
     * Clear cached runtime settings and re-apply mail transport configuration when mail fields change.
     *
     * @param  array<string, mixed>  $validated
     */
    public function clearSettingsCaches(array $validated = []): void
    {
        Cache::forget('operator_vpn_whitelist');
        Cache::forget('adm_mail_settings');
        Cache::forget('adm_payg_settings');
        AiManager::reset();

        foreach (array_keys($validated) as $key) {
            if (str_starts_with((string) $key, 'mail_')) {
                MailSettingsService::apply();
                break;
            }
        }
    }
}
