<?php

namespace App\Modules\Shared\AI\Providers;

use App\Modules\Shared\AI\AiManager;
use App\Modules\Shared\AI\Contracts\AiProviderInterface;
use Illuminate\Support\Facades\Http;
use RuntimeException;

// OpenAI Chat Completions compatible AI provider.
class OpenAiCompatibleProvider implements AiProviderInterface
{
    private string $baseUrl;

    private string $apiKey;

    private string $model;

    private int $timeout;

    public function __construct(
        ?string $baseUrl = null,
        ?string $apiKey = null,
        ?string $model = null,
        private ?int $maxTokens = null,
        private ?int $maxCompletionTokens = null,
        private ?int $maxOutputTokens = null,
    ) {
        $this->baseUrl = rtrim($baseUrl ?? AiManager::settingValue('custom_ai_base_url', (string) config('ai.providers.custom.base_url', '')), '/');
        $this->apiKey = $apiKey ?? AiManager::settingValue('custom_ai_api_key', (string) config('ai.providers.custom.api_key', ''));
        $this->model = $model ?? AiManager::settingValue('custom_ai_model', (string) config('ai.providers.custom.model', ''));
        $this->timeout = (int) config('ai.timeout', 30);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function chat(string $prompt, array $context = [], string $systemPrompt = ''): string
    {
        if ($this->baseUrl === '' || $this->apiKey === '') {
            throw new RuntimeException('OpenAI-compatible provider is missing base URL or API key.');
        }

        $messages = [];
        if ($systemPrompt !== '') {
            $messages[] = ['role' => 'system', 'content' => $systemPrompt];
        }

        $pageData = AiManager::stripHistory($context);
        if (! empty($pageData)) {
            $messages[] = ['role' => 'system', 'content' => "Current page context:\n".json_encode($pageData, JSON_PRETTY_PRINT)];
        }

        foreach (AiManager::extractHistory($context) as $turn) {
            $messages[] = ['role' => $turn['role'], 'content' => $turn['content']];
        }

        $messages[] = ['role' => 'user', 'content' => $prompt];

        $payload = [
            'model' => $this->model,
            'messages' => $messages,
            'stream' => false,
        ];

        $maxTokens = $this->maxTokens ?? (int) AiManager::settingValue('custom_ai_max_tokens', '0');
        if ($maxTokens > 0) {
            $payload['max_tokens'] = $maxTokens;
        }

        $maxCompletion = $this->maxCompletionTokens ?? (int) AiManager::settingValue('custom_ai_max_completion_tokens', '0');
        $maxOutput = $this->maxOutputTokens ?? (int) AiManager::settingValue('custom_ai_max_output_tokens', '0');
        $effectiveCompletion = $maxCompletion > 0 ? $maxCompletion : ($maxOutput > 0 ? $maxOutput : 0);
        if ($effectiveCompletion > 0) {
            $payload['max_completion_tokens'] = $effectiveCompletion;
        }

        $resolvedUrl = AiManager::resolveNetworkUrl($this->baseUrl);

        $response = Http::withToken($this->apiKey)
            ->timeout($this->timeout)
            ->post("{$resolvedUrl}/chat/completions", $payload);

        if ($response->failed()) {
            throw new RuntimeException("OpenAI-compatible request failed with HTTP {$response->status()}.");
        }

        $content = $response->json('choices.0.message.content');
        if (is_string($content) && trim($content) !== '') {
            return trim($content);
        }

        $streamed = $this->parseSseFallback($response->body());
        if ($streamed !== null) {
            return $streamed;
        }

        throw new RuntimeException('OpenAI-compatible provider returned an empty response payload.');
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
        return AiManager::settingValue('custom_ai_provider_name', (string) config('ai.providers.custom.name', 'Custom AI'));
    }

    private function parseSseFallback(string $body): ?string
    {
        if (! str_contains($body, 'data: ')) {
            return null;
        }

        $text = '';
        foreach (explode("\n", $body) as $line) {
            if (str_starts_with($line, 'data: ') && trim($line) !== 'data: [DONE]') {
                $json = json_decode(substr($line, 6), true);
                if (is_array($json)) {
                    $text .= (string) ($json['choices'][0]['delta']['content'] ?? '');
                }
            }
        }

        return $text !== '' ? trim($text) : null;
    }
}
