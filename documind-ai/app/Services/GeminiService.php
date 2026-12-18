<?php

namespace App\Services;

use App\Exceptions\GeminiChatException;
use App\Exceptions\GeminiRateLimitException;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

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
            throw GeminiChatException::fromHttp(
                $response->status(),
                $response->json('error.status')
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

    /**
     * Run a generation call with a small, bounded number of retries for
     * transient provider failures. Nothing is returned to the caller before
     * the call has succeeded, so a retry can never duplicate output.
     */
    public function generate(array $messages): array
    {
        $attempt = 0;

        while (true) {
            try {
                return $this->generateOnce($messages);
            } catch (Throwable $e) {
                $e = $this->classify($e);

                if (! $this->shouldRetry($e, ++$attempt)) {
                    $this->logFailure('generate', $e, $attempt);

                    throw $e;
                }

                $this->pause($e, $attempt);
            }
        }
    }

    private function generateOnce(array $messages): array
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
            throw GeminiChatException::fromFinishReason(
                (string) ($candidate['finishReason'] ?? 'UNKNOWN')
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
            throw new GeminiChatException(GeminiChatException::EMPTY);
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

    /**
     * Stream a generation. A transient failure is retried only while nothing
     * has been yielded yet, so the caller never sees duplicated text.
     */
    public function stream(array $messages): \Generator
    {
        $attempt = 0;

        while (true) {
            $started = false;

            try {
                foreach ($this->streamOnce($messages) as $event) {
                    $started = true;

                    yield $event;
                }

                return;
            } catch (Throwable $e) {
                $e = $this->classify($e);

                if ($started || ! $this->shouldRetry($e, ++$attempt)) {
                    $this->logFailure('stream', $e, $attempt, $started);

                    throw $e;
                }

                $this->pause($e, $attempt);
            }
        }
    }

    private function classify(Throwable $e): Throwable
    {
        if ($e instanceof GeminiChatException) {
            return $e;
        }

        if ($e instanceof GeminiRateLimitException) {
            return new GeminiChatException(
                GeminiChatException::RATE_LIMIT, 429, null, $e->retryAfter, $e
            );
        }

        if ($e instanceof ConnectionException || $e instanceof TransferException) {
            $timedOut = stripos($e->getMessage(), 'timed out') !== false;

            return new GeminiChatException(
                $timedOut ? GeminiChatException::TIMEOUT : GeminiChatException::NETWORK,
                null, null, null, $e
            );
        }

        return $e;
    }

    private function shouldRetry(Throwable $e, int $attempt): bool
    {
        if (! $e instanceof GeminiChatException || ! $e->retryable()) {
            return false;
        }

        if ($attempt > (int) config('gemini.chat_retries', 2)) {
            return false;
        }

        // A long provider back-off is not worth blocking a web request for.
        return $e->retryAfter === null
            || $e->retryAfter <= (int) config('gemini.chat_retry_max_wait', 8);
    }

    private function pause(GeminiChatException $e, int $attempt): void
    {
        $base = (int) config('gemini.chat_retry_base_ms', 800);
        $wait = $e->retryAfter !== null
            ? $e->retryAfter * 1000
            : $base * (2 ** ($attempt - 1));

        $wait = (int) min($wait, (int) config('gemini.chat_retry_max_wait', 8) * 1000);

        if ($wait > 0) {
            usleep(($wait + random_int(0, (int) ($base / 2))) * 1000);
        }
    }

    /** Ids, codes and counters only: never prompts, answers or provider text. */
    private function logFailure(
        string $operation,
        Throwable $e,
        int $attempt,
        bool $started = false
    ): void {
        Log::warning('gemini.chat_failed', [
            'operation' => $operation,
            'attempt' => $attempt,
            'after_output' => $started,
            'model' => config('gemini.chat_model'),
            'error' => $e instanceof GeminiChatException
                ? $e->context()
                : ['kind' => 'unclassified', 'class' => $e::class],
        ]);
    }

    private function streamOnce(array $messages): \Generator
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
                throw GeminiChatException::fromHttp(
                    $response->status(),
                    $this->errorStatus($response),
                    (int) $response->header('Retry-After') ?: null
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
                        throw new GeminiChatException(
                            GeminiChatException::INTERRUPTED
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

                    $data = json_decode($json, true);

                    if (! is_array($data)) {
                        throw new GeminiChatException(
                            GeminiChatException::INTERRUPTED
                        );
                    }

                    if (! empty($data['error'])) {
                        throw GeminiChatException::fromStreamError(
                            is_array($data['error']) ? $data['error'] : []
                        );
                    }

                    if (! empty($data['promptFeedback']['blockReason'])) {
                        throw GeminiChatException::fromFinishReason('SAFETY');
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
                            throw GeminiChatException::fromFinishReason(
                                (string) $reason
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
                throw new GeminiChatException(
                    $completed
                        ? GeminiChatException::EMPTY
                        : GeminiChatException::INTERRUPTED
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

    private function errorStatus($response): ?string
    {
        try {
            $status = $response->json('error.status');
        } catch (Throwable) {
            return null;
        }

        return is_string($status) ? $status : null;
    }
}
