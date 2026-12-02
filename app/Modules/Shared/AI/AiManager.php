<?php

namespace App\Modules\Shared\AI;

use App\Modules\Shared\AI\Contracts\AiProviderInterface;
use App\Modules\Shared\AI\Providers\NativeRestLlmProvider;
use App\Modules\Shared\AI\Providers\OpenAiCompatibleProvider;
use App\Modules\Shared\Services\SettingsMode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

// Resolve active AI providers from system settings with runtime switching and REST LLM fallback.
class AiManager
{
    private static ?AiProviderInterface $instance = null;

    public static function provider(): AiProviderInterface
    {
        if (static::$instance !== null) {
            return static::$instance;
        }

        $providerName = static::activeProviderKey();

        static::$instance = match ($providerName) {
            'rest_llm', 'gemini' => new NativeRestLlmProvider,
            default => new OpenAiCompatibleProvider,
        };

        return static::$instance;
    }

    public static function providerIsConfigured(string $provider): bool
    {
        if (in_array($provider, ['rest_llm', 'gemini'], true)) {
            $key = self::settingValue('rest_llm_api_key', self::settingValue('gemini_api_key',
                (string) config('ai.providers.rest_llm.api_key', config('ai.providers.gemini.api_key', ''))));
            $model = self::settingValue('rest_llm_model', self::settingValue('gemini_model',
                (string) config('ai.providers.rest_llm.model', config('ai.providers.gemini.model', ''))));

            return filled($key) && filled($model);
        }

        $url = self::settingValue('custom_ai_base_url', (string) config('ai.providers.custom.base_url', ''));

        return filled(self::settingValue('custom_ai_api_key', (string) config('ai.providers.custom.api_key', '')))
            && filter_var($url, FILTER_VALIDATE_URL) !== false
            && filled(self::settingValue('custom_ai_model', (string) config('ai.providers.custom.model', '')));
    }

    public static function forWhatsApp(): ?AiProviderInterface
    {
        $setting = trim(static::settingValue('wa_ai_provider', 'default'));

        return static::resolveChannelProvider($setting);
    }

    public static function chatForWhatsApp(string $prompt, array $context, string $systemPrompt): ?string
    {
        $provider = static::forWhatsApp();
        try {
            return $provider?->chat($prompt, $context, $systemPrompt);
        } catch (Throwable $error) {
            if ($provider instanceof OpenAiCompatibleProvider && static::canFallbackToGemini()) {
                return __('Answered by Gemini API (fallback)')."\n".(new NativeRestLlmProvider)->chat($prompt, $context, $systemPrompt);
            }

            throw $error;
        }
    }

    public static function forEmail(): ?AiProviderInterface
    {
        $setting = trim(static::settingValue('mail_ai_provider', 'default'));

        return static::resolveChannelProvider($setting);
    }

    public static function resolveChannelProvider(string $setting): ?AiProviderInterface
    {
        $trimmed = trim($setting);
        $lower = strtolower($trimmed);

        if (! config('ai.enabled') || $lower === '' || $lower === 'disabled') {
            return null;
        }

        if ($lower === 'default') {
            return static::provider();
        }

        if (str_contains($trimmed, '::')) {
            [$engine, $model] = explode('::', $trimmed, 2);
            $engine = trim($engine);
            $model = trim($model);

            if (in_array($engine, ['native_rest_llm', 'rest_llm', 'google_gemini_api', 'gemini'], true)) {
                return new NativeRestLlmProvider(model: $model);
            }

            if (in_array($engine, ['openai_compatible', 'custom_ai', 'custom'], true)) {
                $registry = static::getAiModelsRegistry();
                $models = $registry['openai_compatible'] ?? [];
                $entry = collect($models)->firstWhere('model', $model);

                $maxTokens = isset($entry['max_tokens']) ? (int) $entry['max_tokens'] : null;
                $maxCompletionTokens = isset($entry['completion_tokens'])
                    ? (int) $entry['completion_tokens']
                    : (isset($entry['output_tokens']) ? (int) $entry['output_tokens'] : null);
                $maxOutputTokens = isset($entry['output_tokens']) ? (int) $entry['output_tokens'] : null;

                return new OpenAiCompatibleProvider(
                    model: $model,
                    maxTokens: $maxTokens,
                    maxCompletionTokens: $maxCompletionTokens,
                    maxOutputTokens: $maxOutputTokens
                );
            }
        }

        return match ($lower) {
            'rest_llm', 'native_rest_llm', 'gemini', 'google_gemini_api' => new NativeRestLlmProvider,
            'custom', 'openai_compatible', 'custom_ai' => new OpenAiCompatibleProvider,
            default => static::provider(),
        };
    }

    public static function isWaAiEnabled(): bool
    {
        return static::forWhatsApp() !== null;
    }

    public static function isMailAiEnabled(): bool
    {
        return static::forEmail() !== null;
    }

    public static function activeProviderKey(): string
    {
        $default = (string) config('ai.default', 'custom');
        $key = strtolower(trim(SettingsMode::locked() ? $default : static::settingValue('ai_provider', $default)));

        if (in_array($key, ['rest_llm', 'native_rest_llm', 'gemini', 'google_gemini_api'], true)) {
            return 'rest_llm';
        }

        return 'custom';
    }

    public static function activeProviderLabel(): string
    {
        $key = static::activeProviderKey();

        if ($key === 'rest_llm') {
            $providerName = static::settingValue('rest_llm_provider_name', (string) config('ai.providers.rest_llm.name', 'Primary REST LLM'));
            $defaultModel = (string) config('ai.providers.rest_llm.model', config('ai.providers.gemini.model', 'gemini-flash-lite-latest'));
            $model = static::settingValue('rest_llm_model', static::settingValue('gemini_model', $defaultModel));

            return "{$providerName} / {$model}";
        }

        $providerName = static::settingValue('custom_ai_provider_name', (string) config('ai.providers.custom.name', 'Custom AI'));
        $model = static::settingValue('custom_ai_model', (string) config('ai.providers.custom.model', '') ?: 'default-model');

        return "{$providerName} / {$model}";
    }

    /**
     * Execute chat via the active provider and fall back to NativeRestLlmProvider if custom fails.
     *
     * @param  array<string, mixed>  $context
     */
    public static function chat(string $prompt, array $context = [], string $systemPrompt = ''): string
    {
        throw_unless(config('ai.enabled'), \RuntimeException::class, 'AI providers are disabled.');

        $primaryKey = static::activeProviderKey();

        try {
            return static::provider()->chat($prompt, $context, $systemPrompt);
        } catch (Throwable $e) {
            Log::warning('Primary AI provider chat failed', [
                'provider' => $primaryKey,
                'error' => $e->getMessage(),
            ]);

            if ($primaryKey === 'custom' && static::canFallbackToGemini()) {
                try {
                    return __('Answered by Gemini API (fallback)')."\n".(new NativeRestLlmProvider)->chat($prompt, $context, $systemPrompt);
                } catch (Throwable $fallbackError) {
                    Log::error('Fallback REST LLM chat also failed', [
                        'error' => $fallbackError->getMessage(),
                    ]);
                }
            }

            throw $e;
        }
    }

    /**
     * Summarize operational data via the active provider with optional REST LLM fallback.
     *
     * @param  array<string, mixed>  $data
     */
    public static function summarize(array $data, string $context = ''): string
    {
        throw_unless(config('ai.enabled'), \RuntimeException::class, 'AI providers are disabled.');

        $primaryKey = static::activeProviderKey();

        try {
            return static::provider()->summarize($data, $context);
        } catch (Throwable $e) {
            Log::warning('Primary AI provider summarize failed', [
                'provider' => $primaryKey,
                'error' => $e->getMessage(),
            ]);

            if ($primaryKey === 'custom' && static::canFallbackToGemini()) {
                try {
                    return __('Answered by Gemini API (fallback)')."\n".(new NativeRestLlmProvider)->summarize($data, $context);
                } catch (Throwable $fallbackError) {
                    Log::error('Fallback REST LLM summarize also failed', [
                        'error' => $fallbackError->getMessage(),
                    ]);
                }
            }

            throw $e;
        }
    }

    public static function resolveNetworkUrl(string $url): string
    {
        return AiModelRegistry::resolveNetworkUrl($url);
    }

    public static function settingValue(string $key, string $default = ''): string
    {
        return AiModelRegistry::settingValue($key, $default);
    }

    /**
     * @return array{native_rest_llm: list<array{model: string, completion_tokens: int, output_tokens: int, max_tokens: int}>, openai_compatible: list<array{model: string, completion_tokens: int, output_tokens: int, max_tokens: int}>}
     */
    public static function getAiModelsRegistry(): array
    {
        return AiModelRegistry::getAiModelsRegistry();
    }

    /**
     * @param  array<string, mixed>  $registry
     */
    public static function saveAiModelsRegistry(array $registry): void
    {
        AiModelRegistry::saveAiModelsRegistry($registry);
    }

    // Clear cached singleton and settings after administrative updates.
    public static function reset(): void
    {
        static::$instance = null;
        Cache::forget('ai_active_provider');
        Cache::forget('ai_runtime_settings');
        Cache::forget('ai_models_registry');
    }

    /**
     * @param  array<string, mixed>  $context
     * @return list<array{role: string, content: string}>
     */
    public static function extractHistory(array $context): array
    {
        return AiModelRegistry::extractHistory($context);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public static function stripHistory(array $context): array
    {
        return AiModelRegistry::stripHistory($context);
    }

    public static function canFallbackToGemini(): bool
    {
        if (! config('ai.fallback_enabled', true)) {
            return false;
        }

        $defaultKey = (string) config('ai.providers.rest_llm.api_key', config('ai.providers.gemini.api_key', ''));
        $restLlmKey = static::settingValue('rest_llm_api_key', static::settingValue('gemini_api_key', $defaultKey));

        return $restLlmKey !== '';
    }
}
