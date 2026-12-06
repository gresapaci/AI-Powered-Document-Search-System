<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\User;
use App\Support\DocumentSearchFilters;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class VectorSearchService
{
    public function __construct(
        private EmbeddingService $embeddingService
    ) {}

    public function search(
        User $user,
        Organization $organization,
        string $query,
        int $limit = 5,
        array $filters = []
    ): array {

        // Authorize organization access.

        Gate::forUser($user)
            ->authorize('search', $organization);

        $query = trim($query);

        if ($query === '') {
            return [];
        }

        $limit = max(1, min(20, $limit));

        // Generate query embedding.

        $embedding = $this->embeddingService
            ->generateQuery($query);

        $queryVector = json_encode(
            $embedding,
            JSON_THROW_ON_ERROR
        );

        $embeddingModel = config(
            'services.ollama.embedding_model'
        );

        // Build tenant-scoped vector search query.

        $builder = DB::table('document_chunks as c')

            ->join('documents as d', function ($join) {

                $join->on(
                    'd.id',
                    '=',
                    'c.document_id'
                )->on(
                    'd.organization_id',
                    '=',
                    'c.organization_id'
                );

            })

            // Organization isolation.

            ->where(
                'c.organization_id',
                $organization->id
            )

            // Verify organization membership.

            ->whereExists(function ($builder) use ($user) {

                $builder->selectRaw('1')
                    ->from('organization_user as ou')
                    ->whereColumn(
                        'ou.organization_id',
                        'c.organization_id'
                    )
                    ->where(
                        'ou.user_id',
                        $user->id
                    );

            })

            // Only fully processed documents.

            ->where('d.status', 'ready')

            ->where('d.embedding_status', 'ready')

            // Ensure embedding model compatibility.

            ->where(
                'c.embedding_model',
                $embeddingModel
            )

            ->where(
                'd.embedding_model',
                $embeddingModel
            )

            // Select chunk and document metadata.

            ->select([
                'c.id as chunk_id',
                'c.document_id',
                'c.page_number',
                'c.chunk_index',
                'c.content',
                'd.title',
                'd.author',
                'd.document_date',
            ])

            // Calculate cosine similarity.

            ->selectRaw(
                '1 - (
                    c.embedding <=> CAST(? AS vector)
                ) AS similarity',
                [$queryVector]
            )

            // Order by cosine distance.

            ->orderByRaw(
                'c.embedding <=> CAST(? AS vector)',
                [$queryVector]
            );

        // Apply optional document metadata filters.

        DocumentSearchFilters::apply(
            $builder,
            $filters
        );

        // Execute filtered vector search.

        $results = $builder
            ->limit($limit)
            ->get();

        // Format retrieved chunks.

        return $results->map(function ($row) {

            return [
                'chunk_id' => $row->chunk_id,

                'document_id' => $row->document_id,

                'title' => $row->title,

                'page_number' => $row->page_number,

                'chunk_index' => $row->chunk_index,

                'content' => $row->content,

                'author' => $row->author,

                'document_date' => $row->document_date,

                'similarity' => round(
                    (float) $row->similarity,
                    4
                ),
            ];

        })->all();
    }
}
