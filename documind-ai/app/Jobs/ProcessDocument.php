<?php

namespace App\Jobs;

use App\Models\Document;
use App\Services\DocumentStorage;
use App\Services\PdfExtractionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

class ProcessDocument implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public array $backoff = [10, 30, 60];

    public function __construct(
        public int $documentId
    ) {}

    public function handle(
        PdfExtractionService $extractor
    ): void {

        $document = Document::find($this->documentId);

        if (! $document) {
            return;
        }

        if ($document->status === 'ready') {

            if ($document->embedding_status !== 'ready') {
                GenerateDocumentEmbeddings::dispatch(
                    $document->id,
                    $document->embedding_run
                );
            }

            return;
        }

        $document->update([
            'status' => 'processing',
            'error_message' => null,
        ]);

        $disk = DocumentStorage::disk();

        if (! $disk->exists($document->file_path)) {
            throw new RuntimeException(
                'Document file not found.'
            );
        }

        $file = DocumentStorage::localFile(
            $document->file_path
        );

        try {
            $result = $extractor->extract($file['path']);
        } finally {
            DocumentStorage::cleanup($file);
        }

        $document->update([
            'extracted_text' => $result['text'],
            'extracted_pages' => $result['pages'],
            'page_count' => $result['page_count'],
            'word_count' => $result['word_count'],
            'status' => 'ready',
            'processed_at' => now(),
            'error_message' => null,
        ]);

        // Embeddings need the extracted text, so queue them only now.
        GenerateDocumentEmbeddings::dispatch(
            $document->id,
            $document->embedding_run
        );
    }

    public function failed(Throwable $exception): void
    {
        Document::whereKey($this->documentId)
            ->update([
                'status' => 'failed',
                'error_message' => 'Document extraction failed.',
            ]);

        report($exception);
    }
}
