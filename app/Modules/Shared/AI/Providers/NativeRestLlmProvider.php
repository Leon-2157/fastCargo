<?php

namespace App\Modules\Shared\AI\Providers;

use App\Modules\Shared\AI\AiManager;
use App\Modules\Shared\AI\Contracts\AiProviderInterface;
use Illuminate\Support\Facades\Http;
use RuntimeException;

// Native REST generative LLM provider configured via runtime settings.
class NativeRestLlmProvider implements AiProviderInterface
{
    private string $baseUrl;

    private string $apiKey;

    private string $model;

    private int $timeout;

    public function __construct(?string $apiKey = null, ?string $model = null, ?string $baseUrl = null)
    {
        $defaultUrl = (string) config('ai.providers.rest_llm.base_url', config('ai.providers.gemini.base_url', ''));
        $defaultKey = (string) config('ai.providers.rest_llm.api_key', config('ai.providers.gemini.api_key', ''));
        $defaultModel = (string) config('ai.providers.rest_llm.model', config('ai.providers.gemini.model', ''));

        $this->baseUrl = rtrim($baseUrl ?? AiManager::settingValue('rest_llm_base_url', AiManager::settingValue('gemini_base_url', $defaultUrl)), '/');
        $this->apiKey = $apiKey ?? AiManager::settingValue('rest_llm_api_key', AiManager::settingValue('gemini_api_key', $defaultKey));
        $this->model = $model ?? AiManager::settingValue('rest_llm_model', AiManager::settingValue('gemini_model', $defaultModel));
        $this->timeout = (int) config('ai.timeout', 30);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function chat(string $prompt, array $context = [], string $systemPrompt = ''): string
    {
        if ($this->baseUrl === '' || $this->apiKey === '' || $this->model === '') {
            throw new RuntimeException('Native REST LLM provider is missing base URL, model, or API key.');
        }

        $contents = [];

        foreach (AiManager::extractHistory($context) as $turn) {
            $contents[] = [
                'role' => $turn['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $turn['content']]],
            ];
        }

        $userParts = [];
        $pageData = AiManager::stripHistory($context);
        if (! empty($pageData)) {
            $userParts[] = ['text' => "Context:\n".json_encode($pageData, JSON_PRETTY_PRINT)];
        }
        $userParts[] = ['text' => $prompt];
        $contents[] = ['role' => 'user', 'parts' => $userParts];

        $payload = ['contents' => $contents];
        if ($systemPrompt !== '') {
            $payload['systemInstruction'] = [
                'parts' => [['text' => $systemPrompt]],
            ];
        }

        $resolvedUrl = AiManager::resolveNetworkUrl($this->baseUrl);

        $response = Http::withHeaders(['x-goog-api-key' => $this->apiKey])
            ->timeout($this->timeout)
            ->post("{$resolvedUrl}/models/{$this->model}:generateContent", $payload);

        if ($response->failed()) {
            throw new RuntimeException("Native REST LLM request failed with HTTP {$response->status()}.");
        }

        $text = $response->json('candidates.0.content.parts.0.text');
        if (! is_string($text) || trim($text) === '') {
            throw new RuntimeException('Native REST LLM returned an empty response payload.');
        }

        return trim($text);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function summarize(array $data, string $context = ''): string
    {
        $prompt = "Summarize this FastCargo logistics dataset into concise, actionable bullet points:\n"
            .json_encode($data, JSON_PRETTY_PRINT);

        return $this->chat($prompt, [], $context);
    }

    public function name(): string
    {
        return AiManager::settingValue(
            'rest_llm_provider_name',
            AiManager::settingValue('gemini_provider_name', (string) config('ai.providers.rest_llm.name', 'Primary REST LLM'))
        );
    }
}
