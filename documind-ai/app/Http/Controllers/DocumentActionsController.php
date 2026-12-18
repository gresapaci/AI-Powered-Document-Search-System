<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessDocument;
use App\Models\Document;
use App\Models\Organization;
use App\Services\DocumentStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class DocumentActionsController extends Controller
{
    public function preview(
        Organization $organization,
        Document $document
    ) {
        Gate::authorize('view', $organization);

        $this->ensureOwnership($organization, $document);

        abort_unless(
            $document->mime_type === 'application/pdf',
            415
        );

        $disk = DocumentStorage::disk();

        abort_unless(
            $disk->exists($document->file_path),
            404
        );

        $file = DocumentStorage::localFile(
            $document->file_path
        );

        try {
            $response = response()->file($file['path'], [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
                'X-Frame-Options' => 'SAMEORIGIN',
            ]);

            if ($file['temporary']) {
                $response->deleteFileAfterSend(true);
            }

            return $response;
        } catch (Throwable $exception) {
            DocumentStorage::cleanup($file);

            throw $exception;
        }
    }

    public function reprocess(Organization $organization, Document $document)
    {
        Gate::authorize('updateDocuments', $organization);
        $this->ensureOwnership($organization, $document);
        $record = $this->prepareReprocessing($organization, $document->id);
        $this->dispatchReprocessing($record);

        return response()->json([
            'message' => 'Document queued for reprocessing.',
            'document' => $record->fresh(),
        ], 202);
    }

    public function bulk(Request $request, Organization $organization)
    {
        $validated = $request->validate([
            'action' => ['required', 'in:delete,reprocess'],
            'document_ids' => ['required', 'array', 'min:1', 'max:50'],
            'document_ids.*' => ['required', 'integer', 'distinct'],
        ]);

        $ability = $validated['action'] === 'delete'
            ? 'deleteDocuments' : 'updateDocuments';
        Gate::authorize($ability, $organization);

        $ids = $validated['document_ids'];
        $existingCount = $organization->documents()->whereIn('id', $ids)->count();
        abort_unless($existingCount === count($ids), 404);

        $results = [];

        foreach ($ids as $id) {
            try {
                if ($validated['action'] === 'delete') {
                    $this->deleteDocument($organization, $id);
                } else {
                    $record = $this->prepareReprocessing($organization, $id);
                    $this->dispatchReprocessing($record);
                }
                $results[] = ['id' => $id, 'success' => true];
            } catch (Throwable $exception) {
                $results[] = [
                    'id' => $id,
                    'success' => false,
                    'message' => $exception instanceof HttpExceptionInterface
                        && $exception->getStatusCode() === 409
                            ? 'Document is currently processing.'
                            : 'Unable to complete action.',
                ];
                report($exception);
            }
        }

        return response()->json([
            'successful' => collect($results)->where('success', true)->count(),
            'failed' => collect($results)->where('success', false)->count(),
            'results' => $results,
        ]);
    }

    private function prepareReprocessing(
        Organization $organization, int $documentId
    ): Document {
        return DB::transaction(function () use ($organization, $documentId) {
            $workspace = Organization::query()->lockForUpdate()
                ->findOrFail($organization->id);
            Gate::authorize('updateDocuments', $workspace);
            $document = $workspace->documents()->lockForUpdate()
                ->findOrFail($documentId);
            $this->ensureIdle($document);
            abort_unless(DocumentStorage::disk()->exists($document->file_path), 404);

            if ($this->canResumeEmbedding($document)) {
                // Keep the extracted text and the chunks already embedded.
                $document->update([
                    'embedding_status' => 'pending',
                    'embedding_run' => null,
                    'embedding_resume_at' => null,
                    'embedding_retries' => 0,
                    'embedding_pause_reason' => null,
                    'embedding_error' => null,
                ]);

                return $document;
            }

            // Chunks are kept (hidden while the document is not ready) so that
            // unchanged text can reuse its vectors instead of calling Gemini.
            $document->update([
                'status' => 'pending',
                'embedding_status' => 'pending',
                'extracted_text' => null,
                'extracted_pages' => null,
                'page_count' => 0,
                'word_count' => 0,
                'chunk_count' => 0,
                'embedding_total' => 0,
                'embedding_processed' => 0,
                'embedding_run' => null,
                'embedding_resume_at' => null,
                'embedding_retries' => 0,
                'embedding_pause_reason' => null,
                'chunking' => null,
                'embedding_tokens' => 0,
                'embedding_model' => null,
                'embedding_error' => null,
                'error_message' => null,
                'processed_at' => null,
                'embedded_at' => null,
            ]);

            return $document;
        });
    }

    private function canResumeEmbedding(Document $document): bool
    {
        return $document->status === 'ready'
            && in_array($document->embedding_status, ['failed', 'paused', 'processing'], true)
            && $document->chunks()->exists();
    }

    private function dispatchReprocessing(Document $document): void
    {
        try {
            ProcessDocument::dispatch($document->id);
        } catch (Throwable $exception) {
            $document->update([
                'status' => 'failed',
                'embedding_status' => 'failed',
                'error_message' => 'Unable to queue document.',
            ]);
            report($exception);
            abort(503, 'Unable to queue document.');
        }
    }

    private function deleteDocument(
        Organization $organization, int $documentId
    ): void {
        $path = DB::transaction(function () use ($organization, $documentId) {
            $workspace = Organization::query()->lockForUpdate()
                ->findOrFail($organization->id);
            Gate::authorize('deleteDocuments', $workspace);
            $document = $workspace->documents()->lockForUpdate()
                ->findOrFail($documentId);
            $this->ensureIdle($document);
            $path = $document->file_path;
            $document->delete();

            return $path;
        });

        try {
            $disk = DocumentStorage::disk();
            if ($disk->exists($path) && ! $disk->delete($path)) {
                report(new RuntimeException('Document file cleanup failed.'));
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function ensureIdle(Document $document): void
    {
        if ($document->embedding_stalled) {
            return;
        }

        abort_if(
            in_array($document->status, ['pending', 'processing'], true)
            || ($document->status === 'ready'
                && in_array($document->embedding_status,
                    ['pending', 'processing'], true))
            || $document->embedding_status === 'processing',
            409, 'Document is currently processing.'
        );
    }

    private function ensureOwnership(
        Organization $organization, Document $document
    ): void {
        abort_unless($document->organization_id === $organization->id, 404);
    }
}
