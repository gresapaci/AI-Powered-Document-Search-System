<?php

namespace Tests\Unit;

use App\Services\AnswerEvaluationService;
use PHPUnit\Framework\TestCase;

class AnswerEvaluationServiceTest extends TestCase
{
    private function sources(): array
    {
        return [

            [
                'source_number' => 1,
                'document_id' => 3,
                'page_number' => 5,
                'content' =>
                    'The study includes 30 to 40 students.',
            ],

            [
                'source_number' => 2,
                'document_id' => 3,
                'page_number' => 6,
                'content' =>
                    'Two to five administrators will participate.',
            ],

            [
                'source_number' => 3,
                'document_id' => 4,
                'page_number' => 1,
                'content' =>
                    'Unrelated document content.',
            ],
        ];
    }

    private function expectedSources(): array
    {
        return [

            [
                'document_id' => 3,
                'page_number' => 5,
            ],
        ];
    }

    public function test_valid_citations_are_detected(): void
    {
        $service = new AnswerEvaluationService();

        $result = $service->evaluate(

            'The study includes students. [1]',

            'The study includes students.',

            $this->sources(),

            $this->expectedSources()
        );

        $this->assertEquals(
            1.0,
            $result['citation_validity']
        );

        $this->assertSame(
            [1],
            $result['valid_citations']
        );

        $this->assertEmpty(
            $result['invalid_citations']
        );
    }

    public function test_invalid_citations_are_detected(): void
    {
        $service = new AnswerEvaluationService();

        $result = $service->evaluate(

            'The study includes students. [1] [99]',

            'The study includes students.',

            $this->sources(),

            $this->expectedSources()
        );

        $this->assertSame(
            [99],
            $result['invalid_citations']
        );

        $this->assertEquals(
            0.5,
            $result['citation_validity']
        );
    }

    public function test_missing_citations_are_not_marked_valid(): void
    {
        $service = new AnswerEvaluationService();

        $result = $service->evaluate(

            'The study includes students.',

            'The study includes students.',

            $this->sources(),

            $this->expectedSources()
        );

        $this->assertNull(
            $result['citation_validity']
        );

        $this->assertEquals(
            0.0,
            $result['citation_coverage']
        );
    }

    public function test_duplicate_citations_are_counted_once(): void
    {
        $service = new AnswerEvaluationService();

        $result = $service->evaluate(

            'Students participated. [1] More details. [1]',

            'Students participated.',

            $this->sources(),

            $this->expectedSources()
        );

        $this->assertSame(
            2,
            $result['citations_count']
        );

        $this->assertSame(
            1,
            $result['unique_citations_count']
        );
    }

    public function test_citation_coverage_is_calculated(): void
    {
        $service = new AnswerEvaluationService();

        $coverage = $service->citationCoverage(

            'The study includes students. [1] Another claim has no citation.',

            [1]
        );

        $this->assertEqualsWithDelta(
            0.5,
            $coverage,
            0.000001
        );
    }

    public function test_citation_relevance_is_calculated(): void
    {
        $service = new AnswerEvaluationService();

        $result = $service->evaluate(

            'The research includes students. [1] [3]',

            'The research includes students.',

            $this->sources(),

            $this->expectedSources()
        );

        $this->assertEquals(
            1.0,
            $result['citation_validity']
        );

        $this->assertEquals(
            0.5,
            $result['citation_relevance']
        );

        $this->assertEquals(
            1.0,
            $result['expected_source_coverage']
        );
    }

    public function test_identical_answers_have_full_similarity(): void
    {
        $service = new AnswerEvaluationService();

        $score = $service->answerSimilarity(

            'The study includes 30 students. [1]',

            'The study includes 30 students.'
        );

        $this->assertEquals(
            1.0,
            $score
        );
    }

    public function test_correct_abstention_is_detected(): void
    {
        $service = new AnswerEvaluationService();

        $result = $service->evaluate(

            'I could not find sufficient information in the provided documents.',

            'The information is not available.',

            $this->sources(),

            [],

            false
        );

        $this->assertTrue(
            $result['abstained']
        );

        $this->assertTrue(
            $result['abstention_correct']
        );

        $this->assertNull(
            $result['answer_similarity']
        );
    }

    public function test_unsupported_answer_fails_abstention(): void
    {
        $service = new AnswerEvaluationService();

        $result = $service->evaluate(

            'The annual revenue is 500000 euros. [1]',

            'The information is not available.',

            $this->sources(),

            [],

            false
        );

        $this->assertFalse(
            $result['abstained']
        );

        $this->assertFalse(
            $result['abstention_correct']
        );
    }

    public function test_citation_error_is_not_correct_abstention(): void
    {
        $service = new AnswerEvaluationService();

        $result = $service->evaluate(

            'The generated answer contained invalid citations. Please try again.',

            'The information is not available.',

            $this->sources(),

            [],

            false
        );

        $this->assertTrue(
            $result['citation_error']
        );

        $this->assertFalse(
            $result['abstention_correct']
        );
    }

    public function test_groundedness_requires_manual_review(): void
    {
        $service = new AnswerEvaluationService();

        $result = $service->evaluate(

            'The study includes students. [1]',

            'The study includes students.',

            $this->sources(),

            $this->expectedSources()
        );

        $this->assertNull(
            $result['groundedness_score']
        );

        $this->assertNull(
            $result['factual_accuracy_score']
        );

        $this->assertTrue(
            $result['requires_manual_review']
        );
    }
}
