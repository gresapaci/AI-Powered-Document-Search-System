<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class EmbeddingService
{
    public function generate(array $texts): array
    {
        $texts = array_values($texts);

        if (empty($texts)) {
            return [
                'embeddings' => [],
                'tokens' => 0,
            ];
        }

        if (config('gemini.provider') === 'gemini') {
            $gemini = app(GeminiService::class);

            $embeddings = [];

            foreach ($texts as $text) {
                $embeddings[] = $gemini->embed(
                    $text,
                    'RETRIEVAL_DOCUMENT'
                );
            }

            return [
                'embeddings' => $embeddings,
                'tokens' => 0,
            ];
        }

        $model = config(
            'services.ollama.embedding_model'
        );

        $dimensions = config(
            'services.ollama.embedding_dimensions'
        );

        $response = Http::acceptJson()
            ->connectTimeout(10)
            ->timeout(120)
            ->post(
                rtrim(
                    config('services.ollama.base_url'),
                    '/'
                ).'/api/embed',
                [
                    'model' => $model,
                    'input' => $texts,
                    'truncate' => false,
                ]
            )
            ->throw();

        $embeddings = $response->json('embeddings');

        if (
            ! is_array($embeddings) ||
            count($embeddings) !== count($texts)
        ) {
            throw new RuntimeException(
                'Invalid embedding response.'
            );
        }

        foreach ($embeddings as $vector) {

            if (
                ! is_array($vector) ||
                count($vector) !== $dimensions ||
                $dimensions !== 1024
            ) {
                throw new RuntimeException(
                    'Invalid embedding dimensions.'
                );
            }

            foreach ($vector as $value) {
                if (
                    ! is_numeric($value) ||
                    ! is_finite((float) $value)
                ) {
                    throw new RuntimeException(
                        'Invalid vector value.'
                    );
                }
            }
        }

        return [
            'embeddings' => $embeddings,
            'tokens' => (int) $response->json(
                'prompt_eval_count',
                0
            ),
        ];
    }

    public function generateSingle(string $text): array
    {
        $result = $this->generate([$text]);

        return $result['embeddings'][0];
    }

    public function generateQuery(string $query): array
    {
        if (config('gemini.provider') === 'gemini') {
            return app(GeminiService::class)->embed(
                $query,
                'RETRIEVAL_QUERY'
            );
        }

        return $this->generateSingle(
            'Represent this sentence for searching relevant passages: '
            .$query
        );
    }
}
