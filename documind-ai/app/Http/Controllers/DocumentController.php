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
use Throwable;

class DocumentController extends Controller
{
    public function index(Organization $organization)
    {
        Gate::authorize('view', $organization);

        return response()->json(
            $organization->documents()
                ->select([
                    'embedding_status',
                    'embedding_total',
                    'embedding_processed',
                    'embedding_resume_at',
                    'embedding_pause_reason',
                    'embedding_tokens',
                    'chunk_count',
                    'embedding_model',
                    'embedded_at',
                    'id',
                    'organization_id',
                    'uploaded_by',
                    'title',
                    'original_name',
                    'mime_type',
                    'file_size',
                    'author',
                    'document_date',
                    'page_count',
                    'word_count',
                    'status',
                    'processed_at',
                    'collection_id',
                    'tags',
                    'created_at',
                    'updated_at',
                ])
                ->latest()
                ->get()
        );
    }

    public function store(
        Request $request,
        Organization $organization
    ) {
        Gate::authorize(
            'uploadDocuments',
            $organization
        );

        $validated = $request->validate([
            'file' => [
                'required',
                'file',
                'mimes:pdf',
                'max:10240',
            ],
            'title' => [
                'nullable',
                'string',
                'max:255',
            ],
            'author' => [
                'nullable',
                'string',
                'max:255',
            ],
            'document_date' => [
                'nullable',
                'date',
            ],
        ]);

        $file = $request->file('file');

        $path = $file->store(
            "organizations/{$organization->id}/documents",
            DocumentStorage::diskName()
        );

        if (! $path) {
            throw new RuntimeException(
                'Unable to store document.'
            );
        }

        try {
            $document = DB::transaction(function () use (
                $organization,
                $request,
                $validated,
                $file,
                $path
            ) {
                $workspace = Organization::query()
                    ->lockForUpdate()
                    ->findOrFail($organization->id);

                Gate::authorize(
                    'uploadDocuments',
                    $workspace
                );

                return $workspace->documents()->create([
                    'uploaded_by' => $request->user()->id,

                    'title' => $validated['title']
                        ?? pathinfo(
                            $file->getClientOriginalName(),
                            PATHINFO_FILENAME
                        ),

                    'original_name' => $file->getClientOriginalName(),

                    'file_path' => $path,
                    'mime_type' => $file->getMimeType(),
                    'file_size' => $file->getSize(),
                    'author' => $validated['author'] ?? null,

                    'document_date' => $validated['document_date'] ?? null,

                    'status' => 'pending',
                ]);
            });
        } catch (Throwable $exception) {

            DocumentStorage::disk()->delete($path);

            throw $exception;
        }

        try {
            ProcessDocument::dispatch($document->id);
        } catch (Throwable $exception) {

            $document->update([
                'status' => 'failed',
                'error_message' => 'Unable to queue document.',
            ]);

            report($exception);
        }

        return response()->json($document->fresh(), 201);
    }

    public function show(
        Organization $organization,
        Document $document
    ) {
        Gate::authorize('view', $organization);

        $this->ensureBelongsToOrganization(
            $organization,
            $document
        );

        return response()->json($document);
    }

    public function update(
        Request $request,
        Organization $organization,
        Document $document
    ) {
        Gate::authorize('updateDocuments', $organization);

        $this->ensureBelongsToOrganization(
            $organization,
            $document
        );

        $validated = $request->validate([
            'title' => [
                'required',
                'string',
                'max:255',
            ],
            'author' => [
                'nullable',
                'string',
                'max:255',
            ],
            'document_date' => [
                'nullable',
                'date_format:Y-m-d',
            ],
        ]);

        $updatedDocument = DB::transaction(
            function () use (
                $organization,
                $document,
                $validated
            ) {
                $workspace = Organization::query()
                    ->lockForUpdate()
                    ->findOrFail($organization->id);

                Gate::authorize(
                    'updateDocuments',
                    $workspace
                );

                $record = $workspace->documents()
                    ->lockForUpdate()
                    ->findOrFail($document->id);

                $record->update($validated);

                return $record->fresh();
            }
        );

        return response()->json($updatedDocument);
    }

    public function download(
        Organization $organization,
        Document $document
    ) {
        Gate::authorize('view', $organization);

        $this->ensureBelongsToOrganization(
            $organization,
            $document
        );

        abort_unless(
            DocumentStorage::disk()
                ->exists($document->file_path),
            404
        );

        return DocumentStorage::disk()->download(
            $document->file_path,
            $document->original_name
        );
    }

    public function destroy(
        Organization $organization,
        Document $document
    ) {
        Gate::authorize('deleteDocuments', $organization);
        $this->ensureBelongsToOrganization($organization, $document);
        $path = DB::transaction(function () use ($organization, $document) {
            $workspace = Organization::query()->lockForUpdate()->findOrFail($organization->id);
            Gate::authorize('deleteDocuments', $workspace);
            $record = $workspace->documents()->lockForUpdate()->findOrFail($document->id);
            abort_if(in_array($record->status, ['pending', 'processing'], true),
                409, 'Document is being processed.');
            abort_if(($record->embedding_status === 'processing' && ! $record->embedding_stalled)
                || ($record->status === 'ready' && $record->embedding_status === 'pending'),
                409, 'Document embeddings are being generated.');
            $path = $record->file_path;
            $record->delete();

            return $path;
        });
        try {
            $disk = DocumentStorage::disk();
            if ($disk->exists($path) && ! $disk->delete($path)) {
                report(new RuntimeException('Document file cleanup failed.'));
            }
        } catch (Throwable $e) {
            report($e);
        }

        return response()->noContent();
    }

    private function ensureBelongsToOrganization(
        Organization $organization,
        Document $document
    ): void {
        abort_unless(
            $document->organization_id === $organization->id,
            404
        );
    }
}
