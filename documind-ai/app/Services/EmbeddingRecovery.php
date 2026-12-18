<?php

namespace App\Services;

use App\Jobs\GenerateDocumentEmbeddings;
use App\Models\Document;
use Closure;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Re-queues embedding work whose job chain was lost (restart, crash, cleared queue).
 *
 * A document is only taken over when all of these hold at the same moment:
 *  1. no job is running for it (the job's own lock can be acquired),
 *  2. under a row lock the document still meets the recovery conditions, and
 *  3. a new run id is reserved on the document in that same transaction.
 * Jobs of any earlier run then fail the run check in GenerateDocumentEmbeddings
 * and never touch the document or Gemini.
 */
class EmbeddingRecovery
{
    /** Documents whose own timers show that their job chain is gone. */
    public function resumeLost(): int
    {
        $taken = 0;

        $ids = Document::query()
            ->where('status', 'ready')
            ->where(fn ($query) => $this->lostChain($query))
            ->orderBy('id')
            ->pluck('id');

        foreach ($ids as $id) {
            if ($this->takeOver($id, fn ($query) => $this->lostChain($query))) {
                $taken++;
            }
        }

        return $taken;
    }

    /**
     * Reserve a new run for one document and queue its job.
     *
     * @param  Closure(Builder): mixed  $eligible  conditions re-checked under the row lock
     */
    public function takeOver(int $documentId, Closure $eligible): bool
    {
        // Same lock the embedding job holds while it works.
        $lock = Cache::lock('embedding-'.$documentId, 30);

        if (! $lock->get()) {
            return false;
        }

        try {
            $document = null;

            $run = DB::transaction(function () use ($documentId, $eligible, &$document) {
                $document = Document::query()
                    ->whereKey($documentId)
                    ->where('status', 'ready')
                    ->where(fn ($query) => $eligible($query))
                    ->lockForUpdate()
                    ->first();

                if (! $document) {
                    return null;
                }

                $run = (string) Str::uuid();

                $document->update([
                    'embedding_status' => 'pending',
                    'embedding_run' => $run,
                    'embedding_resume_at' => null,
                ]);

                return $run;
            });
        } finally {
            $lock->release();
        }

        if ($run === null) {
            return false;
        }

        GenerateDocumentEmbeddings::dispatch($documentId, $run);

        Log::info('embedding.recovered', [
            'document_id' => $documentId,
            'organization_id' => $document->organization_id,
            'run' => $run,
        ]);

        return true;
    }

    private function lostChain($query): void
    {
        $grace = now()->subSeconds((int) config('gemini.embedding.recovery_grace_seconds'));
        $stalled = now()->subMinutes((int) config('gemini.embedding.recovery_stalled_minutes'));

        // A running job clears embedding_resume_at when it claims the document
        // and refreshes updated_at with every batch, so neither condition holds
        // for a document that is being worked on.
        $query->where(fn ($q) => $q->whereIn('embedding_status', ['processing', 'paused'])
            ->where('embedding_resume_at', '<=', $grace))
            ->orWhere(fn ($q) => $q->where('embedding_status', 'processing')
                ->whereNull('embedding_resume_at')
                ->where('updated_at', '<=', $stalled))
            ->orWhere(fn ($q) => $q->where('embedding_status', 'pending')
                ->where('updated_at', '<=', $stalled));
    }
}
