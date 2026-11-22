<?php

namespace App\Modules\Shared\AI\Contracts;

interface AiProviderInterface
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function chat(string $prompt, array $context = [], string $systemPrompt = ''): string;

    /**
     * @param  array<string, mixed>  $data
     */
    public function summarize(array $data, string $context = ''): string;

    public function name(): string;
}
