<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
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
            return app(GeminiService::class)->embedBatch(
                $texts,
                'RETRIEVAL_DOCUMENT'
            );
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

    /**
     * Embed a search question.
     *
     * With a workspace id the vector is kept for a few minutes, so one question
     * that searches several documents is embedded once. The workspace id is part
     * of the key: a question is never reused across workspaces.
     */
    public function generateQuery(string $query, ?int $organizationId = null): array
    {
        $seconds = (int) config('gemini.embedding.query_cache_seconds');

        if ($organizationId === null || $seconds <= 0) {
            return $this->embedQuery($query);
        }

        $provider = config('gemini.provider');
        $model = config('services.ollama.embedding_model');
        $key = 'query-embedding:'.hash('sha256', implode('|', [
            $provider, $model, $organizationId, $query,
        ]));

        return Cache::remember($key, $seconds, fn () => $this->embedQuery($query));
    }

    private function embedQuery(string $query): array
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
