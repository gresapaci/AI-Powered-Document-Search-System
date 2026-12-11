<?php

namespace Tests\Unit;

use App\Services\RegressionEvaluationService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class RegressionEvaluationServiceTest extends TestCase
{
    private function rules(): array
    {
        return [
            'mean_recall' => [
                'direction' => 'higher',
                'tolerance' => 0.05,
            ],

            'mrr' => [
                'direction' => 'higher',
                'tolerance' => 0.05,
            ],
        ];
    }

    private function baselineReport(): array
    {
        return [
            'organization_id' => 1,

            'dataset_hash' => 'test-dataset-hash',

            'top_k' => 5,

            'embedding_model' => 'mxbai-embed-large',

            'mode' => 'hybrid',

            'summary' => [
                'questions_count' => 15,
                'mean_recall' => 1.0,
                'mrr' => 0.9,
            ],
        ];
    }

    public function test_identical_metrics_pass(): void
    {
        $service = new RegressionEvaluationService();

        $metrics = [
            'mean_recall' => 1.0,
            'mrr' => 0.9,
        ];

        $result = $service->compare(
            $metrics,
            $metrics,
            $this->rules()
        );

        $this->assertTrue($result['passed']);

        $this->assertSame(
            2,
            $result['passed_count']
        );
    }

    public function test_improved_metrics_pass(): void
    {
        $service = new RegressionEvaluationService();

        $result = $service->compare(
            [
                'mean_recall' => 0.8,
                'mrr' => 0.7,
            ],
            [
                'mean_recall' => 0.9,
                'mrr' => 0.85,
            ],
            $this->rules()
        );

        $this->assertTrue($result['passed']);
    }

    public function test_small_regression_within_tolerance_passes(): void
    {
        $service = new RegressionEvaluationService();

        $result = $service->compare(
            [
                'mean_recall' => 1.0,
                'mrr' => 0.9,
            ],
            [
                'mean_recall' => 0.97,
                'mrr' => 0.87,
            ],
            $this->rules()
        );

        $this->assertTrue($result['passed']);
    }

    public function test_regression_beyond_tolerance_fails(): void
    {
        $service = new RegressionEvaluationService();

        $result = $service->compare(
            [
                'mean_recall' => 1.0,
                'mrr' => 0.9,
            ],
            [
                'mean_recall' => 0.8,
                'mrr' => 0.9,
            ],
            $this->rules()
        );

        $this->assertFalse($result['passed']);

        $this->assertSame(
            'FAIL',
            $result['metrics']['mean_recall']['status']
        );

        $this->assertSame(
            1,
            $result['failed_count']
        );
    }

    public function test_exact_tolerance_boundary_passes(): void
    {
        $service = new RegressionEvaluationService();

        $result = $service->compare(
            [
                'mean_recall' => 1.0,
                'mrr' => 0.9,
            ],
            [
                'mean_recall' => 0.95,
                'mrr' => 0.85,
            ],
            $this->rules()
        );

        $this->assertTrue($result['passed']);
    }

    public function test_lower_error_count_is_an_improvement(): void
    {
        $service = new RegressionEvaluationService();

        $result = $service->compare(
            ['error_count' => 2],
            ['error_count' => 0],
            [
                'error_count' => [
                    'direction' => 'lower',
                    'tolerance' => 0,
                ],
            ]
        );

        $this->assertTrue($result['passed']);
    }

    public function test_new_errors_fail_regression(): void
    {
        $service = new RegressionEvaluationService();

        $result = $service->compare(
            ['error_count' => 0],
            ['error_count' => 1],
            [
                'error_count' => [
                    'direction' => 'lower',
                    'tolerance' => 0,
                    'maximum' => 0,
                ],
            ]
        );

        $this->assertFalse($result['passed']);
    }

    public function test_nullable_metrics_can_be_skipped(): void
    {
        $service = new RegressionEvaluationService();

        $result = $service->compare(
            [
                'mean_citation_relevance' => null,
                'abstention_accuracy' => 1.0,
            ],
            [
                'mean_citation_relevance' => null,
                'abstention_accuracy' => 1.0,
            ],
            [
                'mean_citation_relevance' => [
                    'direction' => 'higher',
                    'tolerance' => 0.05,
                    'nullable' => true,
                ],

                'abstention_accuracy' => [
                    'direction' => 'higher',
                    'tolerance' => 0.05,
                ],
            ]
        );

        $this->assertTrue($result['passed']);

        $this->assertSame(
            1,
            $result['skipped_count']
        );
    }

    public function test_metric_becoming_unavailable_fails(): void
    {
        $service = new RegressionEvaluationService();

        $result = $service->compare(
            ['citation_validity' => 1.0],
            ['citation_validity' => null],
            [
                'citation_validity' => [
                    'direction' => 'higher',
                    'tolerance' => 0.05,
                    'nullable' => true,
                ],
            ]
        );

        $this->assertFalse($result['passed']);
    }

    public function test_missing_metric_is_rejected(): void
    {
        $service = new RegressionEvaluationService();

        $this->expectException(
            InvalidArgumentException::class
        );

        $service->compare(
            [
                'mean_recall' => 1.0,
                'mrr' => 0.9,
            ],
            [
                'mean_recall' => 1.0,
            ],
            $this->rules()
        );
    }

    public function test_compatible_reports_are_accepted(): void
    {
        $service = new RegressionEvaluationService();

        $report = $this->baselineReport();

        $service->validateCompatibility(
            $report,
            $report,
            'retrieval'
        );

        $this->expectNotToPerformAssertions();
    }

    public function test_different_datasets_are_rejected(): void
    {
        $service = new RegressionEvaluationService();

        $baseline = $this->baselineReport();

        $current = $baseline;

        $current['dataset_hash'] =
            'different-dataset-hash';

        $this->expectException(
            InvalidArgumentException::class
        );

        $service->validateCompatibility(
            $baseline,
            $current,
            'retrieval'
        );
    }

    public function test_different_top_k_is_rejected(): void
    {
        $service = new RegressionEvaluationService();

        $baseline = $this->baselineReport();

        $current = $baseline;

        $current['top_k'] = 3;

        $this->expectException(
            InvalidArgumentException::class
        );

        $service->validateCompatibility(
            $baseline,
            $current,
            'retrieval'
        );
    }

    public function test_different_embedding_model_is_rejected(): void
    {
        $service = new RegressionEvaluationService();

        $baseline = $this->baselineReport();

        $current = $baseline;

        $current['embedding_model'] =
            'different-model';

        $this->expectException(
            InvalidArgumentException::class
        );

        $service->validateCompatibility(
            $baseline,
            $current,
            'retrieval'
        );
    }

    public function test_latency_regression_generates_warning(): void
    {
        $service = new RegressionEvaluationService();

        $result = $service->compareLatency(
            200,
            300,
            0.25
        );

        $this->assertSame(
            'WARNING',
            $result['status']
        );

        $this->assertEqualsWithDelta(
            0.5,
            $result['relative_change'],
            0.000001
        );
    }

    public function test_latency_within_tolerance_passes(): void
    {
        $service = new RegressionEvaluationService();

        $result = $service->compareLatency(
            200,
            220,
            0.25
        );

        $this->assertSame(
            'PASS',
            $result['status']
        );
    }

    public function test_incomplete_answer_report_is_rejected(): void
    {
        $service = new RegressionEvaluationService();

        $baseline = $this->baselineReport();

        $baseline['chat_model'] = 'test-chat-model';

        $baseline['summary']['completed_count'] = 15;

        $baseline['summary']['error_count'] = 0;

        $current = $baseline;

        $current['summary']['completed_count'] = 14;

        $current['summary']['error_count'] = 1;

        $this->expectException(
            InvalidArgumentException::class
        );

        $service->validateCompatibility(
            $baseline,
            $current,
            'answers'
        );
    }

    public function test_all_skipped_metrics_do_not_pass(): void
    {
        $service = new RegressionEvaluationService();

        $result = $service->compare(
            ['citation_validity' => null],
            ['citation_validity' => null],
            [
                'citation_validity' => [
                    'direction' => 'higher',
                    'tolerance' => 0.05,
                    'nullable' => true,
                ],
            ]
        );

        $this->assertFalse($result['passed']);

        $this->assertSame(
            1,
            $result['skipped_count']
        );
    }
}
