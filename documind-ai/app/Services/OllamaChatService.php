<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class OllamaChatService
{
    public function generate(array $messages): array
    {
        $model = config('services.ollama.chat_model');

        $response = Http::acceptJson()
            ->connectTimeout(10)
            ->timeout(
                config('services.ollama.chat_timeout', 180)
            )
            ->post(
                rtrim(
                    config('services.ollama.base_url'),
                    '/'
                ) . '/api/chat',
                [
                    'model' => $model,
                    'messages' => $messages,
                    'stream' => false,

                    'options' => [
                        'temperature' => 0.1,
                        'num_ctx' => 2048,
                        'num_predict' => 150,
                    ],
                ]
            )
            ->throw();

        $answer = $response->json('message.content');

        if (!is_string($answer) || trim($answer) === '') {
            throw new RuntimeException(
                'AI returned an empty response.'
            );
        }

        return [
            'answer' => trim($answer),

            'model' => $model,

            'input_tokens' => (int) $response->json(
                'prompt_eval_count',
                0
            ),

            'output_tokens' => (int) $response->json(
                'eval_count',
                0
            ),
        ];
    }
}
