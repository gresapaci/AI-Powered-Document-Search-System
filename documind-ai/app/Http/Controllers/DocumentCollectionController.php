<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\DocumentCollection;
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class DocumentCollectionController extends Controller
{
    public function index(Organization $organization)
    {
        Gate::authorize('view', $organization);

        return response()->json($organization->collections()
            ->withCount('documents')->orderBy('name')->get());
    }

    public function store(Request $request, Organization $organization)
    {
        Gate::authorize('updateDocuments', $organization);
        $collection = DB::transaction(function () use ($request, $organization) {
            $workspace = Organization::query()->lockForUpdate()
                ->findOrFail($organization->id);
            Gate::authorize('updateDocuments', $workspace);
            $validated = $request->validate([
                'name' => ['required', 'string', 'max:100',
                    Rule::unique('document_collections', 'name')
                        ->where('organization_id', $workspace->id)],
                'description' => ['nullable', 'string', 'max:1000'],
            ]);

            $created = $workspace->collections()->create($validated);
            \App\Support\WorkspaceActivity::record(
                $workspace->id, auth()->id(), 'collection.saved', 'collection', $created->id
            );

            return $created;
        });

        return response()->json($collection, 201);
    }

    public function update(Request $request, Organization $organization,
        DocumentCollection $collection)
    {
        Gate::authorize('updateDocuments', $organization);
        $record = DB::transaction(function () use ($request, $organization, $collection) {
            $workspace = Organization::query()->lockForUpdate()
                ->findOrFail($organization->id);
            Gate::authorize('updateDocuments', $workspace);
            $record = $workspace->collections()->findOrFail($collection->id);
            $validated = $request->validate([
                'name' => ['required', 'string', 'max:100',
                    Rule::unique('document_collections', 'name')
                        ->where('organization_id', $workspace->id)->ignore($record->id)],
                'description' => ['nullable', 'string', 'max:1000'],
            ]);
            $record->update($validated);
            \App\Support\WorkspaceActivity::record(
                $workspace->id, auth()->id(), 'collection.saved', 'collection', $record->id
            );

            return $record->fresh();
        });

        return response()->json($record);
    }

    public function destroy(Organization $organization, DocumentCollection $collection)
    {
        Gate::authorize('updateDocuments', $organization);
        DB::transaction(function () use ($organization, $collection) {
            $workspace = Organization::query()->lockForUpdate()
                ->findOrFail($organization->id);
            Gate::authorize('updateDocuments', $workspace);
            $target = $workspace->collections()->findOrFail($collection->id);
            $targetId = $target->id;
            $target->delete();
            \App\Support\WorkspaceActivity::record(
                $workspace->id, auth()->id(), 'collection.deleted', 'collection', $targetId
            );
        });

        return response()->noContent();
    }

    public function organize(Request $request, Organization $organization,
        Document $document)
    {
        Gate::authorize('updateDocuments', $organization);
        $record = DB::transaction(function () use ($request, $organization, $document) {
            $workspace = Organization::query()->lockForUpdate()
                ->findOrFail($organization->id);
            Gate::authorize('updateDocuments', $workspace);
            $record = $workspace->documents()->lockForUpdate()->findOrFail($document->id);
            $validated = $request->validate([
                'collection_id' => ['present', 'nullable', 'integer',
                    Rule::exists('document_collections', 'id')
                        ->where('organization_id', $workspace->id)],
                'tags' => ['present', 'array', 'max:20'],
                'tags.*' => ['required', 'string', 'max:40'],
            ]);
            $record->update([
                'collection_id' => $validated['collection_id'],
                'tags' => collect($validated['tags'])
                    ->map(fn ($tag) => trim($tag))
                    ->filter(fn ($tag) => $tag !== '')
                    ->unique(fn ($tag) => mb_strtolower($tag))
                    ->values()->all(),
            ]);

            return $record->fresh();
        });

        return response()->json($record);
    }
}
