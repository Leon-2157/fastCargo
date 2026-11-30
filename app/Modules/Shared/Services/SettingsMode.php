<?php

namespace App\Modules\Shared\Services;

class SettingsMode
{
    public static function locked(): bool
    {
        return app()->isProduction() && ! config('app.admin_settings_editable');
    }

    public static function productionOverrides(): bool
    {
        return app()->isProduction() && ! self::locked();
    }

    public static function storageKey(string $key): string
    {
        if (self::productionOverrides()
            && $key !== 'mail_last_test'
            && preg_match('/^(?:ai_provider$|custom_ai_|rest_llm_|gemini_|mail_|payg_)/', $key)) {
            return 'production:'.$key;
        }

        return $key;
    }
}
