<?php

namespace Tests\Feature;

use App\Jobs\GenerateDocumentEmbeddings;
use App\Jobs\ProcessDocument;
use App\Models\Document;
use App\Models\Organization;
use App\Models\User;
use App\Services\EmbeddingDailyBudget;
use App\Services\EmbeddingRateLimiter;
use App\Services\EmbeddingService;
use App\Services\GeminiService;
use App\Services\KeywordSearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class LargeDocumentEmbeddingTest extends TestCase
{
    use RefreshDatabase;

    /** Responses to use before falling back to success, in order. */
    private array $failures = [];

    /** Jobs already run by the fake queue worker. */
    private int $ran = 0;

    protected function setUp(): void
    {
        parent::setUp();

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

    private function respond(Request $request)
    {
        $failure = array_shift($this->failures);

        if ($failure !== null) {
            return $failure();
        }

        return Http::response([
            'embeddings' => array_map(
                fn () => ['values' => array_fill(0, 1024, 2.0)],
                $request['requests']
            ),
            'usageMetadata' => ['promptTokenCount' => 5],
        ]);
    }

    private function rateLimit(array $body = [], array $headers = []): \Closure
    {
        return fn () => Http::response($body, 429, $headers);
    }

    private function document(int $pages = 9, array $attributes = []): Document
    {
        $organization = Organization::create(['name' => 'Workspace']);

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

    private function runJob(GenerateDocumentEmbeddings $job): void
    {
        app()->call([$job, 'handle']);
    }

    /** Run queued continuations like a worker would, honouring their delay. */
    private function work(): void
    {
        while ($this->ran < Queue::pushed(GenerateDocumentEmbeddings::class)->count()) {
            $job = Queue::pushed(GenerateDocumentEmbeddings::class)[$this->ran++];
            $this->travel((int) ($job->delay ?? 0))->seconds();
            $this->runJob($job);
        }
    }

    private function startIndexing(Document $document): void
    {
        $this->runJob(new GenerateDocumentEmbeddings($document->id));
    }

    private function lastJob(): GenerateDocumentEmbeddings
    {
        return Queue::pushed(GenerateDocumentEmbeddings::class)->last();
    }

    private function assertStoredExactlyOnce(Document $document, int $count): void
    {
        $indexes = DB::table('document_chunks')
            ->where('document_id', $document->id)
            ->orderBy('chunk_index')
            ->pluck('chunk_index')
            ->map(fn ($index) => (int) $index)
            ->all();

        $this->assertSame(range(0, $count - 1), $indexes);
    }

    public function test_batches_use_the_batch_endpoint_and_normalize_vectors(): void
    {
        $result = app(GeminiService::class)->embedBatch(['first', 'second']);

        $this->assertCount(2, $result['embeddings']);
        $this->assertCount(1024, $result['embeddings'][0]);
        $this->assertEqualsWithDelta(1.0, array_sum(array_map(fn ($v) => $v ** 2, $result['embeddings'][0])), 0.000001);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), 'models/gemini-embedding-001:batchEmbedContents')
            && $request['requests'][0]['model'] === 'models/gemini-embedding-001'
            && $request['requests'][1]['content']['parts'][0]['text'] === 'second'
            && $request['requests'][0]['taskType'] === 'RETRIEVAL_DOCUMENT'
            && $request['requests'][0]['outputDimensionality'] === 1024
        );
    }

    public function test_a_short_batch_response_is_rejected_and_nothing_is_stored(): void
    {
        $this->failures = [fn () => Http::response(['embeddings' => [['values' => array_fill(0, 1024, 1.0)]]])];
        $document = $this->document(2);

        try {
            $this->runJob(new GenerateDocumentEmbeddings($document->id));
            $this->fail('The response should have been rejected.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Invalid Gemini embedding response.', $exception->getMessage());
        }

        $this->assertSame(0, $document->chunks()->count());
    }

    public function test_a_large_document_completes_across_several_bounded_jobs(): void
    {
        $document = $this->document(9);

        $this->runJob(new GenerateDocumentEmbeddings($document->id));

        // 2 batches of 2 chunks, then the next job is queued.
        $document->refresh();
        $this->assertSame('processing', $document->embedding_status);
        $this->assertSame(4, $document->embedding_processed);
        $this->assertSame(9, $document->embedding_total);
        $this->assertSame(0, $document->chunk_count);

        $this->work();

        $document->refresh();
        $this->assertSame('ready', $document->embedding_status);
        $this->assertSame(9, $document->chunk_count);
        $this->assertSame(9, $document->embedding_processed);
        $this->assertSame(25, $document->embedding_tokens);
        $this->assertStoredExactlyOnce($document, 9);
        $this->assertSame(
            [$document->organization_id],
            $document->chunks()->distinct()->pluck('organization_id')->all()
        );
        Http::assertSentCount(5);
    }

    public function test_a_partially_embedded_document_is_not_searchable(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Keyword search requires PostgreSQL.');
        }

        $document = $this->document(9);
        $user = User::factory()->create();
        $document->organization->users()->attach($user->id, ['role' => 'owner']);

        $search = fn () => app(KeywordSearchService::class)
            ->search($user, $document->organization, 'holiday');

        $this->runJob(new GenerateDocumentEmbeddings($document->id));
        $this->assertSame(4, $document->chunks()->count());
        $this->assertSame([], $search());

        $this->work();
        $this->assertNotEmpty($search());
    }

    public function test_temporary_429_waits_for_retry_after_and_then_completes(): void
    {
        $this->failures = [$this->rateLimit([], ['Retry-After' => '120'])];
        $document = $this->document(3);

        $this->runJob(new GenerateDocumentEmbeddings($document->id));

        $document->refresh();
        $this->assertSame('processing', $document->embedding_status);
        $this->assertSame(1, $document->embedding_retries);
        $this->assertGreaterThanOrEqual(120, $this->lastJob()->delay);

        // Running before the wait has passed must not call Gemini.
        $this->runJob($this->lastJob());
        Http::assertSentCount(1);

        $this->work();

        $this->assertSame('ready', $document->fresh()->embedding_status);
        $this->assertStoredExactlyOnce($document, 3);
    }

    public function test_repeated_429_backs_off_exponentially_then_pauses(): void
    {
        $this->failures = array_fill(0, 4, $this->rateLimit());
        $document = $this->document(2);
        $job = new GenerateDocumentEmbeddings($document->id);
        $delays = [];

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->runJob($job);
            $job = $this->lastJob();
            $delays[] = $job->delay;
            $this->travel($job->delay)->seconds();
        }

        foreach ([10, 20, 40] as $index => $base) {
            $this->assertGreaterThanOrEqual($base + 1, $delays[$index]);
            $this->assertLessThanOrEqual($base + 10, $delays[$index]);
        }

        $this->runJob($job);

        $this->assertSame('paused', $document->fresh()->embedding_status);
    }

    public function test_exhausted_daily_quota_pauses_until_the_reset(): void
    {
        $this->failures = [$this->rateLimit(['error' => ['details' => [
            ['@type' => 'type.googleapis.com/google.rpc.QuotaFailure', 'violations' => [
                ['quotaId' => 'EmbedContentRequestsPerDayPerProjectPerModel-FreeTier'],
            ]],
            ['@type' => 'type.googleapis.com/google.rpc.RetryInfo', 'retryDelay' => '30s'],
        ]]])];
        $document = $this->document(3);

        $this->runJob(new GenerateDocumentEmbeddings($document->id));

        $document->refresh();
        $this->assertSame('paused', $document->embedding_status);
        // 2026-12-17 00:00 in Los Angeles, plus up to 15 minutes of jitter.
        $this->assertTrue($document->embedding_resume_at->between('2026-12-17 08:01:00', '2026-12-17 08:15:00'));

        $this->work();

        $this->assertSame('ready', $document->fresh()->embedding_status);
    }

    public function test_an_interrupted_job_resumes_without_duplicate_work(): void
    {
        $this->failures = [];
        $document = $this->document(4);
        $job = new GenerateDocumentEmbeddings($document->id);
        config(['gemini.embedding.batches_per_job' => 1]);
        $this->runJob($job);

        $this->failures = [fn () => throw new ConnectionException('Connection lost.')];
        config(['gemini.embedding.batches_per_job' => 2]);

        try {
            $this->runJob($job);
            $this->fail('The connection error should reach the queue.');
        } catch (ConnectionException) {
            $this->assertSame(2, $document->chunks()->count());
        }

        // The queue retries the same job.
        $this->runJob($job);

        $this->assertSame('ready', $document->fresh()->embedding_status);
        $this->assertStoredExactlyOnce($document, 4);

        $texts = Http::recorded()
            ->flatMap(fn (array $pair) => collect($pair[0]['requests'])->pluck('content.parts.0.text'));
        $this->assertSame(1, $texts->filter(fn (string $text) => str_ends_with($text, 'number1'))->count());
    }

    public function test_duplicate_and_stale_jobs_do_nothing(): void
    {
        $document = $this->document(9);
        $job = new GenerateDocumentEmbeddings($document->id);
        $this->runJob($job);
        $sent = Http::recorded()->count();

        // A second chain for the same document.
        $this->runJob(new GenerateDocumentEmbeddings($document->id));
        Http::assertSentCount($sent);

        // Another worker holds the document.
        $lock = Cache::lock('embedding-'.$document->id, 60);
        $this->assertTrue($lock->get());
        $this->runJob($job);
        Http::assertSentCount($sent);
        $lock->release();

        $this->work();
        $sent = Http::recorded()->count();
        $this->runJob($job);

        Http::assertSentCount($sent);
        $this->assertStoredExactlyOnce($document, 9);
    }

    public function test_a_job_queued_by_an_older_release_survives_a_retry(): void
    {
        $this->failures = [fn () => throw new ConnectionException('Connection lost.')];
        $document = $this->document(2);
        $job = new GenerateDocumentEmbeddings($document->id);
        $job->runId = null;
        $retry = clone $job;

        try {
            $this->runJob($job);
            $this->fail('The connection error should reach the queue.');
        } catch (ConnectionException) {
            $this->assertSame('processing', $document->fresh()->embedding_status);
        }

        $this->runJob($retry);

        $this->assertSame('ready', $document->fresh()->embedding_status);
    }

    public function test_the_per_minute_limit_delays_the_next_batch(): void
    {
        config(['gemini.embedding.items_per_minute' => 2]);
        $document = $this->document(4);

        $this->runJob(new GenerateDocumentEmbeddings($document->id));

        Http::assertSentCount(1);
        $this->assertSame(61, $this->lastJob()->delay);

        $this->work();

        $this->assertSame('ready', $document->fresh()->embedding_status);
    }

    public function test_no_rolling_minute_exceeds_the_budget(): void
    {
        config(['gemini.embedding.items_per_minute' => 60, 'gemini.embedding.tokens_per_minute' => 20000]);
        $limiter = app(EmbeddingRateLimiter::class);

        // Fill the budget late in a clock minute.
        $this->travelTo('2026-12-16 12:00:58');
        $this->assertSame(0, $limiter->reserve(20, 100));
        $this->assertSame(0, $limiter->reserve(20, 100));
        $this->travel(10)->seconds();
        $this->assertSame(0, $limiter->reserve(20, 100));

        // The next clock minute gives no fresh budget.
        $this->assertSame(51, $limiter->reserve(20, 100));

        $this->travel(51)->seconds();
        $this->assertSame(0, $limiter->reserve(20, 100));
        $this->assertSame(0, $limiter->reserve(20, 100));
        $this->assertSame(10, $limiter->reserve(20, 100));
    }

    public function test_the_token_budget_also_delays_and_an_oversized_batch_still_runs(): void
    {
        config(['gemini.embedding.items_per_minute' => 60, 'gemini.embedding.tokens_per_minute' => 20000]);
        $limiter = app(EmbeddingRateLimiter::class);

        $this->assertSame(0, $limiter->reserve(1, 25000));
        $this->assertSame(61, $limiter->reserve(1, 1));
        $this->travel(61)->seconds();
        $this->assertSame(0, $limiter->reserve(1, 19000));
        $this->assertSame(61, $limiter->reserve(1, 2000));
    }

    private function usedToday(string $day = '2026-12-16'): int
    {
        return (int) DB::table('embedding_daily_usage')->whereDate('day', $day)->value('items');
    }

    public function test_the_daily_budget_defaults_to_800(): void
    {
        $this->assertSame(800, (require base_path('config/gemini.php'))['embedding']['items_per_day']);
    }

    public function test_indexing_pauses_at_the_daily_budget_and_resumes_after_the_reset(): void
    {
        config(['gemini.embedding.items_per_day' => 5]);
        $document = $this->document(9);

        // The first job stops at its batch limit; the next one finds that
        // another batch of 2 no longer fits the 5 item budget.
        $this->startIndexing($document);
        $this->runJob($this->lastJob());
        $this->ran = Queue::pushed(GenerateDocumentEmbeddings::class)->count() - 1;

        $document->refresh();
        $this->assertSame('paused', $document->embedding_status);
        $this->assertSame(4, $document->embedding_processed);
        $this->assertSame(4, $this->usedToday());
        // 2026-12-17 00:00 in Los Angeles, plus up to 15 minutes of jitter.
        $this->assertTrue($document->embedding_resume_at->between('2026-12-17 08:01:00', '2026-12-17 08:15:00'));
        Http::assertSentCount(2);

        // The remaining 5 chunks (2 + 2 + 1) fit exactly into the next day.
        $this->work();

        $this->assertSame('ready', $document->fresh()->embedding_status);
        $this->assertSame(5, $this->usedToday('2026-12-17'));
        $this->assertSame(0, $this->usedToday('2026-12-18'));
        $this->assertStoredExactlyOnce($document, 9);
        Http::assertSentCount(5);
    }

    public function test_the_daily_budget_is_shared_between_documents_and_survives_a_cache_flush(): void
    {
        config(['gemini.embedding.items_per_day' => 4]);
        $first = $this->document(4);
        $second = $this->document(2);

        $this->startIndexing($first);
        Cache::flush();
        $this->startIndexing($second);

        $this->assertSame('ready', $first->fresh()->embedding_status);
        $this->assertSame('paused', $second->fresh()->embedding_status);
        $this->assertSame(0, $second->chunks()->count());
        $this->assertSame(4, $this->usedToday());
    }

    public function test_failed_requests_and_retries_count_against_the_daily_budget(): void
    {
        $this->failures = [
            $this->rateLimit([], ['Retry-After' => '30']),
            fn () => throw new ConnectionException('Connection lost.'),
        ];
        $document = $this->document(2);
        $job = new GenerateDocumentEmbeddings($document->id);

        $this->runJob($job);
        $this->travel((int) $this->lastJob()->delay)->seconds();

        try {
            $this->runJob($job);
            $this->fail('The connection error should reach the queue.');
        } catch (ConnectionException) {
            $this->assertSame(4, $this->usedToday());
        }

        $this->runJob($job);

        $this->assertSame('ready', $document->fresh()->embedding_status);
        $this->assertSame(6, $this->usedToday());
    }

    public function test_waiting_for_the_minute_limit_and_searching_do_not_use_the_daily_budget(): void
    {
        config(['gemini.embedding.items_per_minute' => 2]);
        $this->startIndexing($this->document(4));

        // The second batch was not sent, so only the first one is charged.
        Http::assertSentCount(1);
        $this->assertSame(2, $this->usedToday());

        $this->failures = [fn () => Http::response(['embedding' => ['values' => array_fill(0, 1024, 1.0)]])];
        app(EmbeddingService::class)->generateQuery('holiday');
        $this->assertSame(2, $this->usedToday());
    }

    public function test_the_budget_resets_at_midnight_pacific_in_winter_and_summer(): void
    {
        config(['gemini.embedding.items_per_day' => 10]);
        $budget = app(EmbeddingDailyBudget::class);

        foreach (['2026-12-17 08:00:00', '2027-07-02 07:00:00'] as $midnight) {
            $this->travelTo(Carbon::parse($midnight)->subSecond());
            $this->assertNotNull($budget->reserve(10));
            $this->assertNull($budget->reserve(1));

            $this->travelTo($midnight);
            $this->assertNotNull($budget->reserve(10));
        }
    }

    public function test_reprocessing_a_failed_document_resumes_its_chunks(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('manual.pdf', 'pdf');
        $document = $this->document(9);
        $user = User::factory()->create();
        $document->organization->users()->attach($user->id, ['role' => 'owner']);

        $job = new GenerateDocumentEmbeddings($document->id);
        $this->runJob($job);
        $job->failed(new RuntimeException('Worker killed.'));
        $this->assertSame('failed', $document->fresh()->embedding_status);

        $this->actingAs($user)
            ->postJson("/organizations/{$document->organization_id}/documents/{$document->id}/reprocess")
            ->assertAccepted();

        $this->assertSame(4, $document->chunks()->count());
        $this->assertSame('pending', $document->fresh()->embedding_status);
        Queue::assertPushed(ProcessDocument::class, 1);
    }

    public function test_only_a_stalled_document_can_be_reprocessed_while_processing(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('manual.pdf', 'pdf');
        $document = $this->document(9);
        $user = User::factory()->create();
        $document->organization->users()->attach($user->id, ['role' => 'owner']);
        $url = "/organizations/{$document->organization_id}/documents/{$document->id}/reprocess";

        $this->runJob(new GenerateDocumentEmbeddings($document->id));
        $this->actingAs($user)->postJson($url)->assertConflict();

        $this->travel(31)->minutes();
        $this->assertTrue($document->fresh()->embedding_stalled);
        $this->actingAs($user)->postJson($url)->assertAccepted();
    }

    public function test_a_member_can_download_their_document(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('manual.pdf', 'pdf');
        $document = $this->document(1);
        $user = User::factory()->create();
        $document->organization->users()->attach($user->id, ['role' => 'owner']);

        $this->actingAs($user)
            ->get("/organizations/{$document->organization_id}/documents/{$document->id}/download")
            ->assertOk()
            ->assertDownload('manual.pdf');
    }

    public function test_ollama_uses_its_own_endpoint_and_completes(): void
    {
        config([
            'gemini.provider' => 'ollama',
            'services.ollama.base_url' => 'https://gemini.test',
            'services.ollama.embedding_model' => 'mxbai-embed-large',
            'services.ollama.embedding_dimensions' => 1024,
        ]);
        $this->failures = [fn () => Http::response([
            'embeddings' => array_fill(0, 3, array_fill(0, 1024, 0.1)),
        ])];
        $document = $this->document(3);

        $this->runJob(new GenerateDocumentEmbeddings($document->id));

        $this->assertSame('ready', $document->fresh()->embedding_status);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/api/embed'));
    }
}
