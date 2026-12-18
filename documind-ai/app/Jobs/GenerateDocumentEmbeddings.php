<?php

namespace App\Jobs;

use App\Exceptions\GeminiRateLimitException;
use App\Models\Document;
use App\Services\ChunkingService;
use App\Services\EmbeddingDailyBudget;
use App\Services\EmbeddingRateLimiter;
use App\Services\EmbeddingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Embeds one bounded slice of a document, stores it and queues the next slice.
 *
 * Chunks are only searchable once the document is marked "ready", which happens
 * after the last chunk is stored.
 *
 * Why a document can be paused (embedding_pause_reason):
 *  - budget:         the application's own daily item budget is used up
 *  - provider_daily: Gemini reported that its daily quota is exhausted
 *  - provider_limit: Gemini kept answering 429 without naming a daily quota
 * A short rate limit is not a pause; the document keeps "processing" and the
 * next slice is queued after the wait.
 */
class GenerateDocumentEmbeddings implements ShouldQueue
{
    use Queueable;

    // Interrupted attempts (restarts, timeouts) and errors share these tries.
    public int $tries = 8;

    // Stays below the queue connection's retry_after (330 seconds by default).
    public int $timeout = 200;

    public array $backoff = [15, 60, 120, 300];

    // Not promoted: jobs serialized before this property existed have no value.
    public ?string $runId = null;

    /** No new batch is started after this many seconds of one job. */
    private const TIME_BUDGET = 60;

    private const LOCK_SECONDS = 230;

    // Stable across retries for jobs queued by an older release.
    private const LEGACY_RUN = '00000000-0000-0000-0000-000000000000';

    private ?int $organizationId = null;

    public function __construct(
        public int $documentId,
        ?string $runId = null
    ) {
        $this->runId = $runId ?? (string) Str::uuid();
    }

    public function handle(
        ChunkingService $chunker,
        EmbeddingService $embeddingService,
        EmbeddingRateLimiter $limiter,
        EmbeddingDailyBudget $budget
    ): void {
        $this->runId ??= self::LEGACY_RUN;

        $lock = Cache::lock('embedding-'.$this->documentId, self::LOCK_SECONDS);

        // Waits a moment so that a short hold (recovery sweep) does not drop
        // a due job; a job that is really running keeps the lock longer.
        // Wall-clock independent (a frozen test clock cannot make it spin).
        $acquired = false;

        for ($attempt = 0; $attempt < 25 && ! $acquired; $attempt++) {
            $acquired = $lock->get();

            if (! $acquired) {
                usleep(200_000);
            }
        }

        if (! $acquired) {
            $this->log('lock_busy');

            return;
        }

        try {
            $delay = $this->process($chunker, $embeddingService, $limiter, $budget);
        } finally {
            $lock->release();
        }

        // Queued after the lock is free so the next job can take it.
        if ($delay !== null) {
            $next = self::dispatch($this->documentId, $this->runId);

            if ($delay > 0) {
                $next->delay($delay);
            }
        }
    }

    /**
     * @return int|null seconds before the next job, or null when no job is needed.
     */
    private function process(
        ChunkingService $chunker,
        EmbeddingService $embeddingService,
        EmbeddingRateLimiter $limiter,
        EmbeddingDailyBudget $budget
    ): ?int {
        $started = now()->getTimestamp();
        $document = $this->claim();

        if (! $document) {
            $this->log('stale_job');

            return null;
        }

        $this->organizationId = $document->organization_id;

        $gemini = config('gemini.provider') === 'gemini';
        $model = config('services.ollama.embedding_model');
        $profile = $this->profileFor($document, $chunker, $gemini);

        if ($profile === null) {
            return null;
        }

        $chunks = $chunker->chunk(
            $document->extracted_pages ?? [],
            $profile['size'],
            $profile['overlap'],
            $profile['min_tail'] ?? 0
        );

        if (empty($chunks)) {
            throw new RuntimeException('No chunks generated.');
        }

        $queue = $this->pendingChunks($document, $chunks, $model);

        if ($queue === null) {
            return null;
        }

        $batchSize = $gemini
            ? max(1, min(100, (int) config('gemini.embedding.batch_size'),
                (int) config('gemini.embedding.items_per_minute'),
                $budget->limit() > 0 ? $budget->limit() : 100))
            : max(1, min(32, (int) config('services.ollama.embedding_batch_size', 4)));

        $limit = max(1, (int) config('gemini.embedding.batches_per_job'));
        $retries = (int) $document->embedding_retries;
        $probing = $document->embedding_pause_reason === 'provider_limit';
        $batches = 0;

        while ($queue !== []) {
            if ($batches >= $limit || now()->getTimestamp() - $started >= self::TIME_BUDGET) {
                return 0;
            }

            // After a 429 only a small probe is sent, so a refused request
            // costs little quota; full batches return once one succeeds.
            $size = $probing
                ? min($batchSize, 2)
                : max(1, intdiv($batchSize, 2 ** min($retries, 5)));
            $window = array_slice($queue, 0, $size);

            // Identical text already embedded in this workspace costs no request.
            $known = $this->reusableVectors($document, $window, $model);
            $reused = array_values(array_filter(
                $window,
                fn (array $chunk) => isset($known[$chunk['content_hash']])
            ));

            if ($reused !== []) {
                if (! $this->persist($reused, $known, 0)) {
                    return null;
                }

                $budget->note($budget->today(), 'cache_hits', count($reused));
                $queue = $this->without($queue, $reused);
                $this->log('reused', ['chunks' => count($reused)]);
            }

            $misses = array_values(array_filter(
                $window,
                fn (array $chunk) => ! isset($known[$chunk['content_hash']])
            ));

            if ($misses === []) {
                continue;
            }

            // One request item per distinct text.
            $unique = [];

            foreach ($misses as $chunk) {
                $unique[$chunk['content_hash']] ??= $chunk['content'];
            }

            $hashes = array_keys($unique);
            $day = $budget->today();

            if ($gemini) {
                [$day, $granted] = $budget->reserveUpTo(count($hashes));

                if ($granted === 0) {
                    return $this->pauseUntilReset($budget, 'budget');
                }

                // Use what is left of the day's budget instead of waiting.
                $hashes = array_slice($hashes, 0, $granted);
            }

            $texts = array_map(fn (string $hash) => $unique[$hash], $hashes);

            if ($gemini) {
                $tokens = array_sum(array_map(
                    fn (string $text) => (int) ceil(mb_strlen($text) / 4),
                    $texts
                ));
                $wait = $limiter->reserve(count($texts), $tokens);

                if ($wait > 0) {
                    $budget->release($day, count($texts));
                    $this->log('minute_limit_wait', ['wait' => $wait]);

                    return $this->postpone('processing', $wait);
                }
            }

            try {
                $result = $embeddingService->generate($texts);
            } catch (GeminiRateLimitException $exception) {
                $budget->note($day, 'requests');
                $budget->note($day, 'rejected');

                return $this->rateLimited($exception, $budget, count($texts));
            }

            $budget->note($day, 'requests');

            $vectors = [];

            foreach ($hashes as $index => $hash) {
                $vectors[$hash] = json_encode($result['embeddings'][$index], JSON_THROW_ON_ERROR);
            }

            $served = array_values(array_filter(
                $misses,
                fn (array $chunk) => isset($vectors[$chunk['content_hash']])
            ));

            if (! $this->persist($served, $vectors, $result['tokens'])) {
                return null;
            }

            $queue = $this->without($queue, $served);
            $batches++;
            $retries = 0;
            $probing = false;
            $this->log('batch_stored', [
                'items' => count($texts),
                'chunks' => count($served),
                'remaining' => count($queue),
                'tokens' => $result['tokens'],
            ]);
        }

        $this->complete(count($chunks), $model);

        return null;
    }

    private function without(array $queue, array $done): array
    {
        $indexes = array_flip(array_column($done, 'chunk_index'));

        return array_values(array_filter(
            $queue,
            fn (array $chunk) => ! isset($indexes[$chunk['chunk_index']])
        ));
    }

    /** Take ownership of the document, or return null if this job is stale. */
    private function claim(): ?Document
    {
        return DB::transaction(function () {
            $document = Document::query()->whereKey($this->documentId)->lockForUpdate()->first();

            if (
                ! $document ||
                $document->status !== 'ready' ||
                $document->embedding_status === 'ready'
            ) {
                return null;
            }

            $sameRun = $document->embedding_run === $this->runId;
            $waiting = $document->embedding_resume_at?->isFuture() ?? false;

            // A job of another run is stale, whatever the document's status:
            // the document belongs to the run recorded on it (null means no
            // run owns it yet, for example a document from an older release).
            if ($document->embedding_run !== null && ! $sameRun) {
                return null;
            }

            if ($sameRun && ($document->embedding_status === 'failed' || $waiting)) {
                return null;
            }

            // Marks the document as alive for the recovery sweep.
            $document->touch();

            $document->update([
                'embedding_status' => 'processing',
                'embedding_run' => $this->runId,
                'embedding_resume_at' => null,
                'embedding_retries' => $sameRun ? $document->embedding_retries : 0,
                'embedding_error' => null,
            ]);

            return $document;
        });
    }

    /** Lock the document only if this run still owns it. */
    private function lockOwned(): ?Document
    {
        return Document::query()
            ->whereKey($this->documentId)
            ->where('embedding_run', $this->runId)
            ->where('embedding_status', 'processing')
            ->lockForUpdate()
            ->first();
    }

    /**
     * The chunk size stored for this document, chosen once.
     *
     * A document that already started indexing without a stored size keeps the
     * standard one, so its saved chunks stay valid.
     */
    private function profileFor(Document $document, ChunkingService $chunker, bool $gemini): ?array
    {
        $stored = $document->chunking;

        if (is_array($stored) && isset($stored['size'], $stored['overlap'])) {
            return $stored;
        }

        $adaptive = $gemini
            && (bool) config('gemini.chunking.adaptive')
            && (int) $document->embedding_total === 0;

        $profile = $chunker->selectProfile($document->extracted_pages ?? [], $adaptive);

        return DB::transaction(function () use ($profile) {
            $document = $this->lockOwned();

            if (! $document) {
                return null;
            }

            $document->update(['chunking' => $profile]);
            $this->log('chunking_selected', $profile);

            return $profile;
        });
    }

    /** Chunks that are not yet stored with the same content and model. */
    private function pendingChunks(Document $document, array $chunks, string $model): ?array
    {
        return DB::transaction(function () use ($chunks, $model) {
            $document = $this->lockOwned();

            if (! $document) {
                return null;
            }

            $document->chunks()->where('chunk_index', '>=', count($chunks))->delete();

            $stored = $document->chunks()
                ->where('embedding_model', $model)
                ->pluck('content_hash', 'chunk_index');

            $pending = array_values(array_filter(
                $chunks,
                fn (array $chunk) => $stored->get($chunk['chunk_index']) !== $chunk['content_hash']
            ));

            $document->update([
                'embedding_total' => count($chunks),
                'embedding_processed' => count($chunks) - count($pending),
                'chunk_count' => 0,
            ]);

            return $pending;
        });
    }

    /**
     * Vectors already stored in the same workspace for identical text and model.
     *
     * Never crosses workspaces: organization_id is part of the lookup.
     *
     * @return array<string, string> vector text by content hash
     */
    private function reusableVectors(Document $document, array $window, string $model): array
    {
        return DB::table('document_chunks')
            ->where('organization_id', $document->organization_id)
            ->where('embedding_model', $model)
            ->whereIn('content_hash', array_column($window, 'content_hash'))
            ->orderBy('id')
            ->get(['content_hash', 'embedding'])
            ->unique('content_hash')
            ->pluck('embedding', 'content_hash')
            ->map(fn ($vector) => is_string($vector) ? $vector : json_encode($vector))
            ->all();
    }

    /** @param array<string, string> $vectors vector text by content hash */
    private function persist(array $chunks, array $vectors, int $tokens): bool
    {
        return DB::transaction(function () use ($chunks, $vectors, $tokens) {
            $document = $this->lockOwned();

            if (! $document) {
                return false;
            }

            $model = config('services.ollama.embedding_model');
            $rows = [];

            foreach ($chunks as $chunk) {
                $rows[] = [
                    'organization_id' => $document->organization_id,
                    'document_id' => $document->id,
                    'chunk_index' => $chunk['chunk_index'],
                    'page_number' => $chunk['page_number'],
                    'content' => $chunk['content'],
                    'word_count' => $chunk['word_count'],
                    'content_hash' => $chunk['content_hash'],
                    'embedding_model' => $model,
                    'embedding' => $vectors[$chunk['content_hash']],
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            // unique(document_id, chunk_index) makes repeated work harmless.
            DB::table('document_chunks')->upsert(
                $rows,
                ['document_id', 'chunk_index'],
                ['page_number', 'content', 'word_count', 'content_hash', 'embedding_model', 'embedding', 'updated_at']
            );

            $document->update([
                'embedding_processed' => min($document->embedding_total, $document->embedding_processed + count($rows)),
                'embedding_tokens' => $document->embedding_tokens + $tokens,
                'embedding_retries' => 0,
                'embedding_pause_reason' => null,
            ]);

            return true;
        });
    }

    private function complete(int $total, string $model): void
    {
        DB::transaction(function () use ($total, $model) {
            $document = $this->lockOwned();

            if (! $document) {
                return;
            }

            if ($document->chunks()->where('embedding_model', $model)->count() !== $total) {
                throw new RuntimeException('Stored chunks do not match the document.');
            }

            $document->update([
                'embedding_status' => 'ready',
                'chunk_count' => $total,
                'embedding_total' => $total,
                'embedding_processed' => $total,
                'embedding_model' => $model,
                'embedding_resume_at' => null,
                'embedding_pause_reason' => null,
                'embedding_error' => null,
                'embedded_at' => now(),
            ]);

            $this->log('completed', ['chunks' => $total, 'tokens' => $document->embedding_tokens]);
        });
    }

    private function postpone(string $status, int $delay, array $extra = []): ?int
    {
        return DB::transaction(function () use ($status, $delay, $extra) {
            $document = $this->lockOwned();

            if (! $document) {
                return null;
            }

            $document->update($extra + [
                'embedding_status' => $status,
                'embedding_resume_at' => now()->addSeconds($delay),
            ]);

            return $delay;
        });
    }

    private function pauseUntilReset(EmbeddingDailyBudget $budget, string $reason): ?int
    {
        // Jitter keeps paused documents from all resuming in the same second.
        $delay = $budget->nextReset()->getTimestamp() - now()->getTimestamp() + random_int(60, 900);

        return $this->pause($reason, $delay, [
            'used' => (int) DB::table('embedding_daily_usage')->where('day', $budget->today())->value('items'),
            'limit' => $budget->limit(),
        ]);
    }

    private function pause(string $reason, int $delay, array $context = []): ?int
    {
        $result = $this->postpone('paused', $delay, [
            'embedding_retries' => 0,
            'embedding_pause_reason' => $reason,
        ]);

        if ($result !== null) {
            $this->log('paused', ['reason' => $reason, 'delay' => $delay] + $context, 'warning');
        }

        return $result;
    }

    private function rateLimited(
        GeminiRateLimitException $exception,
        EmbeddingDailyBudget $budget,
        int $items
    ): ?int {
        $document = Document::whereKey($this->documentId)->first(['embedding_retries', 'embedding_pause_reason']);
        $retries = (int) $document?->embedding_retries + 1;
        $context = [
            'items' => $items,
            'retry' => $retries,
            'retry_after' => $exception->retryAfter,
            'quota_ids' => $exception->quotaIds,
        ];

        // Provider says the day's quota is gone, or asks for a wait of hours.
        if ($exception->dailyQuota || ($exception->retryAfter ?? 0) >= 21600) {
            return $this->pauseUntilReset($budget, 'provider_daily');
        }

        // The probe sent after an hour of unexplained 429s was refused too.
        if ($document?->embedding_pause_reason === 'provider_limit') {
            return $this->pauseUntilReset($budget, 'provider_limit');
        }

        if ($retries > (int) config('gemini.embedding.max_retries')) {
            // Unexplained 429s: look again in an hour.
            return $this->pause('provider_limit', 3600 + random_int(0, 300), $context);
        }

        $base = max(1, (int) config('gemini.embedding.backoff_base'));
        $backoff = min(
            (int) config('gemini.embedding.backoff_max'),
            $base * 2 ** min($retries - 1, 10)
        );
        $delay = max($exception->retryAfter ?? 0, $backoff) + random_int(1, $base);

        $this->log('rate_limited', ['delay' => $delay] + $context, 'warning');

        return $this->postpone('processing', $delay, ['embedding_retries' => $retries]);
    }

    public function failed(Throwable $exception): void
    {
        $this->runId ??= self::LEGACY_RUN;

        // Stored chunks are kept so that Reprocess can resume from them.
        $changed = Document::whereKey($this->documentId)
            ->whereNotIn('embedding_status', ['ready', 'paused'])
            ->where(function ($query) {
                $query->whereNull('embedding_run')
                    ->orWhere('embedding_run', $this->runId);
            })
            ->update([
                'embedding_status' => 'failed',
                'embedding_resume_at' => null,
                'embedding_error' => 'Embedding generation failed.',
            ]);

        if ($changed) {
            $this->log('failed', ['exception' => $exception::class], 'error');
        }

        report($exception);
    }

    private function log(string $event, array $context = [], string $level = 'info'): void
    {
        // Identifiers and counts only: never text, vectors or credentials.
        Log::log($level, 'embedding.'.$event, [
            'document_id' => $this->documentId,
            'organization_id' => $this->organizationId,
            'run' => $this->runId,
        ] + $context);
    }
}
