<?php

namespace App\Modules\Shared\AI;

use App\Modules\Shared\Models\AdmSystemSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

// Runtime AI settings, model registry persistence, container URL resolution, and chat history helpers.
class AiModelRegistry
{
    /**
     * Resolve localhost/127.0.0.1 to container host aliases when running inside Docker/Podman.
     */
    public static function resolveNetworkUrl(string $url): string
    {
        $parsed = parse_url($url);
        $host = $parsed['host'] ?? '';

        if (in_array(strtolower($host), ['localhost', '127.0.0.1'], true) && (file_exists('/run/.containerenv') || file_exists('/.dockerenv'))) {
            $containerHost = 'host.containers.internal';
            if (gethostbyname($containerHost) === $containerHost) {
                $containerHost = 'host.docker.internal';
            }
            if (gethostbyname($containerHost) !== $containerHost) {
                $scheme = $parsed['scheme'] ?? 'http';
                $port = isset($parsed['port']) ? ":{$parsed['port']}" : '';
                $path = $parsed['path'] ?? '';
                $query = isset($parsed['query']) ? "?{$parsed['query']}" : '';

                return "{$scheme}://{$containerHost}{$port}{$path}{$query}";
            }
        }

        return $url;
    }

    // Prefer database settings over static config to allow runtime changes without restart.
    public static function settingValue(string $key, string $default = ''): string
    {
        if (app()->isProduction() && in_array($key, [
            'custom_ai_api_key', 'custom_ai_base_url', 'rest_llm_api_key', 'rest_llm_base_url',
            'gemini_api_key', 'gemini_base_url',
        ], true)) {
            return $default;
        }

        $settings = static::runtimeSettings();
        $value = $settings[$key] ?? null;

        if (is_string($value) && trim($value) !== '') {
            return trim($value);
        }

        return $default;
    }

    /**
     * @return array{native_rest_llm: list<array{model: string, completion_tokens: int, output_tokens: int, max_tokens: int}>, openai_compatible: list<array{model: string, completion_tokens: int, output_tokens: int, max_tokens: int}>}
     */
    public static function getAiModelsRegistry(): array
    {
        try {
            $raw = AdmSystemSetting::get('ai_models_registry');
            if (is_string($raw) && trim($raw) !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded) && isset($decoded['openai_compatible']) && (isset($decoded['native_rest_llm']) || isset($decoded['google_gemini_api']))) {
                    if (! isset($decoded['native_rest_llm']) && isset($decoded['google_gemini_api'])) {
                        $decoded['native_rest_llm'] = $decoded['google_gemini_api'];
                        unset($decoded['google_gemini_api']);
                    }

                    return $decoded;
                }
            }
        } catch (Throwable) {
        }

        $defaultRestModel = (string) config('ai.providers.rest_llm.model', config('ai.providers.gemini.model', 'gemini-flash-lite-latest'));
        $restModel = static::settingValue('rest_llm_model', static::settingValue('gemini_model', $defaultRestModel));
        $customModel = static::settingValue('custom_ai_model', (string) config('ai.providers.custom.model', '') ?: 'default-model');

        $default = [
            'native_rest_llm' => [
                [
                    'model' => $restModel,
                    'completion_tokens' => 4096,
                    'output_tokens' => 2048,
                    'max_tokens' => 8192,
                ],
            ],
            'openai_compatible' => [
                [
                    'model' => $customModel,
                    'completion_tokens' => 4096,
                    'output_tokens' => 2048,
                    'max_tokens' => 8192,
                ],
            ],
        ];

        try {
            static::saveAiModelsRegistry($default);
        } catch (Throwable) {
        }

        return $default;
    }

    /**
     * @param  array<string, mixed>  $registry
     */
    public static function saveAiModelsRegistry(array $registry): void
    {
        AdmSystemSetting::set('ai_models_registry', json_encode($registry), 'json', 'AI models registry');
        Cache::forget('ai_models_registry');
        AiManager::reset();
    }

    /**
     * Cap multi-turn conversation history to the last 6 messages to bound token usage.
     *
     * @param  array<string, mixed>  $context
     * @return list<array{role: string, content: string}>
     */
    public static function extractHistory(array $context): array
    {
        $raw = $context['history'] ?? [];
        if (! is_array($raw)) {
            return [];
        }

        $turns = [];
        foreach (array_slice($raw, -6) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $role = ($item['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
            $content = trim((string) ($item['content'] ?? ''));

            if ($content !== '') {
                $turns[] = ['role' => $role, 'content' => $content];
            }
        }

        return $turns;
    }

    /**
     * Remove conversation history before serializing page context into the system prompt.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public static function stripHistory(array $context): array
    {
        unset($context['history']);

        return $context;
    }

    /**
     * @return array<string, string|null>
     */
    public static function runtimeSettings(): array
    {
        try {
            return Cache::remember('ai_runtime_settings', 60, function (): array {
                return DB::table('adm_system_settings')
                    ->whereIn('key', [
                        'ai_provider',
                        'wa_ai_provider',
                        'mail_ai_provider',
                        'custom_ai_provider_name',
                        'custom_ai_base_url',
                        'custom_ai_api_key',
                        'custom_ai_model',
                        'custom_ai_max_completion_tokens',
                        'custom_ai_max_output_tokens',
                        'custom_ai_max_tokens',
                        'rest_llm_provider_name',
                        'rest_llm_base_url',
                        'rest_llm_api_key',
                        'rest_llm_model',
                        'gemini_provider_name',
                        'gemini_base_url',
                        'gemini_api_key',
                        'gemini_model',
                    ])
                    ->pluck('value', 'key')
                    ->all();
            });
        } catch (Throwable) {
            return [];
        }
    }
}
