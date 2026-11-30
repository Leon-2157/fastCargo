<?php

namespace App\Modules\Admin\Services\Settings;

use App\Modules\Shared\AI\AiManager;
use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Services\AuditLogService;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class AiSettingsManager
{
    /**
     * @return array{aiConfig: array<string, mixed>, aiModelsRegistry: array<string, mixed>, waAiProvider: string, mailAiProvider: string}
     */
    public function buildConfig(): array
    {
        $customAiKey = AiManager::settingValue('custom_ai_api_key', (string) config('ai.providers.custom.api_key', ''));
        $restLlmKey = AiManager::settingValue(
            'rest_llm_api_key',
            AiManager::settingValue('gemini_api_key', (string) config('ai.providers.rest_llm.api_key', config('ai.providers.gemini.api_key', '')))
        );
        $registry = AiManager::getAiModelsRegistry();

        $cfgRestModel = (string) config('ai.providers.rest_llm.model', config('ai.providers.gemini.model', 'default-model'));
        $defaultRestModel = $registry['native_rest_llm'][0]['model'] ?? $cfgRestModel;
        $restModel = AiManager::settingValue('rest_llm_model', AiManager::settingValue('gemini_model', $defaultRestModel));
        $defaultCustomModel = $registry['openai_compatible'][0]['model'] ?? (string) config('ai.providers.custom.model', 'default-model');
        $waAiProvider = (string) AdmSystemSetting::get('wa_ai_provider', 'default');
        $mailAiProvider = (string) AdmSystemSetting::get('mail_ai_provider', 'default');
        $sv = static fn (string $k, string $cfg, string $fb = ''): string => AiManager::settingValue($k, (string) config($cfg, $fb));

        return [
            'aiConfig' => [
                'active_provider' => AiManager::activeProviderKey(),
                'active_label' => AiManager::activeProviderLabel(),
                'custom_ai_provider_name' => $sv('custom_ai_provider_name', 'ai.providers.custom.name', 'Custom AI'),
                'custom_ai_base_url' => $sv('custom_ai_base_url', 'ai.providers.custom.base_url'),
                'custom_ai_api_key' => $customAiKey !== '' ? '••••••••••••••••' : '',
                'custom_ai_model' => $sv('custom_ai_model', 'ai.providers.custom.model', $defaultCustomModel),
                'custom_ai_max_completion_tokens' => AiManager::settingValue('custom_ai_max_completion_tokens', '4096'),
                'custom_ai_max_output_tokens' => AiManager::settingValue('custom_ai_max_output_tokens', '2048'),
                'custom_ai_max_tokens' => AiManager::settingValue('custom_ai_max_tokens', '8192'),
                'custom_ai_key_configured' => $customAiKey !== '',
                'rest_llm_api_key' => $restLlmKey !== '' ? '••••••••••••••••' : '',
                'rest_llm_model' => $restModel,
                'rest_llm_key_configured' => $restLlmKey !== '',
                'gemini_api_key' => $restLlmKey !== '' ? '••••••••••••••••' : '',
                'gemini_model' => $restModel,
                'gemini_key_configured' => $restLlmKey !== '',
                'models_registry' => $registry,
                'wa_ai_provider' => $waAiProvider,
                'mail_ai_provider' => $mailAiProvider,
            ],
            'aiModelsRegistry' => $registry,
            'waAiProvider' => $waAiProvider,
            'mailAiProvider' => $mailAiProvider,
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function syncModelRegistryFromUpdate(array $validated): void
    {
        if (! empty($validated['custom_ai_model'])) {
            $model = trim((string) $validated['custom_ai_model']);
            $registry = AiManager::getAiModelsRegistry();
            $models = $registry['openai_compatible'] ?? [];
            $found = false;
            $tokenMap = ['custom_ai_max_completion_tokens' => 'completion_tokens', 'custom_ai_max_output_tokens' => 'output_tokens', 'custom_ai_max_tokens' => 'max_tokens'];

            foreach ($models as $idx => $entry) {
                if (($entry['model'] ?? '') !== $model) {
                    continue;
                }
                foreach ($tokenMap as $inputKey => $regKey) {
                    if (isset($validated[$inputKey])) {
                        $models[$idx][$regKey] = (int) $validated[$inputKey];
                    }
                }
                $found = true;
                break;
            }
            if (! $found) {
                $models[] = [
                    'model' => $model,
                    'completion_tokens' => (int) ($validated['custom_ai_max_completion_tokens'] ?? 4096),
                    'output_tokens' => (int) ($validated['custom_ai_max_output_tokens'] ?? 2048),
                    'max_tokens' => (int) ($validated['custom_ai_max_tokens'] ?? 8192),
                ];
            }
            $registry['openai_compatible'] = $models;
            AiManager::saveAiModelsRegistry($registry);
        }

        $restModelInput = trim((string) ($validated['rest_llm_model'] ?? $validated['gemini_model'] ?? ''));
        if ($restModelInput !== '') {
            $registry = AiManager::getAiModelsRegistry();
            $models = $registry['native_rest_llm'] ?? [];
            if (! collect($models)->contains('model', $restModelInput)) {
                $registry['native_rest_llm'][] = ['model' => $restModelInput, 'completion_tokens' => 4096, 'output_tokens' => 2048, 'max_tokens' => 8192];
                AiManager::saveAiModelsRegistry($registry);
            }
        }
    }

    public function switchProvider(string $provider, Request $request): void
    {
        if (! AiManager::providerIsConfigured($provider)) {
            throw ValidationException::withMessages([
                'ai_provider' => __('Save the required credentials and model before switching engines.'),
            ]);
        }

        $previous = AdmSystemSetting::where('key', 'ai_provider')->value('value');
        AdmSystemSetting::updateOrCreate(['key' => 'ai_provider'], ['value' => $provider, 'type' => 'string', 'description' => 'Active AI provider: custom or rest_llm']);
        AiManager::reset();
        AuditLogService::record('AI_PROVIDER_SWITCHED', 'adm_system_settings', 'ai_provider', ['ai_provider' => $previous], ['ai_provider' => $provider], $request);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function testConnection(array $validated): array
    {
        $provider = in_array($validated['provider'] ?? '', ['rest_llm', 'gemini'], true) ? 'rest_llm' : 'custom';
        $startTime = microtime(true);
        $apiKey = '';

        try {
            if ($provider === 'rest_llm') {
                $rawKey = trim((string) (($validated['rest_llm_api_key'] ?? '') ?: ($validated['gemini_api_key'] ?? '')));
                $apiKey = ($rawKey !== '' && ! str_starts_with($rawKey, '••••'))
                    ? $rawKey
                    : AiManager::settingValue('rest_llm_api_key', AiManager::settingValue('gemini_api_key', (string) config('ai.providers.rest_llm.api_key', config('ai.providers.gemini.api_key', ''))));
                if ($apiKey === '') {
                    return ['success' => false, 'message' => __('Primary REST LLM API Key is required to perform connection test.')];
                }
                $baseUrl = rtrim(AiManager::settingValue('rest_llm_base_url', AiManager::settingValue('gemini_base_url', (string) config('ai.providers.rest_llm.base_url', config('ai.providers.gemini.base_url', '')))), '/');
                if ($baseUrl === '') {
                    return ['success' => false, 'message' => __('Primary REST LLM base URL is not configured.')];
                }
                $model = trim((string) (($validated['rest_llm_model'] ?? '') ?: ($validated['gemini_model'] ?? '')))
                    ?: AiManager::settingValue('rest_llm_model', AiManager::settingValue('gemini_model', (string) config('ai.providers.rest_llm.model', config('ai.providers.gemini.model', 'default-model'))));
                $response = Http::timeout(8)->withHeaders(['x-goog-api-key' => $apiKey])->post("{$baseUrl}/models/{$model}:generateContent", [
                    'contents' => [['parts' => [['text' => 'FastCargo health ping. Reply with only: OK']]]],
                ]);

                return $this->formatPingResponse($response, __('Primary REST LLM API rejected request'), 'Gemini API', $model, $startTime, 'candidates.0.content.parts.0.text');
            }

            $baseUrl = rtrim(trim((string) ($validated['custom_ai_base_url'] ?? '')) ?: AiManager::settingValue('custom_ai_base_url', (string) config('ai.providers.custom.base_url', '')), '/');
            $apiKey = $this->resolveInputOrSetting($validated['custom_ai_api_key'] ?? '', 'custom_ai_api_key', 'ai.providers.custom.api_key');
            $model = trim((string) ($validated['custom_ai_model'] ?? '')) ?: AiManager::settingValue('custom_ai_model', (string) config('ai.providers.custom.model', 'default-model'));
            $providerName = trim((string) ($validated['custom_ai_provider_name'] ?? '')) ?: AiManager::settingValue('custom_ai_provider_name', (string) config('ai.providers.custom.name', 'Custom AI'));
            if ($baseUrl === '' || ($apiKey === '' && app()->isProduction())) {
                return ['success' => false, 'message' => __('Base URL and credentials must be configured to test Custom AI.')];
            }
            $client = $apiKey !== '' ? Http::timeout(8)->withToken($apiKey) : Http::timeout(8);
            $response = $client->post(AiManager::resolveNetworkUrl($baseUrl).'/chat/completions', [
                'model' => $model,
                'messages' => [['role' => 'user', 'content' => 'FastCargo health ping. Reply with only: OK']],
                'stream' => false,
            ]);

            return $this->formatPingResponse($response, __('Custom AI request rejected'), $providerName, $model, $startTime, 'choices.0.message.content');
        } catch (Throwable $e) {
            Log::warning('AI connection test failed', [
                'provider' => $provider,
                'error' => $apiKey !== '' ? str_replace($apiKey, '[REDACTED]', $e->getMessage()) : $e->getMessage(),
            ]);

            return ['success' => false, 'message' => __('Connection test failed. Check the endpoint, API key, and network access, then try again.')];
        }
    }

    /** @return array{status: int, body: array<string, mixed>} */
    public function addModel(array $validated, Request $request): array
    {
        $engine = $validated['engine'] === 'google_gemini_api' ? 'native_rest_llm' : $validated['engine'];
        $modelName = trim((string) $validated['model']);
        $registry = AiManager::getAiModelsRegistry();

        foreach ($registry[$engine] ?? [] as $existing) {
            if (strcasecmp($existing['model'] ?? '', $modelName) === 0) {
                return ['status' => 422, 'body' => ['success' => false, 'message' => __("Model ':model' is already registered for this engine.", ['model' => $modelName])]];
            }
        }

        $newEntry = ['model' => $modelName, 'completion_tokens' => (int) ($validated['completion_tokens'] ?? 4096), 'output_tokens' => (int) ($validated['output_tokens'] ?? 2048), 'max_tokens' => (int) ($validated['max_tokens'] ?? 8192)];
        $registry[$engine][] = $newEntry;
        AiManager::saveAiModelsRegistry($registry);
        AuditLogService::record('AI_MODEL_ADDED', 'adm_system_settings', 'ai_models_registry', null, ['engine' => $engine, 'model' => $modelName], $request);

        return ['status' => 200, 'body' => ['success' => true, 'message' => __("Model ':model' added to registry.", ['model' => $modelName]), 'registry' => $registry, 'model' => $newEntry]];
    }

    /** @return array{status: int, body: array<string, mixed>} */
    public function deleteModel(array $validated, Request $request): array
    {
        $engine = $validated['engine'] === 'google_gemini_api' ? 'native_rest_llm' : $validated['engine'];
        $modelName = trim((string) $validated['model']);
        $registry = AiManager::getAiModelsRegistry();
        $models = $registry[$engine] ?? [];

        if (count($models) <= 1) {
            return ['status' => 422, 'body' => ['success' => false, 'message' => __('Cannot delete the last remaining model for this engine.')]];
        }

        $filtered = array_values(array_filter($models, fn (array $m): bool => ($m['model'] ?? '') !== $modelName));
        if (count($filtered) === count($models)) {
            return ['status' => 404, 'body' => ['success' => false, 'message' => __("Model ':model' not found in registry.", ['model' => $modelName])]];
        }

        $registry[$engine] = $filtered;
        AiManager::saveAiModelsRegistry($registry);
        $fallback = $filtered[0];
        if ($engine === 'native_rest_llm') {
            if (AiManager::settingValue('rest_llm_model', AiManager::settingValue('gemini_model')) === $modelName) {
                AdmSystemSetting::set('rest_llm_model', $fallback['model']);
                if (AdmSystemSetting::get('gemini_model') === $modelName) {
                    AdmSystemSetting::set('gemini_model', $fallback['model']);
                }
            }
        } elseif ($engine === 'openai_compatible' && AiManager::settingValue('custom_ai_model') === $modelName) {
            AdmSystemSetting::set('custom_ai_model', $fallback['model']);
            AdmSystemSetting::set('custom_ai_max_completion_tokens', (string) ($fallback['completion_tokens'] ?? 4096));
            AdmSystemSetting::set('custom_ai_max_output_tokens', (string) ($fallback['output_tokens'] ?? 2048));
            AdmSystemSetting::set('custom_ai_max_tokens', (string) ($fallback['max_tokens'] ?? 8192));
        }

        foreach (['wa_ai_provider', 'mail_ai_provider'] as $channelKey) {
            $currentChannel = AiManager::settingValue($channelKey);
            if ($currentChannel === "{$engine}::{$modelName}" || ($engine === 'native_rest_llm' && $currentChannel === "google_gemini_api::{$modelName}")) {
                AdmSystemSetting::set($channelKey, 'default');
            }
        }

        AiManager::reset();
        AuditLogService::record('AI_MODEL_DELETED', 'adm_system_settings', 'ai_models_registry', ['engine' => $engine, 'model' => $modelName], ['fallback_model' => $fallback['model']], $request);

        return ['status' => 200, 'body' => ['success' => true, 'message' => __("Model ':model' removed from registry.", ['model' => $modelName]), 'registry' => $registry, 'fallback_model' => $fallback['model']]];
    }

    private function resolveInputOrSetting(mixed $rawInput, string $settingKey, string $configPath): string
    {
        $val = trim((string) $rawInput);

        return ($val === '' || str_starts_with($val, '••••')) ? AiManager::settingValue($settingKey, (string) config($configPath, '')) : $val;
    }

    /** @return array<string, mixed> */
    private function formatPingResponse(Response $response, string $errPrefix, string $label, string $model, float $startTime, string $textPath): array
    {
        if (! $response->successful()) {
            return ['success' => false, 'message' => "{$errPrefix}: "."HTTP {$response->status()}"];
        }
        $answer = $response->json($textPath);
        if (! is_string($answer) || trim($answer) === '') {
            return ['success' => false, 'message' => __('The provider returned no model answer.')];
        }
        $latency = round((microtime(true) - $startTime) * 1000);

        return ['success' => true, 'message' => __('Verified successfully with :label (:model). Latency: :latency ms.', [
            'label' => $label,
            'model' => $model,
            'latency' => $latency,
        ]), 'latency_ms' => $latency];
    }
}
