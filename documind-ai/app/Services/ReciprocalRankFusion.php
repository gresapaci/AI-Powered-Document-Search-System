<?php

namespace App\Services;

use InvalidArgumentException;

class ReciprocalRankFusion
{
    public function fuse(
        array $rankings,
        int $k = 60
    ): array {

        if ($k < 1) {
            throw new InvalidArgumentException(
                'RRF constant must be positive.'
            );
        }

        $merged = [];

        foreach ($rankings as $method => $results) {

            $seen = [];

            foreach (array_values($results) as $index => $item) {

                $id = $item['chunk_id'];

                if (isset($seen[$id])) {
                    continue;
                }

                $seen[$id] = true;

                $rank = $index + 1;

                if (! isset($merged[$id])) {

                    $merged[$id] = array_merge(
                        $item,
                        [
                            'similarity' => null,
                            'keyword_score' => null,
                            'semantic_rank' => null,
                            'keyword_rank' => null,
                            'hybrid_score' => 0,
                        ]
                    );
                }

                $merged[$id]['hybrid_score'] +=
                    1 / ($k + $rank);

                if ($method === 'semantic') {

                    $merged[$id]['similarity'] =
                        $item['similarity'] ?? null;

                    $merged[$id]['semantic_rank'] =
                        $rank;
                }

                if ($method === 'keyword') {

                    $merged[$id]['keyword_score'] =
                        $item['keyword_score'] ?? null;

                    $merged[$id]['keyword_rank'] =
                        $rank;
                }
            }
        }

        $results = array_values($merged);

        usort($results, function ($a, $b) {

            $comparison =
                $b['hybrid_score']
                <=>
                $a['hybrid_score'];

            return $comparison !== 0
                ? $comparison
                : $a['chunk_id'] <=> $b['chunk_id'];
        });

        return $results;
    }
}
