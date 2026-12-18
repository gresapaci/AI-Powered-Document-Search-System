<?php

namespace App\Console\Commands;

use App\Models\Document;
use App\Services\EmbeddingRecovery;
use Illuminate\Console\Command;

class EmbedExistingDocuments extends Command
{
    protected $signature =
        'documents:embed {--organization=}';

    protected $description =
        'Generate embeddings for existing documents';

    public function handle(EmbeddingRecovery $recovery): int
    {
        $query = Document::query()
            ->where('status', 'ready')
            ->where(function ($query) {
                $query->whereIn('embedding_status', ['pending', 'failed'])
                    // Paused documents whose quota window has passed.
                    ->orWhere(fn ($paused) => $paused
                        ->where('embedding_status', 'paused')
                        ->where('embedding_resume_at', '<=', now()));
            });

        if ($this->option('organization')) {

            $query->where(
                'organization_id',
                $this->option('organization')
            );
        }

        $count = 0;

        $query->chunkById(
            100,
            function ($documents) use (&$count, $recovery) {

                foreach ($documents as $document) {

                    // Reserves a new run, so jobs of an older run stay stale.
                    $taken = $recovery->takeOver(
                        $document->id,
                        fn ($query) => $query->where(function ($q) {
                            $q->whereIn('embedding_status', ['pending', 'failed'])
                                ->orWhere(fn ($paused) => $paused
                                    ->where('embedding_status', 'paused')
                                    ->where('embedding_resume_at', '<=', now()));
                        })
                    );

                    $count += $taken ? 1 : 0;
                }
            }
        );

        $this->info(
            "{$count} documents queued for embedding."
        );

        return self::SUCCESS;
    }
}
