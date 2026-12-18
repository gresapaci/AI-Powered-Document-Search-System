<?php

namespace App\Console\Commands;

use App\Services\EmbeddingRecovery;
use Illuminate\Console\Command;

class ResumeEmbeddings extends Command
{
    protected $signature = 'documents:resume-embeddings';

    protected $description = 'Queue embedding jobs for documents whose job chain was lost, for example after a restart';

    public function handle(EmbeddingRecovery $recovery): int
    {
        $this->info($recovery->resumeLost().' documents queued for embedding.');

        return self::SUCCESS;
    }
}
