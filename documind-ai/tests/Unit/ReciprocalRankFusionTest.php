<?php

namespace Tests\Unit;

use App\Services\ReciprocalRankFusion;
use PHPUnit\Framework\TestCase;

class ReciprocalRankFusionTest extends TestCase
{
    public function test_results_are_deduplicated(): void
    {
        $service = new ReciprocalRankFusion();

        $results = $service->fuse([
            'semantic' => [
                ['chunk_id' => 1, 'similarity' => 0.9],
                ['chunk_id' => 2, 'similarity' => 0.8],
            ],
            'keyword' => [
                ['chunk_id' => 1, 'keyword_score' => 0.5],
                ['chunk_id' => 3, 'keyword_score' => 0.3],
            ],
        ]);

        $this->assertCount(3, $results);

        $this->assertSame(1, $results[0]['chunk_id']);
    }

    public function test_rrf_score_is_correct(): void
    {
        $results = (new ReciprocalRankFusion())->fuse([
            'semantic' => [
                ['chunk_id' => 1],
            ],
            'keyword' => [
                ['chunk_id' => 1],
            ],
        ], 60);

        $this->assertEqualsWithDelta(
            2 / 61,
            $results[0]['hybrid_score'],
            0.000001
        );
    }

    public function test_empty_rankings_return_empty_results(): void
    {
        $results = (new ReciprocalRankFusion())->fuse([
            'semantic' => [],
            'keyword' => [],
        ]);

        $this->assertEmpty($results);
    }

    public function test_keyword_only_result_is_preserved(): void
    {
        $results = (new ReciprocalRankFusion())->fuse([
            'semantic' => [],
            'keyword' => [
                ['chunk_id' => 5, 'keyword_score' => 0.8],
            ],
        ]);

        $this->assertCount(1, $results);

        $this->assertSame(5, $results[0]['chunk_id']);

        $this->assertNull(
            $results[0]['semantic_rank']
        );

        $this->assertSame(
            1,
            $results[0]['keyword_rank']
        );
    }

    public function test_duplicate_in_one_ranking_is_not_counted_twice(): void
    {
        $results = (new ReciprocalRankFusion())->fuse([
            'semantic' => [
                ['chunk_id' => 1],
                ['chunk_id' => 1],
            ],
            'keyword' => [],
        ]);

        $this->assertCount(1, $results);

        $this->assertEqualsWithDelta(
            1 / 61,
            $results[0]['hybrid_score'],
            0.000001
        );
    }
}
