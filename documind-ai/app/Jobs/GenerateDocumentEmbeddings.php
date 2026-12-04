<?php

namespace App\Jobs;

use App\Models\Document;
use App\Services\ChunkingService;
use App\Services\EmbeddingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class GenerateDocumentEmbeddings implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    public array $backoff = [15, 60, 120];

    public function __construct(
        public int $documentId
    ) {}

    public function middleware(): array
    {
        return [
            (new WithoutOverlapping(
                'embedding-' . $this->documentId
            ))
                ->dontRelease()
                ->expireAfter(360),
        ];
    }

    public function handle(
        ChunkingService $chunker,
        EmbeddingService $embeddingService
    ): void {

        $document = Document::find($this->documentId);

        if (
            !$document ||
            $document->status !== 'ready' ||
            $document->embedding_status === 'ready'
        ) {
            return;
        }

        $document->update([
            'embedding_status' => 'processing',
            'embedding_error' => null,
        ]);

        $chunks = $chunker->chunk(
            $document->extracted_pages ?? []
        );

        if (empty($chunks)) {
            throw new RuntimeException(
                'No chunks generated.'
            );
        }

        $totalTokens = 0;

        $rows = [];

        $model = config(
            'services.openai.embedding_model'
        );

        $batchSize = max(
            1,
            min(
                32,
                config(
                    'services.openai.embedding_batch_size',
                    16
                )
            )
        );

        foreach (
            array_chunk($chunks, $batchSize)
            as $batch
        ) {

            $texts = array_column(
                $batch,
                'content'
            );

            $result = $embeddingService->generate(
                $texts
            );

            $totalTokens += $result['tokens'];

            foreach ($batch as $index => $chunk) {

                $rows[] = [
                    'organization_id' =>
                        $document->organization_id,

                    'document_id' => $document->id,

                    'chunk_index' =>
                        $chunk['chunk_index'],

                    'page_number' =>
                        $chunk['page_number'],

                    'content' => $chunk['content'],

                    'word_count' =>
                        $chunk['word_count'],

                    'content_hash' =>
                        $chunk['content_hash'],

                    'embedding_model' => $model,

                    'embedding' => json_encode(
                        $result['embeddings'][$index],
                        JSON_THROW_ON_ERROR
                    ),

                    'created_at' => now(),

                    'updated_at' => now(),
                ];
            }
        }

        DB::transaction(
            function () use (
                $rows,
                $document,
                $totalTokens,
                $model
            ) {

                $currentDocument = Document::query()
                    ->whereKey($document->id)
                    ->lockForUpdate()
                    ->first();

                if (!$currentDocument) {
                    return;
                }

                $currentDocument->chunks()->delete();

                foreach (
                    array_chunk($rows, 50)
                    as $batch
                ) {
                    DB::table('document_chunks')
                        ->insert($batch);
                }

                $currentDocument->update([
                    'embedding_status' => 'ready',

                    'chunk_count' => count($rows),

                    'embedding_tokens' => $totalTokens,

                    'embedding_model' => $model,

                    'embedded_at' => now(),

                    'embedding_error' => null,
                ]);
            }
        );
    }

    public function failed(Throwable $exception): void
    {
        Document::whereKey($this->documentId)
            ->where('embedding_status', '!=', 'ready')
            ->update([
                'embedding_status' => 'failed',

                'embedding_error' =>
                    'Embedding generation failed.',
            ]);

        report($exception);
    }
}
