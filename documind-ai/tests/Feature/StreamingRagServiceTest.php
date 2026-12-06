<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Services\HybridSearchService;
use App\Services\OllamaChatService;
use App\Services\StreamingRagService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Auth\Access\AuthorizationException;
use Mockery;
use Tests\TestCase;

class StreamingRagServiceTest extends TestCase
{
    use RefreshDatabase;

    private function workspace(): array
    {
        $user = User::factory()->create();

        $organization = Organization::create([
            'name' => 'Streaming Test',
        ]);

        $organization->users()->attach(
            $user->id,
            ['role' => 'owner']
        );

        return [$user, $organization];
    }

    private function source(): array
    {
        return [
            'chunk_id' => 1,
            'document_id' => 1,
            'title' => 'Company Policy',
            'page_number' => 2,
            'content' => 'Employees receive annual leave.',
            'rerank_score' => 0.95,
            'author' => 'HR',
            'document_date' => '2026-01-01',
        ];
    }

    public function test_empty_sources_skip_generation(): void
    {
        [$user, $organization] = $this->workspace();

        $hybrid = Mockery::mock(
            HybridSearchService::class
        );

        $hybrid->shouldReceive('search')
            ->once()
            ->andReturn([]);

        $chat = Mockery::mock(
            OllamaChatService::class
        );

        $chat->shouldNotReceive('stream');

        $service = new StreamingRagService(
            $hybrid,
            $chat
        );

        $events = iterator_to_array(
            $service->stream(
                $user,
                $organization,
                'Company policy',
                3
            ),
            false
        );

        $last = end($events);

        $this->assertSame(
            'done',
            $last['type']
        );

        $this->assertEmpty(
            $last['sources']
        );

        $this->assertNull(
            $last['metrics']['ttft_ms']
        );
    }

    public function test_tokens_are_streamed_and_combined(): void
    {
        [$user, $organization] = $this->workspace();

        $hybrid = Mockery::mock(
            HybridSearchService::class
        );

        $hybrid->shouldReceive('search')
            ->once()
            ->andReturn([
                $this->source(),
            ]);

        $chat = Mockery::mock(
            OllamaChatService::class
        );

        $chat->shouldReceive('stream')
            ->once()
            ->andReturnUsing(function () {

                yield [
                    'message' => [
                        'content' => 'Annual ',
                    ],
                    'done' => false,
                ];

                yield [
                    'message' => [
                        'content' => 'leave. [1]',
                    ],
                    'done' => false,
                ];

                yield [
                    'done' => true,
                    'model' => 'qwen2.5:1.5b',
                    'prompt_eval_count' => 100,
                    'eval_count' => 5,
                ];
            });

        $service = new StreamingRagService(
            $hybrid,
            $chat
        );

        $events = iterator_to_array(
            $service->stream(
                $user,
                $organization,
                'Annual leave',
                3
            ),
            false
        );

        $tokens = array_filter(
            $events,
            fn ($event) =>
                $event['type'] === 'token'
        );

        $this->assertCount(2, $tokens);

        $last = end($events);

        $this->assertSame(
            'Annual leave. [1]',
            $last['answer']
        );

        $this->assertSame(
            5,
            $last['metrics']['output_tokens']
        );

        $this->assertNotNull(
            $last['metrics']['ttft_ms']
        );
    }

    public function test_metadata_filters_are_forwarded(): void
    {
        [$user, $organization] = $this->workspace();

        $filters = [
            'date_from' => '2026-01-01',
            'date_to' => '2026-12-31',
            'author' => 'HR',
        ];

        $hybrid = Mockery::mock(
            HybridSearchService::class
        );

        $hybrid->shouldReceive('search')
            ->once()
            ->with(
                $user,
                $organization,
                'Annual leave',
                3,
                $filters
            )
            ->andReturn([]);

        $chat = Mockery::mock(
            OllamaChatService::class
        );

        $chat->shouldNotReceive('stream');

        $service = new StreamingRagService(
            $hybrid,
            $chat
        );

        iterator_to_array(
            $service->stream(
                $user,
                $organization,
                'Annual leave',
                3,
                $filters
            ),
            false
        );

        $this->assertTrue(true);
    }

    public function test_invalid_citations_are_rejected(): void
    {
        [$user, $organization] = $this->workspace();

        $hybrid = Mockery::mock(
            HybridSearchService::class
        );

        $hybrid->shouldReceive('search')
            ->once()
            ->andReturn([
                $this->source(),
            ]);

        $chat = Mockery::mock(
            OllamaChatService::class
        );

        $chat->shouldReceive('stream')
            ->once()
            ->andReturnUsing(function () {

                yield [
                    'message' => [
                        'content' => 'Invalid citation [99]',
                    ],
                    'done' => false,
                ];

                yield [
                    'done' => true,
                ];
            });

        $service = new StreamingRagService(
            $hybrid,
            $chat
        );

        $events = iterator_to_array(
            $service->stream(
                $user,
                $organization,
                'Annual leave',
                3
            ),
            false
        );

        $last = end($events);

        $this->assertStringContainsString(
            'invalid citations',
            $last['answer']
        );
    }

    public function test_outsider_cannot_stream(): void
    {
        [$owner, $organization] = $this->workspace();

        $outsider = User::factory()->create();

        $hybrid = Mockery::mock(
            HybridSearchService::class
        );

        $hybrid->shouldNotReceive('search');

        $chat = Mockery::mock(
            OllamaChatService::class
        );

        $chat->shouldNotReceive('stream');

        $service = new StreamingRagService(
            $hybrid,
            $chat
        );

        $this->expectException(
            AuthorizationException::class
        );

        iterator_to_array(
            $service->stream(
                $outsider,
                $organization,
                'Private information',
                3
            ),
            false
        );
    }

    public function test_incomplete_stream_is_rejected(): void
    {
        [$user, $organization] = $this->workspace();

        $hybrid = Mockery::mock(
            HybridSearchService::class
        );

        $hybrid->shouldReceive('search')
            ->once()
            ->andReturn([
                $this->source(),
            ]);

        $chat = Mockery::mock(
            OllamaChatService::class
        );

        $chat->shouldReceive('stream')
            ->once()
            ->andReturnUsing(function () {

                yield [
                    'message' => [
                        'content' => 'Partial answer',
                    ],
                    'done' => false,
                ];
            });

        $service = new StreamingRagService(
            $hybrid,
            $chat
        );

        $this->expectException(
            \RuntimeException::class
        );

        iterator_to_array(
            $service->stream(
                $user,
                $organization,
                'Annual leave',
                3
            ),
            false
        );
    }
}
