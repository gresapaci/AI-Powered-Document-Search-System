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

        $apiKey = config('services.openai.key');

        if (!$apiKey) {
            throw new RuntimeException(
                'OpenAI API key is missing.'
            );
        }

        $dimensions = config(
            'services.openai.embedding_dimensions'
        );

        if ($dimensions !== 1024) {
            throw new RuntimeException(
                'Embedding dimensions must match database schema.'
            );
        }

        $response = Http::withToken($apiKey)
            ->acceptJson()
            ->connectTimeout(10)
            ->timeout(45)
            ->post(
                'https://api.openai.com/v1/embeddings',
                [
                    'model' => config(
                        'services.openai.embedding_model'
                    ),

                    'input' => $texts,

                    'dimensions' => $dimensions,

                    'encoding_format' => 'float',
                ]
            )
            ->throw();

        $data = $response->json('data');

        if (
            !is_array($data) ||
            count($data) !== count($texts)
        ) {
            throw new RuntimeException(
                'Invalid embedding response.'
            );
        }

        $embeddings = [];

        foreach ($data as $item) {

            $index = $item['index'] ?? null;
            $vector = $item['embedding'] ?? [];

            if (
                !is_int($index) ||
                $index < 0 ||
                $index >= count($texts) ||
                isset($embeddings[$index]) ||
                count($vector) !== $dimensions
            ) {
                throw new RuntimeException(
                    'Invalid embedding vector.'
                );
            }

            foreach ($vector as $value) {
                if (
                    !is_numeric($value) ||
                    !is_finite((float) $value)
                ) {
                    throw new RuntimeException(
                        'Invalid vector value.'
                    );
                }
            }

            $embeddings[$index] = $vector;
        }

        ksort($embeddings);

        return [
            'embeddings' => array_values($embeddings),

            'tokens' => (int) $response->json(
                'usage.total_tokens',
                0
            ),
        ];
    }

    public function generateSingle(string $text): array
    {
        $result = $this->generate([$text]);

        return $result['embeddings'][0];
    }

    public function cosineSimilarity(array $a, array $b): float
    {
        if (empty($a) || count($a) !== count($b)) {
            throw new RuntimeException(
                'Vectors must be non-empty and the same size.'
            );
        }

        $dot = 0;
        $normA = 0;
        $normB = 0;

        foreach ($a as $i => $value) {

            $dot += $value * $b[$i];

            $normA += $value ** 2;

            $normB += $b[$i] ** 2;
        }

        // A zero vector has no direction; avoid dividing by zero.
        if ($normA == 0 || $normB == 0) {
            return 0.0;
        }

        return $dot / (
            sqrt($normA) * sqrt($normB)
        );
    }
}
