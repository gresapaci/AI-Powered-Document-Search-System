<?php

namespace App\Services;

use App\Exceptions\GeminiRateLimitException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GeminiService
{
    /** Largest number of texts sent in one batchEmbedContents request. */
    public const MAX_BATCH_SIZE = 100;

    private const DIMENSIONS = 1024;

    private function request(
        string $model,
        string $action,
        array $payload,
        ?int $timeout = null
    ): array {
        $key = config('gemini.api_key');

        if (empty($key)) {
            throw new RuntimeException('Gemini API key is not configured.');
        }

        $url = rtrim(config('gemini.base_url'), '/')
            .'/models/'.$model.':'.$action;

        $response = Http::acceptJson()
            ->withHeaders([
                'x-goog-api-key' => $key,
            ])
            ->connectTimeout(10)
            ->timeout($timeout ?? config('gemini.timeout', 120))
            ->post($url, $payload);

        if ($response->status() === 429) {
            throw GeminiRateLimitException::fromResponse($response);
        }

        if ($response->failed()) {
            throw new RuntimeException(
                'Gemini request failed (HTTP '.$response->status().').'
            );
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new RuntimeException('Invalid Gemini response.');
        }

        return $data;
    }

    private function payload(array $messages): array
    {
        $system = [];
        $contents = [];

        foreach ($messages as $message) {
            $role = $message['role'] ?? 'user';
            $text = (string) ($message['content'] ?? '');

            if ($role === 'system') {
                $system[] = $text;

                continue;
            }

            $contents[] = [
                'role' => $role === 'assistant' ? 'model' : 'user',
                'parts' => [
                    ['text' => $text],
                ],
            ];
        }

        $payload = [
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => 0.1,
                'maxOutputTokens' => 2048,
            ],
        ];

        if ($system !== []) {
            $payload['systemInstruction'] = [
                'parts' => [
                    ['text' => implode("\n\n", $system)],
                ],
            ];
        }

        return $payload;
    }

    public function generate(array $messages): array
    {
        $payload = $this->payload($messages);

        $model = config('gemini.chat_model');

        $data = $this->request(
            $model,
            'generateContent',
            $payload
        );

        $candidate = $data['candidates'][0] ?? [];

        if (($candidate['finishReason'] ?? null) !== 'STOP') {
            throw new RuntimeException(
                'Gemini response did not complete successfully.'
            );
        }

        $parts = $candidate['content']['parts'] ?? [];

        $answer = '';

        foreach ($parts as $part) {
            if (! ($part['thought'] ?? false)) {
                $answer .= $part['text'] ?? '';
            }
        }

        $answer = trim($answer);

        if ($answer === '') {
            throw new RuntimeException(
                'Gemini returned an empty answer.'
            );
        }

        return [
            'answer' => $answer,
            'model' => $data['modelVersion'] ?? $model,
            'input_tokens' => (int) (
                $data['usageMetadata']['promptTokenCount'] ?? 0
            ),
            'output_tokens' => (int) (
                $data['usageMetadata']['candidatesTokenCount'] ?? 0
            ),
        ];
    }

    public function embed(
        string $text,
        string $taskType = 'RETRIEVAL_DOCUMENT'
    ): array {
        $model = config('gemini.embedding_model');

        $data = $this->request(
            $model,
            'embedContent',
            [
                'content' => [
                    'parts' => [
                        ['text' => $text],
                    ],
                ],
                'taskType' => $taskType,
                'outputDimensionality' => 1024,
            ]
        );

        return $this->normalize($data['embedding']['values'] ?? []);
    }

    /**
     * Embed many texts with one synchronous batchEmbedContents request.
     *
     * @return array{embeddings: array<int, array<int, float>>, tokens: int}
     */
    public function embedBatch(
        array $texts,
        string $taskType = 'RETRIEVAL_DOCUMENT'
    ): array {
        $model = config('gemini.embedding_model');
        $embeddings = [];
        $tokens = 0;

        foreach (array_chunk(array_values($texts), self::MAX_BATCH_SIZE) as $batch) {
            $data = $this->request(
                $model,
                'batchEmbedContents',
                [
                    'requests' => array_map(
                        fn (string $text) => [
                            'model' => 'models/'.$model,
                            'content' => [
                                'parts' => [
                                    ['text' => $text],
                                ],
                            ],
                            'taskType' => $taskType,
                            'outputDimensionality' => self::DIMENSIONS,
                        ],
                        $batch
                    ),
                ],
                (int) config('gemini.embedding.request_timeout', 60)
            );

            $results = $data['embeddings'] ?? null;

            // Vectors are matched to texts by position, so a short or
            // reordered response must never be accepted.
            if (! is_array($results) || ! array_is_list($results) || count($results) !== count($batch)) {
                throw new RuntimeException('Invalid Gemini embedding response.');
            }

            foreach ($results as $result) {
                $embeddings[] = $this->normalize($result['values'] ?? []);
            }

            $tokens += (int) ($data['usageMetadata']['promptTokenCount'] ?? 0);
        }

        return [
            'embeddings' => $embeddings,
            'tokens' => $tokens,
        ];
    }

    private function normalize(mixed $vector): array
    {
        if (! is_array($vector) || count($vector) !== self::DIMENSIONS) {
            throw new RuntimeException(
                'Invalid Gemini embedding dimensions.'
            );
        }

        $sum = 0.0;

        foreach ($vector as $value) {
            if (! is_numeric($value) || ! is_finite((float) $value)) {
                throw new RuntimeException('Invalid Gemini vector value.');
            }

            $sum += (float) $value ** 2;
        }

        $norm = sqrt($sum);

        if (! is_finite($norm) || $norm <= 0) {
            throw new RuntimeException('Invalid Gemini vector norm.');
        }

        return array_map(
            fn ($value) => (float) $value / $norm,
            $vector
        );
    }

    public function stream(array $messages): \Generator
    {
        $key = config('gemini.api_key');
        $model = config('gemini.chat_model');

        if (empty($key)) {
            throw new RuntimeException(
                'Gemini API key is not configured.'
            );
        }

        $url = rtrim(config('gemini.base_url'), '/')
            .'/models/'.$model.':streamGenerateContent?alt=sse';

        $response = Http::withHeaders([
            'x-goog-api-key' => $key,
            'Accept' => 'text/event-stream',
        ])
            ->connectTimeout(10)
            ->timeout(config('gemini.timeout', 120))
            ->withOptions([
                'stream' => true,
                'read_timeout' => 120,
            ])
            ->post($url, $this->payload($messages));

        $body = $response->toPsrResponse()->getBody();

        try {
            if ($response->failed()) {
                throw new RuntimeException(
                    'Gemini streaming failed (HTTP '
                    .$response->status().').'
                );
            }

            $buffer = '';
            $completed = false;
            $hasText = false;
            $usage = [];

            while (true) {
                if (connection_aborted()) {
                    return;
                }

                $eof = $body->eof();

                if (! $eof) {
                    $chunk = $body->read(4096);

                    if ($chunk === '' && ! $body->eof()) {
                        throw new RuntimeException(
                            'Gemini stream stopped unexpectedly.'
                        );
                    }

                    $buffer .= $chunk;
                } else {
                    $buffer .= "\n\n";
                }

                $buffer = str_replace("\r\n", "\n", $buffer);

                while (($position = strpos($buffer, "\n\n")) !== false) {
                    $event = substr($buffer, 0, $position);
                    $buffer = substr($buffer, $position + 2);

                    $dataLines = [];

                    foreach (explode("\n", $event) as $line) {
                        if (str_starts_with($line, 'data:')) {
                            $dataLines[] = ltrim(substr($line, 5));
                        }
                    }

                    if ($dataLines === []) {
                        continue;
                    }

                    $json = implode("\n", $dataLines);

                    if ($json === '[DONE]') {
                        continue;
                    }

                    $data = json_decode(
                        $json,
                        true,
                        512,
                        JSON_THROW_ON_ERROR
                    );

                    if (! empty($data['error'])) {
                        throw new RuntimeException(
                            'Gemini returned a streaming error.'
                        );
                    }

                    $usage = array_replace(
                        $usage,
                        $data['usageMetadata'] ?? []
                    );

                    $model = $data['modelVersion'] ?? $model;

                    $candidate = $data['candidates'][0] ?? [];
                    $parts = $candidate['content']['parts'] ?? [];

                    foreach ($parts as $part) {
                        if ($part['thought'] ?? false) {
                            continue;
                        }

                        $text = $part['text'] ?? '';

                        if ($text !== '') {
                            $hasText = true;

                            yield [
                                'model' => $model,
                                'message' => [
                                    'role' => 'assistant',
                                    'content' => $text,
                                ],
                                'done' => false,
                            ];
                        }
                    }

                    $reason = $candidate['finishReason'] ?? null;

                    if ($reason !== null) {
                        if ($reason !== 'STOP') {
                            throw new RuntimeException(
                                'Gemini stream did not complete successfully.'
                            );
                        }

                        $completed = true;
                    }
                }

                if ($eof) {
                    break;
                }
            }

            if (! $completed || ! $hasText) {
                throw new RuntimeException(
                    'Gemini stream ended before a complete answer.'
                );
            }

            yield [
                'model' => $model,
                'message' => [
                    'role' => 'assistant',
                    'content' => '',
                ],
                'done' => true,
                'prompt_eval_count' => (int) (
                    $usage['promptTokenCount'] ?? 0
                ),
                'eval_count' => (int) (
                    $usage['candidatesTokenCount'] ?? 0
                ),
            ];
        } finally {
            $body->close();
        }
    }
}
