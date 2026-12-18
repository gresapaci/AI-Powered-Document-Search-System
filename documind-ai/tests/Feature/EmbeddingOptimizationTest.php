<?php

namespace Tests\Feature;

use App\Jobs\GenerateDocumentEmbeddings;
use App\Jobs\ProcessDocument;
use App\Jobs\ProcessSummaryBatch;
use App\Models\Document;
use App\Models\User;
use App\Services\ChunkingService;
use App\Services\EmbeddingRecovery;
use App\Services\EmbeddingService;
use App\Services\KeywordSearchService;
use App\Services\PdfExtractionService;
use App\Services\VectorSearchService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Concerns\FakesGeminiEmbeddings;
use Tests\TestCase;

class EmbeddingOptimizationTest extends TestCase
{
    use FakesGeminiEmbeddings;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeGemini();
        config([
            'gemini.embedding.batch_size' => 20,
            'gemini.embedding.batches_per_job' => 5,
            'gemini.embedding.query_cache_seconds' => 900,
        ]);
    }

    private function indexAll(Document $document): void
    {
        $this->startIndexing($document);
        $this->work();
    }

    /** @return array<int, int> items per recorded request */
    private function requestItems(): array
    {
        return Http::recorded()
            ->map(fn (array $pair) => count($pair[0]['requests'] ?? [1]))
            ->values()
            ->all();
    }

    private function pagesOfWords(int $pages, int $words): array
    {
        return array_map(fn (int $page) => [
            'page_number' => $page,
            'content' => implode(' ', array_map(fn (int $i) => "p{$page}w{$i}", range(1, $words))),
        ], range(1, $pages));
    }

    private function vectors(Document $document): array
    {
        return DB::table('document_chunks')
            ->where('document_id', $document->id)
            ->orderBy('chunk_index')
            ->pluck('embedding', 'chunk_index')
            ->all();
    }

    // ---- Reuse and tenant isolation -------------------------------------

    public function test_identical_text_in_a_workspace_reuses_vectors_without_api_calls(): void
    {
        $first = $this->document(6);
        $this->indexAll($first);
        $sent = Http::recorded()->count();
        $charged = $this->usedToday();

        $second = $this->document(6, [], $first->organization);
        $this->indexAll($second);

        $this->assertSame('ready', $second->fresh()->embedding_status);
        $this->assertSame(6, $second->fresh()->chunk_count);
        Http::assertSentCount($sent);
        $this->assertSame($charged, $this->usedToday());
        $this->assertSame($this->vectors($first), $this->vectors($second));
        $this->assertSame(6, (int) DB::table('embedding_daily_usage')->value('cache_hits'));
    }

    public function test_vectors_are_never_reused_across_workspaces(): void
    {
        $first = $this->document(4);
        $this->indexAll($first);
        $sent = Http::recorded()->count();

        // Same text, different workspace.
        $other = $this->document(4);
        $this->indexAll($other);

        $this->assertNotSame($first->organization_id, $other->organization_id);
        $this->assertSame($sent + 1, Http::recorded()->count());
        $this->assertSame(4, $this->requestItems()[1]);
        $this->assertSame(4, $other->chunks()->count());
        $this->assertSame([$other->organization_id], $other->chunks()->pluck('organization_id')->unique()->values()->all());
        $this->assertSame([$first->organization_id], $first->chunks()->pluck('organization_id')->unique()->values()->all());
    }

    public function test_repeated_text_inside_one_document_is_embedded_once(): void
    {
        $pages = array_map(fn (int $page) => ['page_number' => $page, 'content' => 'Confidential footer notice'], range(1, 6));
        $document = $this->document(1, ['extracted_pages' => $pages]);

        $this->indexAll($document);

        $this->assertSame([1], $this->requestItems());
        $this->assertSame(6, $document->fresh()->chunk_count);
        $this->assertSame(range(1, 6), $document->chunks()->orderBy('chunk_index')->pluck('page_number')->all());
        $this->assertCount(1, array_unique($this->vectors($document)));
    }

    public function test_reprocessing_reuses_vectors_of_unchanged_text(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('manual.pdf', 'pdf');
        $document = $this->document(6);
        $user = User::factory()->create();
        $document->organization->users()->attach($user->id, ['role' => 'owner']);
        $this->indexAll($document);
        $sent = Http::recorded()->count();

        $this->actingAs($user)
            ->postJson("/organizations/{$document->organization_id}/documents/{$document->id}/reprocess")
            ->assertAccepted();

        // Hidden from search, but kept for reuse.
        $this->assertSame('pending', $document->fresh()->embedding_status);
        $this->assertSame(6, $document->chunks()->count());
        Queue::assertPushed(ProcessDocument::class, 1);

        // What ProcessDocument does after extracting the same text again.
        $document->fresh()->update(['status' => 'ready', 'extracted_pages' => $this->document(6)->extracted_pages]);
        $this->indexAll($document);

        $this->assertSame('ready', $document->fresh()->embedding_status);
        Http::assertSentCount($sent);
    }

    // ---- Quota management ------------------------------------------------

    public function test_a_retry_after_a_429_starts_with_a_smaller_batch(): void
    {
        config(['gemini.embedding.batch_size' => 4]);
        $this->failures = [$this->rateLimit([], ['Retry-After' => '5'])];
        $document = $this->document(8);

        $this->indexAll($document);

        $this->assertSame([4, 2, 4, 2], $this->requestItems());
        $this->assertSame('ready', $document->fresh()->embedding_status);
        $this->assertStoredExactlyOnce($document, 8);
    }

    public function test_pause_reasons_tell_budget_provider_quota_and_provider_limit_apart(): void
    {
        // Our own budget.
        config(['gemini.embedding.items_per_day' => 2]);
        $budget = $this->document(4);
        $this->startIndexing($budget);
        $this->runJob($this->lastJob());
        $this->assertSame('budget', $budget->fresh()->embedding_pause_reason);
        $this->assertSame('paused', $budget->fresh()->embedding_status);
        config(['gemini.embedding.items_per_day' => 800]);

        // Gemini names its daily quota.
        $this->failures = [$this->rateLimit(['error' => ['details' => [
            ['violations' => [['quotaId' => 'EmbedContentRequestsPerDayPerProjectPerModel-FreeTier']]],
        ]]])];
        $daily = $this->document(2);
        $this->startIndexing($daily);
        $this->assertSame('provider_daily', $daily->fresh()->embedding_pause_reason);

        // A retry delay of hours is a daily quota too.
        $this->failures = [$this->rateLimit([], ['Retry-After' => (string) (8 * 3600)])];
        $long = $this->document(2);
        $this->startIndexing($long);
        $this->assertSame('provider_daily', $long->fresh()->embedding_pause_reason);

        // A short wait is neither: the document keeps processing.
        $this->failures = [$this->rateLimit([], ['Retry-After' => '20'])];
        $short = $this->document(2);
        $this->startIndexing($short);
        $this->assertSame('processing', $short->fresh()->embedding_status);
        $this->assertNull($short->fresh()->embedding_pause_reason);
    }

    public function test_unexplained_429s_pause_for_an_hour_then_probe_then_wait_for_the_reset(): void
    {
        config(['gemini.embedding.max_retries' => 1]);
        $this->failures = array_fill(0, 3, $this->rateLimit());
        $document = $this->document(4);
        $job = new GenerateDocumentEmbeddings($document->id);

        $this->runJob($job);
        $this->travel((int) $this->lastJob()->delay)->seconds();
        $this->runJob($job);

        $document->refresh();
        $this->assertSame('paused', $document->embedding_status);
        $this->assertSame('provider_limit', $document->embedding_pause_reason);
        $this->assertTrue($document->embedding_resume_at->between(now()->addSeconds(3600), now()->addSeconds(3900)));

        // After the hour only a probe goes out; refusing it ends the day's attempts.
        $this->travel(3901)->seconds();
        $this->runJob($job);

        $document->refresh();
        $this->assertSame('provider_limit', $document->embedding_pause_reason);
        $this->assertTrue($document->embedding_resume_at->between('2026-12-17 08:01:00', '2026-12-17 08:15:00'));
        $this->assertSame(2, $this->requestItems()[2]);

        $this->travelTo($document->embedding_resume_at->addSecond());
        $this->runJob($job);
        $this->assertSame('ready', $document->fresh()->embedding_status);
    }

    public function test_decisions_are_logged_without_text_or_credentials(): void
    {
        Log::spy();
        config(['gemini.embedding.items_per_day' => 2]);
        $document = $this->document(4);

        $this->startIndexing($document);
        $this->runJob($this->lastJob());

        Log::shouldHaveReceived('log')->withArgs(function ($level, $message, $context = []) use ($document) {
            return $level === 'warning'
                && $message === 'embedding.paused'
                && $context['document_id'] === $document->id
                && $context['reason'] === 'budget'
                && $context['limit'] === 2
                && ! str_contains(json_encode($context), 'holiday')
                && ! str_contains(json_encode($context), 'test-key');
        })->once();
    }

    public function test_usage_counters_separate_requests_rejections_and_reused_vectors(): void
    {
        $this->failures = [$this->rateLimit([], ['Retry-After' => '5'])];
        $this->indexAll($this->document(3));

        $row = DB::table('embedding_daily_usage')->first();

        $this->assertSame(2, (int) $row->requests);
        $this->assertSame(1, (int) $row->rejected);
        $this->assertSame(0, (int) $row->cache_hits);
        $this->assertSame(0, Artisan::call('embeddings:usage'));
    }

    // ---- Queue recovery --------------------------------------------------

    public function test_the_recovery_sweep_only_takes_over_documents_whose_job_is_lost(): void
    {
        $overdue = $this->document(3, ['embedding_status' => 'processing', 'embedding_run' => (string) Str::uuid(), 'embedding_resume_at' => now()->subMinutes(10)]);
        $waiting = $this->document(3, ['embedding_status' => 'processing', 'embedding_run' => (string) Str::uuid(), 'embedding_resume_at' => now()->addMinutes(10)]);
        $recent = $this->document(3, ['embedding_status' => 'paused', 'embedding_run' => (string) Str::uuid(), 'embedding_resume_at' => now()->subSeconds(60)]);
        $pausedDue = $this->document(3, ['embedding_status' => 'paused', 'embedding_run' => (string) Str::uuid(), 'embedding_resume_at' => now()->subMinutes(5)]);
        $silent = $this->document(3, ['embedding_status' => 'processing', 'embedding_run' => (string) Str::uuid()]);
        $active = $this->document(3, ['embedding_status' => 'processing', 'embedding_run' => (string) Str::uuid()]);
        $failed = $this->document(3, ['embedding_status' => 'failed']);
        DB::table('documents')->where('id', $silent->id)->update(['updated_at' => now()->subMinutes(20)]);
        $staleRun = $overdue->embedding_run;

        $this->artisan('documents:resume-embeddings')->assertSuccessful();

        Queue::assertPushed(GenerateDocumentEmbeddings::class, 3);
        foreach ([$overdue, $pausedDue, $silent] as $document) {
            $this->assertSame('pending', $document->fresh()->embedding_status);
            // The new run is reserved on the document and carried by its job.
            $reserved = $document->fresh()->embedding_run;
            $this->assertNotNull($reserved);
            $this->assertNotSame($document->embedding_run, $reserved);
            $this->assertTrue(Queue::pushed(GenerateDocumentEmbeddings::class)
                ->contains(fn ($job) => $job->documentId === $document->id && $job->runId === $reserved));
        }
        foreach ([$waiting, $recent, $active, $failed] as $document) {
            $this->assertNotSame('pending', $document->fresh()->embedding_status);
        }

        // The job of the lost chain must not start a second chain of calls.
        $old = new GenerateDocumentEmbeddings($overdue->id, $staleRun);
        $this->work();
        $this->runJob($old);

        $this->assertSame('ready', $overdue->fresh()->embedding_status);
        $this->assertStoredExactlyOnce($overdue, 3);
    }

    public function test_the_wake_up_endpoint_is_post_only_and_needs_a_long_token(): void
    {
        $document = $this->document(2, ['embedding_status' => 'processing', 'embedding_run' => (string) Str::uuid(), 'embedding_resume_at' => now()->subHour()]);
        $secret = 'a-long-random-test-secret-0123456789';
        $url = '/internal/embeddings/resume';
        $bearer = fn (string $token) => ['Authorization' => 'Bearer '.$token];

        // Not configured: the endpoint does not exist.
        $this->postJson($url)->assertNotFound();

        // A short secret keeps it switched off.
        config(['gemini.embedding.resume_token' => 'too-short']);
        $this->postJson($url, [], $bearer('too-short'))->assertNotFound();

        config(['gemini.embedding.resume_token' => $secret]);

        // Reading is not allowed: it changes state, so GET is refused.
        $this->getJson($url)->assertStatus(405);
        $this->getJson($url, $bearer($secret))->assertStatus(405);

        $this->postJson($url)->assertForbidden();
        $this->postJson($url, [], $bearer('wrong-secret-wrong-secret-wrong-1'))->assertForbidden();
        Queue::assertNothingPushed();

        // No CSRF token, session or cookie is needed or created.
        $response = $this->postJson($url, [], $bearer($secret));
        $response->assertOk()->assertExactJson(['resumed' => 1]);
        $this->assertSame([], $response->headers->getCookies());
        Queue::assertPushed(GenerateDocumentEmbeddings::class, 1);
        $this->assertSame('pending', $document->fresh()->embedding_status);

        // Calls in quick succession do no further work.
        $this->postJson($url, [], $bearer($secret))
            ->assertOk()->assertExactJson(['resumed' => 0, 'cooldown' => true]);

        // The header form works too.
        Cache::flush();
        $this->postJson($url, [], ['X-Resume-Token' => $secret])->assertOk();
    }

    public function test_the_wake_up_endpoint_is_rate_limited(): void
    {
        config(['gemini.embedding.resume_token' => 'a-long-random-test-secret-0123456789']);

        foreach (range(1, 20) as $attempt) {
            $this->postJson('/internal/embeddings/resume')->assertForbidden();
        }

        $this->postJson('/internal/embeddings/resume')->assertStatus(429);
    }

    // ---- Recovery concurrency and run ownership -------------------------------

    private function okBatch(int $items)
    {
        return Http::response(['embeddings' => array_fill(0, $items, ['values' => array_merge([2.0], array_fill(0, 1023, 1.0))])]);
    }

    public function test_a_sweep_cannot_take_a_document_while_its_job_is_running(): void
    {
        // Every timer says "lost" so that only the job's lock can protect it.
        config(['gemini.embedding.recovery_grace_seconds' => 0, 'gemini.embedding.recovery_stalled_minutes' => 0]);
        $document = $this->document(4);
        $swept = null;

        // The sweep runs while the job is waiting for Gemini.
        $this->failures = [function () use (&$swept) {
            $swept = app(EmbeddingRecovery::class)->resumeLost();

            return $this->okBatch(4);
        }];

        $this->startIndexing($document);

        $this->assertSame(0, $swept);
        $this->assertSame('ready', $document->fresh()->embedding_status);
        $this->assertSame([4], $this->requestItems());
        $this->assertStoredExactlyOnce($document, 4);
        Queue::assertNothingPushed();
    }

    public function test_a_held_lock_means_a_job_is_active_and_blocks_recovery(): void
    {
        config(['gemini.embedding.recovery_grace_seconds' => 0, 'gemini.embedding.recovery_stalled_minutes' => 0]);
        $document = $this->document(2, ['embedding_status' => 'processing', 'embedding_run' => (string) Str::uuid(), 'embedding_resume_at' => now()->subHour()]);

        $lock = Cache::lock('embedding-'.$document->id, 60);
        $this->assertTrue($lock->get());
        $this->assertSame(0, app(EmbeddingRecovery::class)->resumeLost());
        $this->assertSame('processing', $document->fresh()->embedding_status);
        Queue::assertNothingPushed();

        $lock->release();
        $this->assertSame(1, app(EmbeddingRecovery::class)->resumeLost());
    }

    public function test_recovery_rechecks_the_document_under_a_row_lock(): void
    {
        $recovery = app(EmbeddingRecovery::class);
        $run = (string) Str::uuid();
        $document = $this->document(2, ['embedding_status' => 'processing', 'embedding_run' => $run, 'embedding_resume_at' => now()->subHour()]);

        // A candidate chosen earlier that no longer qualifies is left alone.
        $this->assertFalse($recovery->takeOver($document->id, fn ($query) => $query->where('embedding_status', 'paused')));
        $this->assertSame($run, $document->fresh()->embedding_run);
        $this->assertSame('processing', $document->fresh()->embedding_status);

        // Two sweeps, one after the other: only the first takes the document.
        $this->assertSame(1, $recovery->resumeLost());
        $this->assertSame(0, $recovery->resumeLost());
        $this->assertFalse($recovery->takeOver($document->id, fn ($query) => $query->where('embedding_status', 'processing')));
        Queue::assertPushed(GenerateDocumentEmbeddings::class, 1);
    }

    public function test_stale_jobs_cannot_reclaim_a_recovered_document_or_call_gemini(): void
    {
        $oldRun = (string) Str::uuid();
        $document = $this->document(4, ['embedding_status' => 'processing', 'embedding_run' => $oldRun, 'embedding_resume_at' => now()->subHour()]);

        $this->assertSame(1, app(EmbeddingRecovery::class)->resumeLost());
        $reserved = $document->fresh()->embedding_run;
        $recovered = $this->lastJob();
        $this->assertSame($reserved, $recovered->runId);

        // Queued jobs of the lost chain, including one from an older release,
        // run before the recovery job.
        foreach ([new GenerateDocumentEmbeddings($document->id, $oldRun), new GenerateDocumentEmbeddings($document->id), tap(new GenerateDocumentEmbeddings($document->id), fn ($job) => $job->runId = null)] as $stale) {
            $this->runJob($stale);
        }

        $this->assertSame(0, Http::recorded()->count());
        $this->assertSame('pending', $document->fresh()->embedding_status);
        $this->assertSame($reserved, $document->fresh()->embedding_run);
        $this->assertSame(0, $document->chunks()->count());

        // Their failure handler must not mark the recovered document as failed.
        (new GenerateDocumentEmbeddings($document->id, $oldRun))->failed(new RuntimeException('Timeout'));
        $this->assertSame('pending', $document->fresh()->embedding_status);

        $this->runJob($recovered);

        $this->assertSame('ready', $document->fresh()->embedding_status);
        $this->assertSame([4], $this->requestItems());
        $this->assertStoredExactlyOnce($document, 4);

        // And once it is done, the old jobs still do nothing.
        $this->runJob(new GenerateDocumentEmbeddings($document->id, $oldRun));
        $this->assertSame([4], $this->requestItems());
    }

    public function test_processing_a_document_joins_the_run_reserved_on_it(): void
    {
        $run = (string) Str::uuid();
        $document = $this->document(2, ['embedding_run' => $run]);

        (new ProcessDocument($document->id))->handle(\Mockery::mock(PdfExtractionService::class));

        Queue::assertPushed(GenerateDocumentEmbeddings::class, fn ($job) => $job->runId === $run);
    }

    public function test_the_embed_command_reserves_a_new_run_for_failed_documents(): void
    {
        $oldRun = (string) Str::uuid();
        $failed = $this->document(2, ['embedding_status' => 'failed', 'embedding_run' => $oldRun]);
        $processing = $this->document(2, ['embedding_status' => 'processing', 'embedding_run' => (string) Str::uuid()]);

        $this->artisan('documents:embed')->assertSuccessful();

        Queue::assertPushed(GenerateDocumentEmbeddings::class, 1);
        $this->assertNotSame($oldRun, $failed->fresh()->embedding_run);
        $this->assertSame($failed->fresh()->embedding_run, $this->lastJob()->runId);
        $this->assertSame('processing', $processing->fresh()->embedding_status);

        $this->runJob(new GenerateDocumentEmbeddings($failed->id, $oldRun));
        $this->assertSame(0, Http::recorded()->count());
    }

    // ---- Reuse: deletion, authorization, compatibility -----------------------

    public function test_deleting_a_document_removes_the_vectors_that_could_be_reused(): void
    {
        $source = $this->document(4);
        $user = User::factory()->create();
        $source->organization->users()->attach($user->id, ['role' => 'owner']);
        $this->indexAll($source);
        $sent = Http::recorded()->count();

        $this->actingAs($user)
            ->deleteJson("/organizations/{$source->organization_id}/documents/{$source->id}")
            ->assertNoContent();

        $this->assertSame(0, DB::table('document_chunks')->where('document_id', $source->id)->count());

        // The same text in the same workspace must be embedded again.
        $copy = $this->document(4, [], $source->organization);
        $this->indexAll($copy);

        $this->assertSame($sent + 1, Http::recorded()->count());
        $this->assertSame(0, (int) DB::table('embedding_daily_usage')->value('cache_hits'));
    }

    public function test_only_members_with_permission_can_delete_so_vectors_stay_protected(): void
    {
        $source = $this->document(2);
        $viewer = User::factory()->create();
        $outsider = User::factory()->create();
        $source->organization->users()->attach($viewer->id, ['role' => 'viewer']);
        $this->indexAll($source);

        $this->actingAs($viewer)
            ->deleteJson("/organizations/{$source->organization_id}/documents/{$source->id}")
            ->assertForbidden();
        $this->actingAs($outsider)
            ->deleteJson("/organizations/{$source->organization_id}/documents/{$source->id}")
            ->assertForbidden();

        $this->assertSame(2, $source->chunks()->count());
    }

    public function test_an_unauthorized_search_never_reaches_the_embedding_cache_or_gemini(): void
    {
        $document = $this->document(2);
        $outsider = User::factory()->create();

        try {
            app(VectorSearchService::class)->search($outsider, $document->organization, 'holiday policy');
            $this->fail('The search must be refused.');
        } catch (AuthorizationException) {
            // expected
        }

        Http::assertNothingSent();
        $this->assertFalse(Cache::has('query-embedding:'.hash('sha256', implode('|', ['gemini', 'gemini-embedding-001', $document->organization_id, 'holiday policy']))));
    }

    public function test_vectors_of_another_model_are_never_reused(): void
    {
        config(['services.ollama.embedding_model' => 'older-embedding-model']);
        $first = $this->document(3);
        $this->indexAll($first);
        $oldVectors = $this->vectors($first);

        config(['services.ollama.embedding_model' => 'gemini-embedding-001']);
        $second = $this->document(3, [], $first->organization);
        $this->indexAll($second);

        $this->assertSame([3, 3], $this->requestItems());
        $this->assertSame($oldVectors, $this->vectors($first));
        $this->assertSame(['gemini-embedding-001'], $second->chunks()->pluck('embedding_model')->unique()->values()->all());
    }

    // ---- Migration and defaults -------------------------------------------------

    public function test_the_migration_keeps_existing_documents_chunks_and_usage(): void
    {
        $path = 'database/migrations/2026_12_18_000000_add_embedding_reuse_and_chunking_support.php';
        Artisan::call('migrate:rollback', ['--path' => $path, '--force' => true]);

        // Data as the previous release left it.
        $document = $this->document(2, ['embedding_status' => 'ready', 'chunk_count' => 2, 'embedding_model' => 'gemini-embedding-001', 'embedded_at' => now()]);
        $vector = json_encode(array_merge([0.5], array_fill(0, 1023, 0.25)));

        foreach ([0, 1] as $index) {
            DB::table('document_chunks')->insert([
                'organization_id' => $document->organization_id, 'document_id' => $document->id, 'chunk_index' => $index,
                'page_number' => $index + 1, 'content' => "Chunk {$index}", 'word_count' => 2,
                'content_hash' => hash('sha256', "Chunk {$index}"), 'embedding_model' => 'gemini-embedding-001',
                'embedding' => $vector, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        DB::table('embedding_daily_usage')->insert(['day' => '2026-12-16', 'items' => 123]);
        $documentBefore = (array) DB::table('documents')->where('id', $document->id)->first();
        $chunksBefore = DB::table('document_chunks')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();

        Artisan::call('migrate', ['--path' => $path, '--force' => true]);

        $documentAfter = (array) DB::table('documents')->where('id', $document->id)->first();
        $this->assertSame($documentBefore, array_intersect_key($documentAfter, $documentBefore));
        $this->assertNull($documentAfter['chunking']);
        $this->assertNull($documentAfter['embedding_pause_reason']);
        $this->assertSame($chunksBefore, DB::table('document_chunks')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());

        $usage = DB::table('embedding_daily_usage')->where('day', '2026-12-16')->first();
        $this->assertSame(123, (int) $usage->items);
        $this->assertSame([0, 0, 0], [(int) $usage->requests, (int) $usage->rejected, (int) $usage->cache_hits]);

        // A document that was half way keeps its saved chunks and finishes.
        $partial = $this->document(4, ['embedding_total' => 4]);
        $this->indexAll($partial);
        $this->assertSame('ready', $partial->fresh()->embedding_status);
        $this->assertSame('standard', $partial->fresh()->chunking['name']);
    }

    public function test_adaptive_chunking_is_disabled_by_default(): void
    {
        $this->assertStringContainsString(
            "env('GEMINI_ADAPTIVE_CHUNKING', false)",
            file_get_contents(base_path('config/gemini.php'))
        );
        $this->assertStringContainsString('GEMINI_ADAPTIVE_CHUNKING=false', file_get_contents(base_path('.env.example')));
    }

    public function test_a_job_survives_several_interruptions(): void
    {
        $this->assertGreaterThanOrEqual(6, (new GenerateDocumentEmbeddings(1))->tries);
        $this->assertLessThan(config('queue.connections.database.retry_after'), (new GenerateDocumentEmbeddings(1))->timeout + 30);
    }

    // ---- Adaptive chunking -----------------------------------------------

    public function test_large_documents_use_bigger_chunks_that_keep_pages_and_citations(): void
    {
        config(['gemini.chunking.adaptive' => true, 'gemini.chunking.threshold_chunks' => 30]);
        $pages = $this->pagesOfWords(20, 160);

        $standard = $this->document(1, ['extracted_pages' => $pages]);
        config(['gemini.chunking.adaptive' => false]);
        $this->indexAll($standard);
        $standardItems = array_sum($this->requestItems());

        config(['gemini.chunking.adaptive' => true]);
        $large = $this->document(1, ['extracted_pages' => $pages]);
        $this->indexAll($large);
        $largeItems = array_sum($this->requestItems()) - $standardItems;

        $this->assertSame(60, $standardItems);
        $this->assertSame(20, $largeItems);
        $this->assertSame('large', $large->fresh()->chunking['name']);
        $this->assertSame('standard', $standard->fresh()->chunking['name']);

        // Citations: every chunk sits inside the page it names.
        $byPage = array_column($pages, 'content', 'page_number');

        foreach ($large->chunks()->get() as $chunk) {
            $this->assertStringContainsString($chunk->content, $byPage[$chunk->page_number]);
        }
        $this->assertSame(range(1, 20), $large->chunks()->orderBy('chunk_index')->pluck('page_number')->all());
    }

    public function test_the_stored_chunking_survives_config_changes_while_resuming(): void
    {
        config(['gemini.chunking.adaptive' => true, 'gemini.chunking.threshold_chunks' => 30, 'gemini.embedding.batch_size' => 5, 'gemini.embedding.batches_per_job' => 1]);
        $document = $this->document(1, ['extracted_pages' => $this->pagesOfWords(20, 160)]);

        $this->startIndexing($document);
        $this->assertSame(5, $document->fresh()->embedding_processed);

        // The settings change while the document is half way.
        config(['gemini.chunking.adaptive' => false, 'gemini.chunking.large_size' => 100, 'gemini.chunking.large_min_tail' => 0]);
        $this->work();

        $document->refresh();
        $this->assertSame('ready', $document->embedding_status);
        $this->assertSame(20, $document->chunk_count);
        $this->assertSame(20, array_sum($this->requestItems()));
        $this->assertStoredExactlyOnce($document, 20);
    }

    public function test_documents_started_before_chunking_was_stored_keep_the_standard_size(): void
    {
        config(['gemini.chunking.adaptive' => true, 'gemini.chunking.threshold_chunks' => 30]);
        // An older release had already started this document.
        $document = $this->document(1, ['extracted_pages' => $this->pagesOfWords(20, 160), 'embedding_total' => 60]);

        $this->indexAll($document);

        $this->assertSame('standard', $document->fresh()->chunking['name']);
        $this->assertSame(60, $document->fresh()->chunk_count);
    }

    public function test_ollama_and_small_documents_always_use_the_standard_size(): void
    {
        config(['gemini.chunking.adaptive' => true, 'gemini.chunking.threshold_chunks' => 30]);
        $small = $this->document(1, ['extracted_pages' => $this->pagesOfWords(3, 160)]);
        $this->indexAll($small);
        $this->assertSame('standard', $small->fresh()->chunking['name']);

        config([
            'gemini.provider' => 'ollama',
            'services.ollama.base_url' => 'https://gemini.test',
            'services.ollama.embedding_model' => 'mxbai-embed-large',
            'services.ollama.embedding_dimensions' => 1024,
        ]);
        $this->failures = array_fill(0, 20, fn () => Http::response([
            'embeddings' => array_fill(0, 4, array_fill(0, 1024, 0.1)),
        ]));
        $large = $this->document(1, ['extracted_pages' => $this->pagesOfWords(20, 160)]);
        $this->indexAll($large);

        $this->assertSame('standard', $large->fresh()->chunking['name']);
        $this->assertSame(60, $large->fresh()->chunk_count);
    }

    public function test_adaptive_selection_keeps_standard_chunks_unless_enabled_and_large(): void
    {
        config(['gemini.chunking.threshold_chunks' => 10]);
        $service = app(ChunkingService::class);
        $large = $this->pagesOfWords(10, 160);

        $this->assertSame('standard', $service->selectProfile($large, false)['name']);
        $this->assertSame('standard', $service->selectProfile($this->pagesOfWords(1, 160), true)['name']);
        $this->assertSame(
            ['name' => 'large', 'size' => 150, 'overlap' => 25, 'min_tail' => 50],
            $service->selectProfile($large, true)
        );
    }

    // ---- Query embeddings --------------------------------------------------

    public function test_one_question_is_embedded_once_per_workspace(): void
    {
        $service = app(EmbeddingService::class);
        $embedCalls = fn () => Http::recorded()->filter(fn ($pair) => str_ends_with($pair[0]->url(), ':embedContent'))->count();

        $first = $service->generateQuery('How many holiday days?', 1);
        $again = $service->generateQuery('How many holiday days?', 1);
        $this->assertSame($first, $again);
        $this->assertSame(1, $embedCalls());

        // Another workspace never shares the cached question.
        $service->generateQuery('How many holiday days?', 2);
        $this->assertSame(2, $embedCalls());

        // A different question, and callers without a workspace, are not cached.
        $service->generateQuery('Other question', 1);
        $service->generateQuery('How many holiday days?');
        $service->generateQuery('How many holiday days?');
        $this->assertSame(5, $embedCalls());
    }

    // ---- Restored configuration and summaries -------------------------------

    public function test_summary_and_converter_settings_exist(): void
    {
        $settings = require base_path('config/documind_advanced.php');

        $this->assertSame(120, $settings['summary_max_chunks']);
        $this->assertArrayHasKey('converter_url', $settings);
        $this->assertArrayHasKey('converter_token', $settings);
    }

    public function test_a_summary_can_be_queued_within_the_chunk_limit_only(): void
    {
        $user = User::factory()->create();
        $document = $this->document(1, ['embedding_status' => 'ready']);
        $document->organization->users()->attach($user->id, ['role' => 'owner']);

        foreach (range(0, 2) as $index) {
            DB::table('document_chunks')->insert([
                'organization_id' => $document->organization_id, 'document_id' => $document->id,
                'chunk_index' => $index, 'page_number' => 1, 'content' => "Chunk {$index}",
                'word_count' => 2, 'content_hash' => hash('sha256', "Chunk {$index}"),
                'embedding_model' => 'gemini-embedding-001', 'embedding' => json_encode(array_fill(0, 1024, 0.1)),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $url = "/organizations/{$document->organization_id}/advanced/summaries";
        $payload = ['document_id' => $document->id, 'style' => 'detailed'];

        $this->actingAs($user)->postJson($url, $payload)->assertSuccessful();
        Queue::assertPushed(ProcessSummaryBatch::class, 1);

        config(['documind_advanced.summary_max_chunks' => 2]);
        $this->actingAs($user)->postJson($url, $payload)->assertUnprocessable();
    }

    // ---- PostgreSQL ----------------------------------------------------------

    public function test_keyword_search_cites_the_right_page_for_adaptive_chunks(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Keyword search requires PostgreSQL.');
        }

        config(['gemini.chunking.adaptive' => true, 'gemini.chunking.threshold_chunks' => 30]);
        $markers = ['zebra', 'quokka', 'narwhal', 'axolotl', 'pangolin', 'okapi', 'lemur', 'tapir', 'ocelot', 'dugong'];
        $pages = array_map(fn (int $page) => [
            'page_number' => $page,
            'content' => implode(' ', array_merge(array_fill(0, 70, 'filler'), [$markers[$page - 1]], array_fill(0, 89, 'filler'))),
        ], range(1, 10));
        $document = $this->document(1, ['extracted_pages' => array_merge($pages, $this->pagesOfWords(10, 160) ? [] : [])]);
        $document->update(['extracted_pages' => array_merge($pages, array_map(
            fn (array $page) => ['page_number' => $page['page_number'] + 10] + $page,
            $this->pagesOfWords(10, 160)
        ))]);
        $user = User::factory()->create();
        $document->organization->users()->attach($user->id, ['role' => 'owner']);

        $this->indexAll($document);

        $this->assertSame('large', $document->fresh()->chunking['name']);

        foreach ($markers as $index => $marker) {
            $hits = app(KeywordSearchService::class)->search($user, $document->organization, $marker, 3);

            $this->assertNotEmpty($hits);
            $this->assertSame($index + 1, (int) $hits[0]['page_number']);
        }
    }
}
