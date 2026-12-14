<?php

namespace Tests\Unit;

use App\Services\RagAnswerValidator;
use App\Services\SummaryQualityService;
use PHPUnit\Framework\TestCase;

class SummaryQualityTest extends TestCase
{
    private function source(
        int $number,
        int $page,
        string $content
    ): array {
        return [
            'source_number' => $number,
            'document_id' => 1,
            'title' => 'Test document',
            'page_number' => $page,
            'content' => $content,
        ];
    }

    public function test_removes_exact_duplicate_points(): void
    {
        $service = new SummaryQualityService;

        $section = [
            'answer' => 'The price is 100 euros. [1]',

            'sources' => [
                $this->source(
                    1,
                    1,
                    'The price is 100 euros.'
                ),
            ],
        ];

        $result = $service->consolidate([
            $section,
            $section,
        ]);

        $this->assertSame(
            1,
            $result['points_count']
        );

        $this->assertSame(
            1,
            $result['duplicates_removed']
        );
    }

    public function test_remaps_citations_between_sections(): void
    {
        $service = new SummaryQualityService;

        $result = $service->consolidate([
            [
                'answer' => 'Price is 100 euros. [1]',

                'sources' => [
                    $this->source(
                        1,
                        1,
                        'Price is 100 euros.'
                    ),
                ],
            ],
            [
                'answer' => 'Delivery takes 5 days. [1]',

                'sources' => [
                    $this->source(
                        1,
                        2,
                        'Delivery takes 5 days.'
                    ),
                ],
            ],
        ]);

        $this->assertStringContainsString(
            'Price is 100 euros. [1]',
            $result['answer']
        );

        $this->assertStringContainsString(
            'Delivery takes 5 days. [2]',
            $result['answer']
        );

        $this->assertCount(
            2,
            $result['sources']
        );

        $this->assertSame(
            2,
            $result['sources'][1]['page_number']
        );
    }

    public function test_skips_abstention_sections(): void
    {
        $service = new SummaryQualityService;

        $result = $service->consolidate([
            [
                'answer' => RagAnswerValidator::ABSTENTION,
                'sources' => [],
            ],
        ]);

        $this->assertSame(
            '',
            $result['answer']
        );

        $this->assertSame(
            1,
            $result['sections_skipped']
        );

        $this->assertSame(
            0,
            $result['points_count']
        );
    }

    public function test_rejects_invalid_citations(): void
    {
        $service = new SummaryQualityService;

        $result = $service->consolidate([
            [
                'answer' => 'Unsupported statement. [99]',

                'sources' => [
                    $this->source(
                        1,
                        1,
                        'Real information.'
                    ),
                ],
            ],
        ]);

        $this->assertSame(
            0,
            $result['points_count']
        );

        $this->assertSame(
            [],
            $result['sources']
        );
    }

    public function test_excludes_uncited_lines(): void
    {
        $service = new SummaryQualityService;

        $result = $service->consolidate([
            [
                'answer' => "Unsupported introduction.\n"
                    .'The price is 100 euros. [1]',

                'sources' => [
                    $this->source(
                        1,
                        1,
                        'The price is 100 euros.'
                    ),
                ],
            ],
        ]);

        $this->assertStringNotContainsString(
            'Unsupported introduction',
            $result['answer']
        );

        $this->assertSame(
            1,
            $result['points_count']
        );
    }

    public function test_does_not_merge_different_numeric_facts(): void
    {
        $service = new SummaryQualityService;

        $result = $service->consolidate([
            [
                'answer' => "Price was 100 euros. [1]\n"
                    .'Price was 150 euros. [2]',

                'sources' => [
                    $this->source(1, 1, '100 euros'),
                    $this->source(2, 2, '150 euros'),
                ],
            ],
        ]);

        $this->assertSame(
            2,
            $result['points_count']
        );
    }

    public function test_supports_albanian_prompt(): void
    {
        $service = new SummaryQualityService;

        $prompt = $service->buildPrompt(
            'sq',
            'detailed'
        );

        $this->assertStringContainsString(
            'Albanian',
            $prompt
        );

        $this->assertStringContainsString(
            'citations',
            $prompt
        );
    }

    public function test_summary_styles_have_distinct_prompts(): void
    {
        $service = new SummaryQualityService;

        $quick = $service->buildPrompt('en', 'quick');

        $detailed = $service->buildPrompt(
            'en',
            'detailed'
        );

        $this->assertNotSame(
            $quick,
            $detailed
        );
    }
}
