<?php

namespace Tests\Unit;

use App\Services\DocumentComparisonService;
use PHPUnit\Framework\TestCase;

class DocumentComparisonTest extends TestCase
{
    private function source(
        int $number,
        int $documentId,
        string $content
    ): array {
        return [
            'source_number' => $number,
            'document_id' => $documentId,
            'title' => 'Document '.$documentId,
            'page_number' => 1,
            'content' => $content,
        ];
    }

    public function test_structures_comparison_groups(): void
    {
        $service = new DocumentComparisonService;

        $result = $service->analyze(
            "DIFFERENCE: Price is 100 euros [1] versus 150 euros [2].\n"
            .'SIMILARITY: Both last 12 months [1] [2].',
            [
                $this->source(
                    1,
                    10,
                    '100 euros. 12 months.'
                ),
                $this->source(
                    2,
                    20,
                    '150 euros. 12 months.'
                ),
            ],
            [10, 20]
        );

        $this->assertTrue(
            $result['structured']
        );

        $this->assertCount(
            1,
            $result['groups']['differences']
        );

        $this->assertCount(
            1,
            $result['groups']['similarities']
        );

        $this->assertSame(
            2,
            $result['points_count']
        );
    }

    public function test_counts_unique_cited_documents(): void
    {
        $service = new DocumentComparisonService;

        $result = $service->analyze(
            'DIFFERENCE: First costs 100 euros [1] [2] '
            .'while second costs 150 euros [3].',
            [
                $this->source(1, 10, '100 euros'),
                $this->source(2, 10, '100 euros'),
                $this->source(3, 20, '150 euros'),
            ],
            [10, 20]
        );

        $this->assertSame(
            2,
            $result['cited_documents']
        );

        $this->assertTrue(
            $result['coverage_complete']
        );
    }

    public function test_detects_missing_document_coverage(): void
    {
        $service = new DocumentComparisonService;

        $result = $service->analyze(
            'DIFFERENCE: A costs 100 euros [1] '
            .'while B costs 150 euros [2].',
            [
                $this->source(1, 10, '100 euros'),
                $this->source(2, 20, '150 euros'),
            ],
            [10, 20, 30]
        );

        $this->assertTrue(
            $result['structured']
        );

        $this->assertFalse(
            $result['coverage_complete']
        );

        $this->assertSame(
            [30],
            $result['missing_document_ids']
        );
    }

    public function test_rejects_unknown_citations(): void
    {
        $service = new DocumentComparisonService;

        $result = $service->analyze(
            'DIFFERENCE: Unsupported comparison [99].',
            [
                $this->source(1, 10, 'Actual content'),
            ],
            [10, 20]
        );

        $this->assertFalse(
            $result['structured']
        );

        $this->assertSame(
            [99],
            $result['invalid_citations']
        );
    }

    public function test_falls_back_for_unstructured_answers(): void
    {
        $service = new DocumentComparisonService;

        $result = $service->analyze(
            'Document A costs 100 euros [1]. '
            .'Document B costs 150 euros [2].',
            [
                $this->source(1, 10, '100 euros'),
                $this->source(2, 20, '150 euros'),
            ],
            [10, 20]
        );

        $this->assertFalse(
            $result['structured']
        );

        $this->assertTrue(
            $result['coverage_complete']
        );
    }

    public function test_difference_requires_two_documents(): void
    {
        $service = new DocumentComparisonService;

        $result = $service->analyze(
            'DIFFERENCE: Price is 100 euros [1].',
            [
                $this->source(1, 10, '100 euros'),
            ],
            [10, 20]
        );

        $this->assertFalse(
            $result['structured']
        );

        $this->assertSame(
            [20],
            $result['missing_document_ids']
        );
    }

    public function test_supports_missing_information_group(): void
    {
        $service = new DocumentComparisonService;

        $result = $service->analyze(
            'MISSING: A specifies a 12-month term [1]. '
            .'No corresponding term was found for B.',
            [
                $this->source(1, 10, '12 months'),
            ],
            [10, 20]
        );

        $this->assertTrue(
            $result['structured']
        );

        $this->assertCount(
            1,
            $result['groups']['missing']
        );

        $this->assertFalse(
            $result['coverage_complete']
        );
    }

    public function test_does_not_structure_out_of_scope_sources(): void
    {
        $service = new DocumentComparisonService;

        $result = $service->analyze(
            'DIFFERENCE: A costs 100 euros [1] '
            .'and another document costs 200 euros [2].',
            [
                $this->source(1, 10, '100 euros'),
                $this->source(2, 99, '200 euros'),
            ],
            [10, 20]
        );

        $this->assertFalse(
            $result['structured']
        );

        $this->assertFalse(
            $result['coverage_complete']
        );
    }

    public function test_does_not_discard_unrecognized_lines(): void
    {
        $service = new DocumentComparisonService;

        $result = $service->analyze(
            'DIFFERENCE: A costs 100 euros [1] '
            ."and B costs 150 euros [2].\n"
            .'Additional information appears here.',
            [
                $this->source(1, 10, '100 euros'),
                $this->source(2, 20, '150 euros'),
            ],
            [10, 20]
        );

        $this->assertFalse(
            $result['structured']
        );

        $this->assertSame(
            [],
            $result['groups']['differences']
        );
    }

    public function test_comparison_prompt_requires_citations(): void
    {
        $service = new DocumentComparisonService;

        $prompt = $service->buildPrompt();

        $this->assertStringContainsString(
            'DIFFERENCE:',
            $prompt
        );

        $this->assertStringContainsString(
            'SIMILARITY:',
            $prompt
        );

        $this->assertStringContainsString(
            'MISSING:',
            $prompt
        );

        $this->assertStringContainsString(
            'citations',
            $prompt
        );
    }
}
