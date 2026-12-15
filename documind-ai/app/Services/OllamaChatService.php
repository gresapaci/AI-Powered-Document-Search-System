<?php

namespace App\Services;

use App\Support\ChatModelChoice;
use Generator;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class OllamaChatService
{
    private function endpoint(): string
    {
        return rtrim(
            config('services.ollama.base_url'),
            '/'
        ).'/api/chat';
    }

    private function payload(
        array $messages,
        bool $stream
    ): array {

        return [
            'model' => app(ChatModelChoice::class)->model
                ?? config('services.ollama.chat_model'),

            'messages' => $messages,

            'stream' => $stream,

            'options' => [
                'temperature' => 0.1,
                'num_ctx' => 4096,
                'num_predict' => 512,
            ],
        ];
    }

    /**
     * Existing non-streaming generation.
     */
    public function generate(array $messages): array
    {
        if (config('gemini.provider') === 'gemini') {
            return app(GeminiService::class)->generate($messages);
        }
        $response = Http::timeout(
            config('services.ollama.chat_timeout', 180)
        )
            ->connectTimeout(10)
            ->post(
                $this->endpoint(),
                $this->payload($messages, false)
            )
            ->throw()
            ->json();

        $answer = trim(
            $response['message']['content'] ?? ''
        );

        if ($answer === '') {
            throw new RuntimeException(
                'Ollama returned an empty answer.'
            );
        }

        return [
            'answer' => $answer,

            'model' => $response['model']
                ?? config('services.ollama.chat_model'),

            'input_tokens' => $response['prompt_eval_count'] ?? 0,

            'output_tokens' => $response['eval_count'] ?? 0,
        ];
    }

    /**
     * Real-time Ollama streaming.
     */
    public function stream(array $messages): Generator
    {
        if (config('gemini.provider') === 'gemini') {
            yield from app(GeminiService::class)->stream($messages);

            return;
        }

        $response = Http::timeout(
            config('services.ollama.chat_timeout', 180)
        )
            ->connectTimeout(10)
            ->withOptions([
                'stream' => true,
                'read_timeout' => 180,
            ])
            ->post(
                $this->endpoint(),
                $this->payload($messages, true)
            )
            ->throw();

        $body = $response
            ->toPsrResponse()
            ->getBody();

        $buffer = '';

        try {

            while (! $body->eof()) {

                if (connection_aborted()) {
                    return;
                }

                $chunk = $body->read(1024);

                if ($chunk === '') {

                    if ($body->eof()) {
                        break;
                    }

                    throw new RuntimeException(
                        'Ollama stream stopped unexpectedly.'
                    );
                }

                $buffer .= $chunk;

                while (
                    ($position = strpos($buffer, "\n"))
                    !== false
                ) {

                    $line = trim(
                        substr($buffer, 0, $position)
                    );

                    $buffer = substr(
                        $buffer,
                        $position + 1
                    );

                    if ($line === '') {
                        continue;
                    }

                    $data = json_decode(
                        $line,
                        true,
                        512,
                        JSON_THROW_ON_ERROR
                    );

                    if (! empty($data['error'])) {
                        throw new RuntimeException(
                            $data['error']
                        );
                    }

                    yield $data;

                    if (($data['done'] ?? false) === true) {
                        return;
                    }
                }
            }

            if (trim($buffer) !== '') {

                $data = json_decode(
                    trim($buffer),
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );

                if (! empty($data['error'])) {
                    throw new RuntimeException(
                        $data['error']
                    );
                }

                yield $data;

                if (($data['done'] ?? false) === true) {
                    return;
                }
            }

            throw new RuntimeException(
                'Ollama stream ended before completion.'
            );

        } finally {

            $body->close();

        }
    }
}
