<?php

namespace Tests\Unit;

use App\Services\RetrievalMetricsService;
use PHPUnit\Framework\TestCase;

class RetrievalMetricsServiceTest extends TestCase
{
    private function source(
        int $documentId,
        int $page = 1
    ): array {

        return [
            'document_id' => $documentId,
            'page_number' => $page,
        ];
    }

    public function test_perfect_retrieval(): void
    {
        $service = new RetrievalMetricsService();

        $sources = [
            $this->source(1),
            $this->source(2),
            $this->source(3),
        ];

        $result = $service->evaluate(
            $sources,
            $sources,
            3
        );

        $this->assertEquals(
            1.0,
            $result['precision']
        );

        $this->assertEquals(
            1.0,
            $result['recall']
        );

        $this->assertEquals(
            1.0,
            $result['reciprocal_rank']
        );

        $this->assertEquals(
            1.0,
            $result['f1']
        );

        $this->assertTrue(
            $result['hit']
        );
    }

    public function test_partial_retrieval(): void
    {
        $service = new RetrievalMetricsService();

        $expected = [
            $this->source(1),
            $this->source(2),
            $this->source(3),
        ];

        $retrieved = [
            $this->source(1),
            $this->source(4),
            $this->source(2),
            $this->source(5),
            $this->source(6),
        ];

        $result = $service->evaluate(
            $retrieved,
            $expected,
            5
        );

        $this->assertEqualsWithDelta(
            0.4,
            $result['precision'],
            0.000001
        );

        $this->assertEqualsWithDelta(
            2 / 3,
            $result['recall'],
            0.000001
        );

        $this->assertEqualsWithDelta(
            0.5,
            $result['f1'],
            0.000001
        );
    }

    public function test_no_matching_sources(): void
    {
        $service = new RetrievalMetricsService();

        $result = $service->evaluate(
            [$this->source(2)],
            [$this->source(1)],
            5
        );

        $this->assertEquals(
            0.0,
            $result['precision']
        );

        $this->assertEquals(
            0.0,
            $result['recall']
        );

        $this->assertEquals(
            0.0,
            $result['reciprocal_rank']
        );

        $this->assertFalse(
            $result['hit']
        );
    }

    public function test_reciprocal_rank_is_correct(): void
    {
        $service = new RetrievalMetricsService();

        $result = $service->evaluate(
            [
                $this->source(4),
                $this->source(5),
                $this->source(1),
            ],
            [$this->source(1)],
            3
        );

        $this->assertSame(
            3,
            $result['first_relevant_rank']
        );

        $this->assertEqualsWithDelta(
            1 / 3,
            $result['reciprocal_rank'],
            0.000001
        );
    }

    public function test_duplicate_pages_are_not_counted_twice(): void
    {
        $service = new RetrievalMetricsService();

        $result = $service->evaluate(
            [
                $this->source(1, 2),
                $this->source(1, 2),
                $this->source(2, 3),
            ],
            [
                $this->source(1, 2),
                $this->source(2, 3),
            ],
            3
        );

        $this->assertSame(
            2,
            $result['relevant_retrieved']
        );

        $this->assertEqualsWithDelta(
            1.0,
            $result['recall'],
            0.000001
        );

        $this->assertEqualsWithDelta(
            2 / 3,
            $result['precision'],
            0.000001
        );
    }

    public function test_results_outside_top_k_are_excluded(): void
    {
        $service = new RetrievalMetricsService();

        $result = $service->evaluate(
            [
                $this->source(2),
                $this->source(3),
                $this->source(4),
                $this->source(1),
            ],
            [$this->source(1)],
            3
        );

        $this->assertSame(
            3,
            $result['retrieved_count']
        );

        $this->assertEquals(
            0.0,
            $result['recall']
        );
    }

    public function test_empty_expected_sources_have_no_recall(): void
    {
        $service = new RetrievalMetricsService();

        $result = $service->evaluate(
            [$this->source(1)],
            [],
            5
        );

        $this->assertNull(
            $result['recall']
        );

        $this->assertNull(
            $result['f1']
        );
    }

    public function test_aggregate_metrics_are_correct(): void
    {
        $service = new RetrievalMetricsService();

        $first = $service->evaluate(
            [
                $this->source(1),
                $this->source(2),
            ],
            [
                $this->source(1),
                $this->source(2),
            ],
            2
        );

        $second = $service->evaluate(
            [
                $this->source(3),
                $this->source(1),
            ],
            [
                $this->source(1),
                $this->source(2),
            ],
            2
        );

        $summary = $service->aggregate([
            $first,
            $second,
        ]);

        $this->assertSame(
            2,
            $summary['questions_count']
        );

        $this->assertEqualsWithDelta(
            0.75,
            $summary['mean_precision'],
            0.000001
        );

        $this->assertEqualsWithDelta(
            0.75,
            $summary['mean_recall'],
            0.000001
        );

        $this->assertEqualsWithDelta(
            0.75,
            $summary['mrr'],
            0.000001
        );

        $this->assertEqualsWithDelta(
            1.0,
            $summary['hit_rate'],
            0.000001
        );
    }
}
