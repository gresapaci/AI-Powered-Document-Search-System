<?php

namespace App\Console\Commands;

use App\Models\Document;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class EmbeddingUsage extends Command
{
    protected $signature = 'embeddings:usage {--days=3}';

    protected $description = 'Show recent embedding usage and unfinished documents (counts only)';

    public function handle(): int
    {
        $limit = (int) config('gemini.embedding.items_per_day');

        $this->table(
            ['Day (Pacific)', 'Items charged', 'Requests', 'Rejected', 'Reused', 'Daily budget'],
            DB::table('embedding_daily_usage')
                ->orderByDesc('day')
                ->limit(max(1, (int) $this->option('days')))
                ->get()
                ->map(fn ($row) => [$row->day, $row->items, $row->requests, $row->rejected, $row->cache_hits, $limit ?: 'none'])
                ->all()
        );

        $this->table(
            ['Document', 'Status', 'Pause reason', 'Progress', 'Retries', 'Resumes at (UTC)'],
            Document::query()
                ->whereIn('embedding_status', ['processing', 'paused', 'failed'])
                ->orderBy('id')
                ->get()
                ->map(fn (Document $d) => [
                    $d->id, $d->embedding_status, $d->embedding_pause_reason ?? '-',
                    "{$d->embedding_processed}/{$d->embedding_total}", $d->embedding_retries,
                    $d->embedding_resume_at?->utc()->toDateTimeString() ?? '-',
                ])
                ->all()
        );

        return self::SUCCESS;
    }
}
