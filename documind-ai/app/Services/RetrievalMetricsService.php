<?php

namespace App\Services;

class RetrievalMetricsService
{
    public function evaluate(
        array $retrievedSources,
        array $expectedSources,
        int $k = 5
    ): array {

        $k = max(1, $k);

        $expected = [];

        foreach ($expectedSources as $source) {

            $key = $this->sourceKey($source);

            $expected[$key] = true;
        }

        $retrieved = array_slice(
            $retrievedSources,
            0,
            $k
        );

        $matched = [];

        $firstRelevantRank = null;

        foreach ($retrieved as $index => $source) {

            $key = $this->sourceKey($source);

            if (!isset($expected[$key])) {
                continue;
            }

            if ($firstRelevantRank === null) {

                $firstRelevantRank = $index + 1;
            }

            // Count each relevant page only once.

            $matched[$key] = true;
        }

        $relevantRetrieved = count($matched);

        $expectedCount = count($expected);

        $precision = $relevantRetrieved / $k;

        $recall = $expectedCount > 0
            ? $relevantRetrieved / $expectedCount
            : null;

        $reciprocalRank = $firstRelevantRank !== null
            ? 1 / $firstRelevantRank
            : 0.0;

        $f1 = $recall !== null
            ? (
                ($precision + $recall) > 0
                    ? 2 * $precision * $recall
                        / ($precision + $recall)
                    : 0.0
            )
            : null;

        return [

            'top_k' => $k,

            'retrieved_count' => count($retrieved),

            'expected_count' => $expectedCount,

            'relevant_retrieved' => $relevantRetrieved,

            'precision' => $precision,

            'recall' => $recall,

            'reciprocal_rank' => $reciprocalRank,

            'first_relevant_rank' => $firstRelevantRank,

            'f1' => $f1,

            'hit' => $relevantRetrieved > 0,
        ];
    }

    private function sourceKey(array $source): string
    {
        return (int) $source['document_id']
            . ':'
            . (int) $source['page_number'];
    }

    public function aggregate(array $evaluations): array
    {
        $count = count($evaluations);

        $recalls = array_values(
            array_filter(
                array_column($evaluations, 'recall'),
                fn ($value) => $value !== null
            )
        );

        $f1Scores = array_values(
            array_filter(
                array_column($evaluations, 'f1'),
                fn ($value) => $value !== null
            )
        );

        return [

            'questions_count' => $count,

            'mean_precision' => $count > 0
                ? array_sum(
                    array_column($evaluations, 'precision')
                ) / $count
                : null,

            'mean_recall' => count($recalls) > 0
                ? array_sum($recalls) / count($recalls)
                : null,

            'mrr' => $count > 0
                ? array_sum(
                    array_column(
                        $evaluations,
                        'reciprocal_rank'
                    )
                ) / $count
                : null,

            'mean_f1' => count($f1Scores) > 0
                ? array_sum($f1Scores) / count($f1Scores)
                : null,

            'hit_rate' => $count > 0
                ? count(
                    array_filter(
                        $evaluations,
                        fn ($item) => $item['hit']
                    )
                ) / $count
                : null,
        ];
    }
}
