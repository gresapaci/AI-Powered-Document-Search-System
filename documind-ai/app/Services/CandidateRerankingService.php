<?php

namespace App\Services;

class CandidateRerankingService
{
    private const HYBRID_WEIGHT = 0.70;

    private const KEYWORD_WEIGHT = 0.30;

    private const DUPLICATE_THRESHOLD = 0.85;

    private const STOP_WORDS = [
        'the', 'a', 'an', 'is', 'are',
        'was', 'were', 'of', 'to', 'in',
        'on', 'for', 'and', 'or', 'it',
        'this', 'that', 'what', 'which',
        'who', 'how', 'do', 'does',
        'my', 'your', 'me', 'be', 'can',
        'please', 'about', 'with', 'from',
    ];

    public function rerank(
        string $query,
        array $candidates,
        int $limit = 5
    ): array {

        if (empty($candidates)) {
            return [];
        }

        $limit = max(1, min(20, $limit));

        $queryTokens = $this->tokenize($query);

        $maxHybridScore = max(
            0.000001,
            max(array_map(
                fn ($candidate) =>
                    (float) ($candidate['hybrid_score'] ?? 0),
                $candidates
            ))
        );

        $ranked = [];

        foreach ($candidates as $candidate) {

            $contentTokens = $this->tokenize(
                $candidate['content'] ?? '',
                false
            );

            $normalizedHybridScore = max(
                0,
                min(
                    1,
                    ($candidate['hybrid_score'] ?? 0)
                    / $maxHybridScore
                )
            );

            $keywordCoverage = $this->keywordCoverage(
                $queryTokens,
                $contentTokens
            );

            $rerankScore =

                self::HYBRID_WEIGHT
                * $normalizedHybridScore

                +

                self::KEYWORD_WEIGHT
                * $keywordCoverage;

            $candidate['normalized_hybrid_score'] =
                round($normalizedHybridScore, 6);

            $candidate['keyword_coverage'] =
                round($keywordCoverage, 6);

            $candidate['rerank_score'] =
                round($rerankScore, 6);

            $ranked[] = $candidate;
        }

        usort($ranked, function ($a, $b) {

            $comparison =
                $b['rerank_score']
                <=>
                $a['rerank_score'];

            if ($comparison !== 0) {
                return $comparison;
            }

            return $a['chunk_id'] <=> $b['chunk_id'];
        });

        $selected = [];

        foreach ($ranked as $candidate) {

            if ($this->isDuplicate(
                $candidate,
                $selected
            )) {
                continue;
            }

            $candidate['rerank_position'] =
                count($selected) + 1;

            $selected[] = $candidate;

            if (count($selected) >= $limit) {
                break;
            }
        }

        return $selected;
    }

    private function tokenize(
        string $text,
        bool $removeStopWords = true
    ): array {

        $text = mb_strtolower($text);

        $tokens = preg_split(
            '/[^\p{L}\p{N}]+/u',
            $text,
            -1,
            PREG_SPLIT_NO_EMPTY
        ) ?: [];

        if ($removeStopWords) {

            $tokens = array_filter(
                $tokens,
                fn ($token) => !in_array(
                    $token,
                    self::STOP_WORDS,
                    true
                )
            );
        }

        return array_values(
            array_unique($tokens)
        );
    }

    private function keywordCoverage(
        array $queryTokens,
        array $contentTokens
    ): float {

        if (empty($queryTokens)) {
            return 0.0;
        }

        $matches = array_intersect(
            $queryTokens,
            $contentTokens
        );

        return count($matches)
            / count($queryTokens);
    }

    private function isDuplicate(
        array $candidate,
        array $selected
    ): bool {

        foreach ($selected as $existing) {

            if (
                $candidate['chunk_id']
                === $existing['chunk_id']
            ) {
                return true;
            }

            // Preserve independent document sources.

            if (
                $candidate['document_id']
                !== $existing['document_id']
            ) {
                continue;
            }

            $similarity = $this->jaccardSimilarity(
                $candidate['content'],
                $existing['content']
            );

            if (
                $similarity
                >= self::DUPLICATE_THRESHOLD
            ) {
                return true;
            }
        }

        return false;
    }

    private function jaccardSimilarity(
        string $first,
        string $second
    ): float {

        $firstTokens = $this->tokenize(
            $first,
            false
        );

        $secondTokens = $this->tokenize(
            $second,
            false
        );

        $intersection = array_intersect(
            $firstTokens,
            $secondTokens
        );

        $union = array_unique(
            array_merge(
                $firstTokens,
                $secondTokens
            )
        );

        if (empty($union)) {
            return 0.0;
        }

        return count($intersection)
            / count($union);
    }
}
