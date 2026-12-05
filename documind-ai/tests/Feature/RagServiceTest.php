<?php

namespace Tests\Feature;

use App\Services\HybridSearchService;
use App\Models\Organization;
use App\Models\User;
use App\Services\OllamaChatService;
use App\Services\RagService;
use Tests\TestCase;

class RagServiceTest extends TestCase
{
    public function test_no_sources_returns_fallback(): void
    {
        $user = new User();

        $organization = new Organization();

        $retrieval = $this->mock(
            HybridSearchService::class
        );

        $retrieval->shouldReceive('search')
            ->once()
            ->andReturn([]);

        $chat = $this->mock(
            OllamaChatService::class
        );

        $chat->shouldNotReceive('generate');

        $result = app(RagService::class)->ask(
            $user,
            $organization,
            'Annual leave'
        );

        $this->assertEmpty($result['sources']);

        $this->assertSame(
            'No relevant information was found in your documents.',
            $result['answer']
        );
    }

    public function test_retrieved_context_is_sent_to_model(): void
    {
        $user = new User();

        $organization = new Organization();

        $this->mock(HybridSearchService::class)
            ->shouldReceive('search')
            ->once()
            ->andReturn([
                [
                    'chunk_id' => 1,
                    'document_id' => 1,
                    'title' => 'Employee Handbook',
                    'page_number' => 2,
                    'content' => 'Employees receive 25 days of annual leave.',
                    'similarity' => 0.9,
                ],
            ]);

        $this->mock(OllamaChatService::class)
            ->shouldReceive('generate')
            ->once()
            ->withArgs(function ($messages) {

                return str_contains(
                    $messages[1]['content'],
                    'Employees receive 25 days of annual leave.'
                );
            })
            ->andReturn([
                'answer' => 'Employees receive 25 days of annual leave. [1]',
                'model' => 'qwen2.5:3b',
                'input_tokens' => 100,
                'output_tokens' => 20,
            ]);

        $result = app(RagService::class)->ask(
            $user,
            $organization,
            'How many annual leave days?'
        );

        $this->assertCount(1, $result['sources']);

        $this->assertSame(
            2,
            $result['sources'][0]['page_number']
        );

        $this->assertStringContainsString(
            '[1]',
            $result['answer']
        );
    }

    public function test_invalid_citations_are_rejected(): void
    {
        $this->mock(HybridSearchService::class)
            ->shouldReceive('search')
            ->once()
            ->andReturn([
                [
                    'chunk_id' => 1,
                    'document_id' => 1,
                    'title' => 'Policy',
                    'page_number' => 1,
                    'content' => 'Company policy.',
                    'similarity' => 0.8,
                ],
            ]);

        $this->mock(OllamaChatService::class)
            ->shouldReceive('generate')
            ->once()
            ->andReturn([
                'answer' => 'According to the policy [9].',
                'model' => 'qwen2.5:3b',
                'input_tokens' => 50,
                'output_tokens' => 10,
            ]);

        $result = app(RagService::class)->ask(
            new User(),
            new Organization(),
            'Company policy'
        );

        $this->assertSame(
            'The generated answer contained invalid citations. Please try again.',
            $result['answer']
        );
    }
}
