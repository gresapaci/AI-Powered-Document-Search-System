<?php

namespace Tests\Concerns;

use App\Jobs\GenerateDocumentEmbeddings;
use App\Models\Document;
use App\Models\Organization;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/**
 * Mocked Gemini and a fake queue worker for embedding tests. No test may reach
 * the real API: stray requests fail.
 */
trait FakesGeminiEmbeddings
{
    /** Responses to use before falling back to success, in order. */
    protected array $failures = [];

    /** Jobs already run by the fake queue worker. */
    protected int $ran = 0;

    protected function fakeGemini(): void
    {
        $this->travelTo('2026-12-16 12:00:00');

        config([
            'gemini.provider' => 'gemini',
            'gemini.api_key' => 'test-key',
            'gemini.base_url' => 'https://gemini.test/v1beta',
            'gemini.embedding_model' => 'gemini-embedding-001',
            'gemini.embedding.batch_size' => 2,
            'gemini.embedding.batches_per_job' => 2,
            'gemini.embedding.items_per_minute' => 1000,
            'gemini.embedding.tokens_per_minute' => 1000000,
            'gemini.embedding.max_retries' => 3,
            'gemini.embedding.backoff_base' => 10,
            'gemini.embedding.backoff_max' => 600,
            'services.ollama.embedding_model' => 'gemini-embedding-001',
            'filesystems.document_disk' => 'local',
        ]);

        Queue::fake();
        Http::preventStrayRequests();
        Http::fake(['gemini.test/*' => fn (Request $request) => $this->respond($request)]);
    }

    protected function respond(Request $request)
    {
        $failure = array_shift($this->failures);

        if ($failure !== null) {
            return $failure();
        }

        // The first value depends on the text, so vectors differ per text.
        $vector = function (string $text): array {
            $values = array_fill(0, 1024, 1.0);
            $values[0] = 1.0 + (crc32($text) % 1000) / 10;

            return $values;
        };

        if (isset($request['content'])) {
            return Http::response([
                'embedding' => ['values' => $vector($request['content']['parts'][0]['text'])],
            ]);
        }

        return Http::response([
            'embeddings' => array_map(
                fn (array $item) => ['values' => $vector($item['content']['parts'][0]['text'])],
                $request['requests']
            ),
            'usageMetadata' => ['promptTokenCount' => 5],
        ]);
    }

    protected function rateLimit(array $body = [], array $headers = []): \Closure
    {
        return fn () => Http::response($body, 429, $headers);
    }

    protected function document(int $pages = 9, array $attributes = [], ?Organization $organization = null): Document
    {
        $organization ??= Organization::create(['name' => 'Workspace']);

        return $organization->documents()->create($attributes + [
            'title' => 'Manual',
            'original_name' => 'manual.pdf',
            'file_path' => 'manual.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 100,
            'status' => 'ready',
            'embedding_status' => 'pending',
            'extracted_pages' => array_map(fn (int $page) => [
                'page_number' => $page,
                'content' => "holiday policy page number{$page}",
            ], range(1, $pages)),
        ]);
    }

    protected function runJob(GenerateDocumentEmbeddings $job): void
    {
        app()->call([$job, 'handle']);
    }

    /** Run queued continuations like a worker would, honouring their delay. */
    protected function work(): void
    {
        while ($this->ran < Queue::pushed(GenerateDocumentEmbeddings::class)->count()) {
            $job = Queue::pushed(GenerateDocumentEmbeddings::class)[$this->ran++];
            $this->travel((int) ($job->delay ?? 0))->seconds();
            $this->runJob($job);
        }
    }

    protected function startIndexing(Document $document): void
    {
        $this->runJob(new GenerateDocumentEmbeddings($document->id));
    }

    protected function lastJob(): GenerateDocumentEmbeddings
    {
        return Queue::pushed(GenerateDocumentEmbeddings::class)->last();
    }

    protected function assertStoredExactlyOnce(Document $document, int $count): void
    {
        $indexes = DB::table('document_chunks')
            ->where('document_id', $document->id)
            ->orderBy('chunk_index')
            ->pluck('chunk_index')
            ->map(fn ($index) => (int) $index)
            ->all();

        $this->assertSame(range(0, $count - 1), $indexes);
    }

    protected function usedToday(string $day = '2026-12-16'): int
    {
        return (int) DB::table('embedding_daily_usage')->whereDate('day', $day)->value('items');
    }
}
