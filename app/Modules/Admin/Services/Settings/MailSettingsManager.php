<?php

namespace App\Modules\Admin\Services\Settings;

use App\Modules\Shared\AI\AiManager;
use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Services\MailSettingsService;
use App\Modules\Shared\Services\SettingsMode;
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
        if (! is_array($decoded) || ! array_is_list($decoded) || ! str_starts_with(ltrim($raw), '[')) {
            return null;
        }
        foreach ($decoded as $range) {
            if (! is_string($range)) {
                return null;
            }
            [$address, $prefix] = array_pad(explode('/', $range, 2), 2, null);
            if (! filter_var($address, FILTER_VALIDATE_IP)
                || ($prefix !== null && (! ctype_digit($prefix) || (int) $prefix > (str_contains($address, ':') ? 128 : 32)))) {
                return null;
            }
        }

        return (string) json_encode($decoded);
    }

    /**
     * Persist validated settings while preserving masked/blank secret values and building audit diffs.
     *
     * @param  array<string, mixed>  $validated
     * @param  list<string>  $secretKeys
     * @return array{before: array<string, string|null>, after: array<string, string>}
     */
    public function persistValidatedSettings(array $validated, array $secretKeys): array
    {
        $auditChanges = ['before' => [], 'after' => []];
        $storageKeys = array_map(SettingsMode::storageKey(...), array_keys($validated));
        $current = AdmSystemSetting::whereIn('key', $storageKeys)->lockForUpdate()->get()->keyBy('key');

        foreach ($validated as $key => $value) {
            $stringValue = trim((string) $value);
            $secret = in_array($key, $secretKeys, true);
            if (($secret && ($stringValue === '' || str_starts_with($stringValue, '••••'))) || ($key === 'payg_active_mode' && $stringValue === '')) {
                continue;
            }

            $existing = $current->get(SettingsMode::storageKey($key));
            $previous = $existing?->value;
            $type = str_ends_with($key, '_percent') ? 'float' : ($key === 'operator_vpn_whitelist' ? 'json' : 'string');
            if ($previous === $stringValue && $existing?->type === $type) {
                continue;
            }
            AdmSystemSetting::set($key, $stringValue, $type);

            $auditChanges['before'][$key] = $secret && $previous !== null ? '[REDACTED]' : $previous;
            $auditChanges['after'][$key] = $secret ? '[REDACTED]' : $stringValue;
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
                if (SettingsMode::productionOverrides()) {
                    Cache::forever('illuminate:queue:restart', now()->getTimestamp());
                }
                break;
            }
        }
    }
}
