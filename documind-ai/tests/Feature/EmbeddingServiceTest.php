<?php

namespace Tests\Feature;

use App\Services\EmbeddingService;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class EmbeddingServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.openai.key' => 'test-key',
            'services.openai.embedding_dimensions' => 1024,
        ]);

        // No test may reach the real (paid) API.
        Http::preventStrayRequests();
    }

    public function test_embeddings_are_returned_in_input_order(): void
    {
        Http::fake([
            'api.openai.com/*' => Http::response([
                'data' => [
                    ['index' => 1, 'embedding' => array_fill(0, 1024, 0.2)],
                    ['index' => 0, 'embedding' => array_fill(0, 1024, 0.1)],
                ],
                'usage' => ['total_tokens' => 7],
            ]),
        ]);

        $result = app(EmbeddingService::class)->generate(['first', 'second']);

        $this->assertSame(0.1, $result['embeddings'][0][0]);
        $this->assertSame(0.2, $result['embeddings'][1][0]);
        $this->assertSame(7, $result['tokens']);
    }

    public function test_empty_input_does_not_call_the_api(): void
    {
        Http::fake();

        $result = app(EmbeddingService::class)->generate([]);

        $this->assertSame(['embeddings' => [], 'tokens' => 0], $result);
        Http::assertNothingSent();
    }

    public function test_missing_api_key_throws(): void
    {
        config(['services.openai.key' => null]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('OpenAI API key is missing.');

        app(EmbeddingService::class)->generate(['text']);
    }
}
