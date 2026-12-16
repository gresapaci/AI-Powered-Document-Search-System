<?php

namespace App\Console\Commands;

use App\Jobs\GenerateDocumentEmbeddings;
use App\Models\Document;
use Illuminate\Console\Command;

class EmbedExistingDocuments extends Command
{
    protected $signature =
        'documents:embed {--organization=}';

    protected $description =
        'Generate embeddings for existing documents';

    public function handle(): int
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
            function ($documents) use (&$count) {

                foreach ($documents as $document) {

                    // A failed run must not block the new one.
                    if ($document->embedding_status === 'failed') {
                        $document->update(['embedding_run' => null]);
                    }

                    GenerateDocumentEmbeddings::dispatch(
                        $document->id
                    );

                    $count++;
                }
            }
        );

        $this->info(
            "{$count} documents queued for embedding."
        );

        return self::SUCCESS;
    }
}
