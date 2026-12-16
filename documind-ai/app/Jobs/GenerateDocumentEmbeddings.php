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
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Embeds one bounded slice of a document, stores it and queues the next slice.
 *
 * Chunks are only searchable once the document is marked "ready", which happens
 * after the last chunk is stored.
 */
class GenerateDocumentEmbeddings implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    // Stays below the queue connection's retry_after (330 seconds by default).
    public int $timeout = 200;

    public array $backoff = [15, 60, 120];

    // Not promoted: jobs serialized before this property existed have no value.
    public ?string $runId = null;

    /** No new batch is started after this many seconds of one job. */
    private const TIME_BUDGET = 60;

    private const LOCK_SECONDS = 230;

    // Stable across retries for jobs queued by an older release.
    private const LEGACY_RUN = '00000000-0000-0000-0000-000000000000';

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

        if (! $lock->get()) {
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
            return null;
        }

        $chunks = $chunker->chunk($document->extracted_pages ?? []);

        if (empty($chunks)) {
            throw new RuntimeException('No chunks generated.');
        }

        $gemini = config('gemini.provider') === 'gemini';
        $model = config('services.ollama.embedding_model');
        $pending = $this->pendingChunks($document, $chunks, $model);

        if ($pending === null) {
            return null;
        }

        $batchSize = $gemini
            ? max(1, min(100, (int) config('gemini.embedding.batch_size'),
                (int) config('gemini.embedding.items_per_minute'),
                $budget->limit() > 0 ? $budget->limit() : 100))
            : max(1, min(32, (int) config('services.ollama.embedding_batch_size', 4)));

        $batches = array_chunk($pending, $batchSize);
        $limit = max(1, (int) config('gemini.embedding.batches_per_job'));

        foreach ($batches as $number => $batch) {
            if ($number >= $limit || now()->getTimestamp() - $started >= self::TIME_BUDGET) {
                return 0;
            }

            $texts = array_column($batch, 'content');

            if ($gemini) {
                $tokens = array_sum(array_map(
                    fn (string $text) => (int) ceil(mb_strlen($text) / 4),
                    $texts
                ));
                $day = $budget->reserve(count($texts));

                if ($day === null) {
                    return $this->pauseUntilReset($budget);
                }

                $wait = $limiter->reserve(count($texts), $tokens);

                if ($wait > 0) {
                    $budget->release($day, count($texts));

                    return $this->postpone('processing', $wait);
                }
            }

            try {
                $result = $embeddingService->generate($texts);
            } catch (GeminiRateLimitException $exception) {
                return $this->rateLimited($exception, $budget);
            }

            if (! $this->persist($batch, $result, $model)) {
                return null;
            }
        }

        $this->complete(count($chunks), $model);

        return null;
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

            if ($sameRun) {
                if ($document->embedding_status === 'failed' || $waiting) {
                    return null;
                }
            } elseif (
                ($document->embedding_status === 'processing' && $document->embedding_run !== null)
                || ($document->embedding_status === 'paused' && $waiting)
            ) {
                return null;
            }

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

    private function persist(array $batch, array $result, string $model): bool
    {
        return DB::transaction(function () use ($batch, $result, $model) {
            $document = $this->lockOwned();

            if (! $document) {
                return false;
            }

            $rows = [];

            foreach ($batch as $index => $chunk) {
                $rows[] = [
                    'organization_id' => $document->organization_id,
                    'document_id' => $document->id,
                    'chunk_index' => $chunk['chunk_index'],
                    'page_number' => $chunk['page_number'],
                    'content' => $chunk['content'],
                    'word_count' => $chunk['word_count'],
                    'content_hash' => $chunk['content_hash'],
                    'embedding_model' => $model,
                    'embedding' => json_encode($result['embeddings'][$index], JSON_THROW_ON_ERROR),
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
                'embedding_tokens' => $document->embedding_tokens + $result['tokens'],
                'embedding_retries' => 0,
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
                'embedding_error' => null,
                'embedded_at' => now(),
            ]);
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

    private function pauseUntilReset(EmbeddingDailyBudget $budget): ?int
    {
        // Jitter keeps paused documents from all resuming in the same second.
        $delay = $budget->nextReset()->getTimestamp() - now()->getTimestamp() + random_int(60, 900);

        return $this->postpone('paused', $delay, ['embedding_retries' => 0]);
    }

    private function rateLimited(
        GeminiRateLimitException $exception,
        EmbeddingDailyBudget $budget
    ): ?int {
        $retries = (int) Document::whereKey($this->documentId)->value('embedding_retries') + 1;

        // Repeated 429s without a stated daily limit are treated the same way:
        // wait for the quota reset instead of hammering the API.
        if ($exception->dailyQuota || $retries > (int) config('gemini.embedding.max_retries')) {
            return $this->pauseUntilReset($budget);
        }

        $base = max(1, (int) config('gemini.embedding.backoff_base'));
        $backoff = min(
            (int) config('gemini.embedding.backoff_max'),
            $base * 2 ** min($retries - 1, 10)
        );
        $delay = max($exception->retryAfter ?? 0, $backoff) + random_int(1, $base);

        return $this->postpone('processing', $delay, ['embedding_retries' => $retries]);
    }

    public function failed(Throwable $exception): void
    {
        $this->runId ??= self::LEGACY_RUN;

        // Stored chunks are kept so that Reprocess can resume from them.
        Document::whereKey($this->documentId)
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

        report($exception);
    }
}
