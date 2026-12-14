<?php

namespace App\Jobs;

use App\Models\Organization;
use App\Models\User;
use App\Services\AdvancedAiService;
use App\Services\RagService;
use App\Support\ChatModelChoice;
use App\Support\WorkspaceActivity;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Throwable;

class ProcessSummaryBatch implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 240;

    public function __construct(public int $runId, public int $expectedCursor) {}

    public function handle(RagService $rag, ChatModelChoice $choice): void
    {
        $lock = Cache::lock('ai-summary:'.$this->runId, 300);
        if (! $lock->get()) {
            return;
        }
        $query = DB::table('ai_summary_runs')->where('id', $this->runId);
        try {
            $run = $query->first();
            if (! $run || ! in_array($run->status, ['pending', 'processing'])
                || (int) $run->cursor !== $this->expectedCursor) {
                return;
            }
            $org = Organization::findOrFail($run->organization_id);
            $user = User::findOrFail($run->user_id);
            Gate::forUser($user)->authorize('search', $org);
            $ids = json_decode($run->chunk_ids, true, 512, JSON_THROW_ON_ERROR);
            $batch = array_slice($ids, $run->cursor, 4);
            $query->update(['status' => 'processing', 'updated_at' => now()]);
            $language = $run->language === 'sq' ? 'Albanian' : 'English';
            $question = "Create a {$run->style} summary of THESE passages only. "
                ."Use $language. Cite each finding; state missing evidence.";
            $answer = $choice->run($run->model, fn () => $rag->ask(
                $user, $org, $question, count($batch), [
                    'scope_document_ids' => [(int) $run->document_id],
                    'scope_chunk_ids' => $batch,
                ]
            ));
            Gate::forUser($user)->authorize('search', $org);
            $sources = AdvancedAiService::safeSources($answer['sources'] ?? []);
            foreach ($sources as $source) {
                abort_unless($source['document_id'] === (int) $run->document_id, 409);
            }
            $next = $run->cursor + count($batch);
            $done = $next >= count($ids);
            DB::transaction(function () use ($query, $run, $org, $user, $ids,
                $answer, $sources, $next, $done) {
                Organization::query()->lockForUpdate()->findOrFail($org->id);
                Gate::forUser($user)->authorize('search', $org);
                $doc = $org->documents()->whereKey($run->document_id)
                    ->where('status', 'ready')->where('embedding_status', 'ready')
                    ->lockForUpdate()->firstOrFail();
                abort_unless($doc->chunks()->whereIn('id', $ids)->count() === count($ids),
                    409);
                $sections = json_decode($run->sections, true, 512, JSON_THROW_ON_ERROR);
                $sections[] = ['answer' => $answer['answer'], 'sources' => $sources];
                $query->where('cursor', $run->cursor)->update([
                    'sections' => json_encode($sections, JSON_THROW_ON_ERROR),
                    'cursor' => $next, 'status' => $done ? 'ready' : 'processing',
                    'updated_at' => now(),
                ]);
                if ($done) {
                    WorkspaceActivity::record($org->id, $user->id,
                        'ai.summary.completed', 'document', $doc->id);
                    WorkspaceActivity::notify($org->id, $user, 'Your document summary is ready.');
                }
            });
        } catch (Throwable $e) {
            $query->update(['status' => 'failed', 'error' => 'Summary failed or source changed.',
                'updated_at' => now()]);
            report($e);

            return;
        } finally {
            $lock->release();
        }
        if (! $done) {
            try {
                self::dispatch($this->runId, $next);
            } catch (Throwable $e) {
                DB::table('ai_summary_runs')->where('id', $this->runId)->update([
                    'status' => 'failed', 'error' => 'Unable to queue next batch.']);
                report($e);
            }
        }
    }

    public function failed(?Throwable $e): void
    {
        DB::table('ai_summary_runs')->where('id', $this->runId)
            ->whereIn('status', ['pending', 'processing'])->update([
                'status' => 'failed', 'error' => 'Summary job failed.', 'updated_at' => now(),
            ]);
    }
}
