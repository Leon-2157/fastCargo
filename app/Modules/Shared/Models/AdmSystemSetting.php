<?php

namespace App\Modules\Shared\Models;

use App\Modules\Shared\Services\SettingsMode;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;

class AdmSystemSetting extends Model
{
    protected $table = 'adm_system_settings';

    protected $fillable = [
        'key',
        'value',
        'type',
        'description',
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        return static::where('key', SettingsMode::storageKey($key))->first()?->value ?? $default;
    }

    public static function set(string $key, mixed $value, string $type = 'string', ?string $description = null): self
    {
        return static::updateOrCreate(
            ['key' => SettingsMode::storageKey($key)],
            [
                'value' => (string) $value,
                'type' => $type,
                'description' => $description,
            ]
        );
    }

    public static function values(array $keys): Collection
    {
        $storageKeys = collect($keys)->mapWithKeys(fn (string $key) => [SettingsMode::storageKey($key) => $key]);

        return static::whereIn('key', $storageKeys->keys())->get(['key', 'value'])
            ->mapWithKeys(fn (self $row) => [$storageKeys[$row->key] => $row->value]);
    }

    protected function value(): Attribute
    {
        $encrypted = in_array($this->key, [
            'production:custom_ai_api_key', 'production:rest_llm_api_key', 'production:gemini_api_key',
            'production:mail_password', 'production:mail_resend_key', 'production:payg_secret',
        ], true);

        return Attribute::make(
            get: fn (?string $value) => $encrypted && $value !== null ? Crypt::decryptString($value) : $value,
            set: fn (string $value) => $encrypted ? Crypt::encryptString($value) : $value,
        );
    }
}
