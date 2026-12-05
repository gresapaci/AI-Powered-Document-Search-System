<?php

namespace Tests\Feature;

use App\Services\EmbeddingService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class EmbeddingServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.ollama.base_url' => 'http://ollama.test',
            'services.ollama.embedding_model' => 'test-model',
            'services.ollama.embedding_dimensions' => 1024,
        ]);

        // No test may reach a real Ollama server.
        Http::preventStrayRequests();
    }

    public function test_embeddings_are_returned_in_input_order(): void
    {
        Http::fake([
            'ollama.test/api/embed' => Http::response([
                'embeddings' => [
                    array_fill(0, 1024, 0.1),
                    array_fill(0, 1024, 0.2),
                ],
                'prompt_eval_count' => 7,
            ]),
        ]);

        $result = app(EmbeddingService::class)->generate(['first', 'second']);

        $this->assertSame(0.1, $result['embeddings'][0][0]);
        $this->assertSame(0.2, $result['embeddings'][1][0]);
        $this->assertSame(7, $result['tokens']);

        Http::assertSent(fn (Request $request) =>
            $request['model'] === 'test-model'
            && $request['input'] === ['first', 'second']
        );
    }

    public function test_empty_input_does_not_call_the_api(): void
    {
        Http::fake();

        $result = app(EmbeddingService::class)->generate([]);

        $this->assertSame(['embeddings' => [], 'tokens' => 0], $result);
        Http::assertNothingSent();
    }

    public function test_wrong_vector_dimensions_throw(): void
    {
        Http::fake([
            'ollama.test/api/embed' => Http::response([
                'embeddings' => [array_fill(0, 768, 0.1)],
            ]),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid embedding dimensions.');

        app(EmbeddingService::class)->generate(['text']);
    }
}
