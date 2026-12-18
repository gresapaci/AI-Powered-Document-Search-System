<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Services\HybridSearchService;
use App\Services\OllamaChatService;
use App\Services\RagService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Mockery;
use Tests\TestCase;

class RagServiceTest extends TestCase
{
    private function allowSearch(): void
    {
        Gate::before(
            fn (User $user, string $ability) => $ability === 'search' ? true : null
        );
    }

    private function user(): User
    {
        return new User([
            'name' => 'Test User',
        ]);
    }

    private function organization(): Organization
    {
        return new Organization([
            'name' => 'Test Organization',
        ]);
    }

    private function chunks(): array
    {
        return [
            [
                'chunk_id' => 1,
                'document_id' => 3,
                'title' => 'Research Document',
                'page_number' => 5,
                'chunk_index' => 0,

                'content' => 'The research includes approximately 30 to 40 students.',

                'author' => 'Test Author',
                'document_date' => '2026-01-01',

                'similarity' => 0.95,
                'hybrid_score' => 0.032,
                'rerank_score' => 0.92,
            ],
        ];
    }

    public function test_no_sources_returns_fallback(): void
    {
        $this->allowSearch();

        $user = $this->user();

        $organization = $this->organization();

        $hybridSearch = Mockery::mock(
            HybridSearchService::class
        );

        $hybridSearch
            ->shouldReceive('search')
            ->once()
            ->with(
                $user,
                $organization,
                'Unknown question',
                5,
                []
            )
            ->andReturn([]);

        $chatService = Mockery::mock(
            OllamaChatService::class
        );

        $chatService
            ->shouldNotReceive('generate');

        $service = new RagService(
            $hybridSearch,
            $chatService
        );

        $result = $service->ask(
            $user,
            $organization,
            'Unknown question'
        );

        $this->assertSame(
            'No relevant information was found in your documents.',
            $result['answer']
        );

        $this->assertEmpty(
            $result['sources']
        );

        $this->assertNull(
            $result['model']
        );

        $this->assertSame(
            0,
            $result['metrics']['generation_ms']
        );
    }

    public function test_retrieved_context_is_sent_to_model(): void
    {
        $this->allowSearch();

        $user = $this->user();

        $organization = $this->organization();

        $hybridSearch = Mockery::mock(
            HybridSearchService::class
        );

        $hybridSearch
            ->shouldReceive('search')
            ->once()
            ->with(
                $user,
                $organization,
                'How many students will participate?',
                5,
                []
            )
            ->andReturn(
                $this->chunks()
            );

        $chatService = Mockery::mock(
            OllamaChatService::class
        );

        $chatService
            ->shouldReceive('generate')
            ->once()
            ->withArgs(function (array $messages) {

                $this->assertCount(
                    2,
                    $messages
                );

                $this->assertSame(
                    'system',
                    $messages[0]['role']
                );

                $this->assertStringContainsString(
                    'MANDATORY CITATION RULES',
                    $messages[0]['content']
                );

                $this->assertSame(
                    'user',
                    $messages[1]['role']
                );

                $payload = json_decode(
                    $messages[1]['content'],
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );

                $this->assertSame(
                    'How many students will participate?',
                    $payload['question']
                );

                $this->assertCount(
                    1,
                    $payload['sources']
                );

                $this->assertSame(
                    1,
                    $payload['sources'][0]['source_number']
                );

                $this->assertSame(
                    '[1]',
                    $payload['sources'][0]['citation']
                );

                $this->assertStringContainsString(
                    '30 to 40 students',
                    $payload['sources'][0]['content']
                );

                $this->assertArrayHasKey(
                    'answer_requirements',
                    $payload
                );

                return true;
            })
            ->andReturn([
                'answer' => 'Approximately 30 to 40 students. [1]',

                'model' => 'qwen2.5:3b',

                'input_tokens' => 100,

                'output_tokens' => 20,
            ]);

        $service = new RagService(
            $hybridSearch,
            $chatService
        );

        $result = $service->ask(
            $user,
            $organization,
            'How many students will participate?'
        );

        $this->assertSame(
            'Approximately 30 to 40 students. [1]',
            $result['answer']
        );

        $this->assertCount(
            1,
            $result['sources']
        );

        $this->assertSame(
            1,
            $result['sources'][0]['source_number']
        );

        $this->assertSame(
            'qwen2.5:3b',
            $result['model']
        );

        $this->assertSame(
            100,
            $result['metrics']['input_tokens']
        );

        $this->assertSame(
            20,
            $result['metrics']['output_tokens']
        );
    }

    public function test_invalid_citations_are_rejected(): void
    {
        $this->allowSearch();

        $user = $this->user();

        $organization = $this->organization();

        $hybridSearch = Mockery::mock(
            HybridSearchService::class
        );

        $hybridSearch
            ->shouldReceive('search')
            ->once()
            ->andReturn(
                $this->chunks()
            );

        $chatService = Mockery::mock(
            OllamaChatService::class
        );

        $chatService
            ->shouldReceive('generate')
            ->twice()
            ->andReturn([
                'answer' => 'Approximately 30 to 40 students. [99]',

                'model' => 'qwen2.5:3b',

                'input_tokens' => 100,

                'output_tokens' => 20,
            ]);

        $service = new RagService(
            $hybridSearch,
            $chatService
        );

        $result = $service->ask(
            $user,
            $organization,
            'How many students will participate?'
        );

        $this->assertSame(
            'The generated answer contained invalid citations. Please try again.',
            $result['answer']
        );
    }

    public function test_unauthorized_user_cannot_generate_answer(): void
    {
        Gate::before(
            fn (User $user, string $ability) => $ability === 'search' ? false : null
        );

        $hybridSearch = Mockery::mock(
            HybridSearchService::class
        );

        $hybridSearch
            ->shouldNotReceive('search');

        $chatService = Mockery::mock(
            OllamaChatService::class
        );

        $chatService
            ->shouldNotReceive('generate');

        $service = new RagService(
            $hybridSearch,
            $chatService
        );

        $this->expectException(
            AuthorizationException::class
        );

        $service->ask(
            $this->user(),
            $this->organization(),
            'Private document question'
        );
    }

    public function test_filters_are_forwarded_to_retrieval(): void
    {
        $this->allowSearch();

        $user = $this->user();

        $organization = $this->organization();

        $filters = [
            'document_id' => 3,
            'date_from' => '2026-01-01',
            'date_to' => '2026-12-31',
        ];

        $hybridSearch = Mockery::mock(
            HybridSearchService::class
        );

        $hybridSearch
            ->shouldReceive('search')
            ->once()
            ->with(
                $user,
                $organization,
                'Research methodology',
                3,
                $filters
            )
            ->andReturn([]);

        $chatService = Mockery::mock(
            OllamaChatService::class
        );

        $chatService
            ->shouldNotReceive('generate');

        $service = new RagService(
            $hybridSearch,
            $chatService
        );

        $result = $service->ask(
            $user,
            $organization,
            'Research methodology',
            3,
            $filters
        );

        $this->assertEmpty(
            $result['sources']
        );
    }
}
