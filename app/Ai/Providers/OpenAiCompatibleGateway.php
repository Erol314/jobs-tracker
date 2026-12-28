<?php

namespace App\Ai\Providers;

use App\Ai\LlmException;
use App\Ai\LlmGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;

/**
 * Talks to any OpenAI-compatible Chat Completions endpoint (OpenAI, Gemini's OpenAI endpoint,
 * OpenRouter, Mistral, DeepSeek, Groq, Ollama, LM Studio, vLLM).
 */
class OpenAiCompatibleGateway implements LlmGateway
{
    public function __construct(
        private string $baseUrl,
        private ?string $apiKey = null,
    ) {}

    public function structured(string $model, string $effort, string $system, string $user, array $schema): array
    {
        $messages = [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $user],
        ];

        $schemaObj = json_decode(json_encode($schema, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);
        $validator = new Validator;

        $first = $this->attemptStructured($model, $effort, $messages, $schema, $schemaObj, $validator);
        if (isset($first['result'])) {
            return $first['result'];
        }

        $messages[] = ['role' => 'assistant', 'content' => $first['raw']];
        $messages[] = [
            'role' => 'user',
            'content' => "Your answer did not match the JSON schema. Fix these errors and return only valid JSON:\n"
                .($first['retry_error'] ?? 'Invalid response.'),
        ];

        $second = $this->attemptStructured($model, $effort, $messages, $schema, $schemaObj, $validator);
        if (isset($second['result'])) {
            return $second['result'];
        }

        return ['status' => 'empty', 'data' => null, 'stop_reason' => $second['finish_reason'] ?: 'invalid_schema'];
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $schema
     * @return array{
     *     result?: array{status: 'ok'|'refused'|'empty', data: array<string, mixed>|null, stop_reason: string},
     *     retry_error?: string,
     *     raw: string,
     *     finish_reason: string,
     * }
     *
     * @throws LlmException
     */
    private function attemptStructured(
        string $model,
        string $effort,
        array $messages,
        array $schema,
        mixed $schemaObj,
        Validator $validator,
    ): array {
        $response = $this->chatCompletion($model, $effort, $messages, $schema);
        $choice = $response['choices'][0] ?? [];
        $message = is_array($choice['message'] ?? null) ? $choice['message'] : [];
        $finishReason = (string) ($choice['finish_reason'] ?? '');

        if (filled($message['refusal'] ?? null)) {
            return [
                'result' => ['status' => 'refused', 'data' => null, 'stop_reason' => 'refusal'],
                'raw' => '',
                'finish_reason' => 'refusal',
            ];
        }
        if ($finishReason === 'length') {
            return [
                'result' => ['status' => 'empty', 'data' => null, 'stop_reason' => 'length'],
                'raw' => '',
                'finish_reason' => 'length',
            ];
        }

        $raw = $this->extractText($message['content'] ?? null);
        $clean = $this->stripCodeFence($raw);

        $error = $this->validateJson($clean, $schemaObj, $validator);
        if ($error === null) {
            $data = json_decode($clean, true);
            if (is_array($data)) {
                return [
                    'result' => ['status' => 'ok', 'data' => $data, 'stop_reason' => $finishReason ?: 'stop'],
                    'raw' => $raw,
                    'finish_reason' => $finishReason,
                ];
            }
            $error = 'Response JSON must be an object.';
        }

        return ['retry_error' => $error, 'raw' => $raw, 'finish_reason' => $finishReason];
    }

    public function models(): array
    {
        try {
            $response = $this->client(8)->get('/models');
        } catch (ConnectionException $e) {
            throw new LlmException('Could not connect to AI provider: '.$e->getMessage(), 0, $e);
        }

        if ($response->failed()) {
            throw new LlmException($this->errorMessage($response->status(), $response->json(), $response->body()));
        }

        $isOpenRouter = str_contains(strtolower($this->baseUrl), 'openrouter.ai');
        $items = $response->json('data', []);
        if (! is_array($items)) {
            return [];
        }

        $models = [];
        foreach ($items as $item) {
            if (! is_array($item) || ! is_string($item['id'] ?? null) || blank($item['id'])) {
                continue;
            }
            $id = str_starts_with($item['id'], 'models/') ? substr($item['id'], 7) : $item['id'];
            $name = is_string($item['name'] ?? null) && filled($item['name']) ? $item['name'] : $id;

            $models[] = [
                'id' => $id,
                'name' => $name,
                'line' => null,
                'deprecated' => false,
                'retires_at' => null,
                'price' => $isOpenRouter ? $this->parseOpenRouterPrice($item['pricing'] ?? null) : null,
            ];
        }

        return $models;
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     *
     * @throws LlmException
     */
    private function chatCompletion(string $model, string $effort, array $messages, array $schema): array
    {
        $payload = [
            'model' => $model,
            'messages' => $messages,
            'response_format' => [
                'type' => 'json_schema',
                'json_schema' => [
                    'name' => 'response',
                    'strict' => true,
                    'schema' => $schema,
                ],
            ],
        ];
        if ($this->supportsReasoningEffort($model)) {
            $payload['reasoning_effort'] = $effort;
        }

        try {
            $response = $this->client(120)->post('/chat/completions', $payload);
        } catch (ConnectionException $e) {
            throw new LlmException('Could not connect to AI provider: '.$e->getMessage(), 0, $e);
        }

        if ($response->failed()) {
            throw new LlmException($this->errorMessage($response->status(), $response->json(), $response->body()));
        }

        $json = $response->json();
        if (! is_array($json)) {
            throw new LlmException('AI provider returned a non-JSON response.');
        }

        return $json;
    }

    private function client(int $timeout): PendingRequest
    {
        $request = Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->acceptJson()
            ->asJson()
            ->timeout($timeout);

        if (filled($this->apiKey)) {
            $request = $request->withToken($this->apiKey);
        }

        return $request;
    }

    private function supportsReasoningEffort(string $model): bool
    {
        $slug = strtolower(str_contains($model, '/') ? (string) strrchr($model, '/') : $model);
        $slug = ltrim($slug, '/');

        return preg_match('/^(o1|o3|o4|gpt-5|gemini-2\.5|gemini-3)/', $slug) === 1;
    }

    private function extractText(mixed $content): string
    {
        if (is_string($content)) {
            return $content;
        }
        if (! is_array($content)) {
            return '';
        }

        $parts = [];
        foreach ($content as $part) {
            if (is_array($part) && is_string($part['text'] ?? null)) {
                $parts[] = $part['text'];
            }
        }

        return implode('', $parts);
    }

    private function stripCodeFence(string $raw): string
    {
        $trimmed = trim($raw);
        if (preg_match('/^```(?:json)?\s*\R(.*)\R```$/s', $trimmed, $m) === 1) {
            return trim($m[1]);
        }

        return $trimmed;
    }

    private function validateJson(string $json, mixed $schema, Validator $validator): ?string
    {
        if ($json === '') {
            return 'Response was empty.';
        }

        $decoded = json_decode($json, false);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return 'Invalid JSON: '.json_last_error_msg();
        }

        $result = $validator->validate($decoded, $schema);
        if ($result->isValid()) {
            return null;
        }

        $error = $result->error();
        if ($error === null) {
            return 'JSON did not match schema.';
        }

        $formatted = (new ErrorFormatter)->format($error);

        return (string) json_encode($formatted, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** @return array{0: float, 1: float}|null USD per million input / output tokens */
    private function parseOpenRouterPrice(mixed $pricing): ?array
    {
        if (! is_array($pricing)) {
            return null;
        }

        $prompt = $pricing['prompt'] ?? null;
        $completion = $pricing['completion'] ?? null;
        if (! is_numeric($prompt) || ! is_numeric($completion)) {
            return null;
        }
        $in = (float) $prompt;
        $out = (float) $completion;
        if ($in < 0 || $out < 0) {
            return null;
        }

        return [round($in * 1_000_000, 4), round($out * 1_000_000, 4)];
    }

    private function errorMessage(int $status, mixed $json, string $body): string
    {
        $detail = null;
        if (is_array($json)) {
            $err = $json['error'] ?? null;
            if (is_array($err) && is_string($err['message'] ?? null)) {
                $detail = $err['message'];
            } elseif (is_string($err)) {
                $detail = $err;
            } elseif (is_string($json['message'] ?? null)) {
                $detail = $json['message'];
            }
        }
        $message = $detail ?: trim($body);
        $message = mb_substr($message, 0, 300);

        return $message !== ''
            ? "AI provider error (HTTP {$status}): {$message}"
            : "AI provider error (HTTP {$status}).";
    }
}
