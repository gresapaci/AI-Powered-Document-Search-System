<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\User;
use App\Support\DocumentSearchFilters;
use App\Support\VectorSearchSettings;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class VectorSearchService
{
    public function __construct(
        private EmbeddingService $embeddingService,
        private VectorSearchSettings $settings
    ) {}

    public function search(
        User $user,
        Organization $organization,
        string $query,
        int $limit = 5,
        array $filters = [],
        string $mode = 'hnsw'
    ): array {

        Gate::forUser($user)
            ->authorize('search', $organization);

        $query = trim($query);

        if ($query === '') {
            return [];
        }

        // Generate embedding only once.

        $embedding = $this->embeddingService
            ->generateQuery($query);

        return $this->searchByEmbedding(
            $user,
            $organization,
            $embedding,
            $limit,
            $filters,
            $mode
        );
    }

    public function searchByEmbedding(
        User $user,
        Organization $organization,
        array $embedding,
        int $limit = 5,
        array $filters = [],
        string $mode = 'hnsw',
        bool $allowFallback = true
    ): array {

        Gate::forUser($user)
            ->authorize('search', $organization);

        if (!in_array(
            $mode,
            ['hnsw', 'exact'],
            true
        )) {

            throw new InvalidArgumentException(
                'Invalid vector search mode.'
            );
        }

        $limit = max(1, min(20, $limit));

        $dimensions = (int) config(
            'services.ollama.embedding_dimensions',
            1024
        );

        if (
            count($embedding) !== $dimensions
            || !array_is_list($embedding)
        ) {

            throw new InvalidArgumentException(
                'Invalid embedding dimensions.'
            );
        }

        $hasNonZeroValue = false;

        foreach ($embedding as $value) {

            if (
                !is_numeric($value)
                || !is_finite((float) $value)
            ) {

                throw new InvalidArgumentException(
                    'Invalid embedding value.'
                );
            }

            if ((float) $value !== 0.0) {
                $hasNonZeroValue = true;
            }
        }

        if (!$hasNonZeroValue) {

            throw new InvalidArgumentException(
                'Cosine search requires a non-zero vector.'
            );
        }

        $queryVector = json_encode(
            array_map('floatval', $embedding),
            JSON_THROW_ON_ERROR
        );

        $results = $this->executeSearch(
            $user,
            $organization,
            $queryVector,
            $limit,
            $filters,
            $mode
        );

        // Fall back to exact retrieval when
        // approximate search returns too few chunks.

        if (
            $mode === 'hnsw'
            && $allowFallback
            && config('retrieval.exact_fallback', true)
            && count($results) < $limit
        ) {

            $results = $this->executeSearch(
                $user,
                $organization,
                $queryVector,
                $limit,
                $filters,
                'exact'
            );
        }

        Gate::forUser($user)
            ->authorize('search', $organization);

        return $results;
    }

    private function executeSearch(
        User $user,
        Organization $organization,
        string $queryVector,
        int $limit,
        array $filters,
        string $mode
    ): array {

        return DB::transaction(function () use (
            $user,
            $organization,
            $queryVector,
            $limit,
            $filters,
            $mode
        ) {

            $this->settings->apply($mode);

            $builder = $this->buildQuery(
                $user,
                $organization,
                $queryVector,
                $filters
            );

            if ($mode === 'exact') {

                // Prevent approximate vector index ordering.

                $builder->orderByRaw(
                    '(c.embedding <=> CAST(? AS vector)) + 0',
                    [$queryVector]
                );

                $builder->orderBy('c.id');

            } else {

                $builder->orderByRaw(
                    'c.embedding <=> CAST(? AS vector)',
                    [$queryVector]
                );
            }

            $results = $builder
                ->limit($limit)
                ->get();

            return $results->map(
                function ($row) use ($mode) {

                    return [

                        'chunk_id' => $row->chunk_id,

                        'document_id' =>
                            $row->document_id,

                        'title' => $row->title,

                        'page_number' =>
                            $row->page_number,

                        'chunk_index' =>
                            $row->chunk_index,

                        'content' => $row->content,

                        'author' => $row->author,

                        'document_date' =>
                            $row->document_date,

                        'similarity' => round(
                            (float) $row->similarity,
                            4
                        ),

                        'search_mode' => $mode,
                    ];
                }
            )->all();
        });
    }

    private function buildQuery(
        User $user,
        Organization $organization,
        string $queryVector,
        array $filters = []
    ): Builder {

        $embeddingModel = config(
            'services.ollama.embedding_model'
        );

        $builder = DB::table(
            'document_chunks as c'
        )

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

            // Tenant isolation.

            ->where(
                'c.organization_id',
                $organization->id
            )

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

            // Document readiness.

            ->where('d.status', 'ready')

            ->where('d.embedding_status', 'ready')

            // Embedding compatibility.

            ->where(
                'c.embedding_model',
                $embeddingModel
            )

            ->where(
                'd.embedding_model',
                $embeddingModel
            )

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

            ->selectRaw(
                '1 - (
                    c.embedding <=> CAST(? AS vector)
                ) AS similarity',
                [$queryVector]
            );

        // Apply all metadata filters.

        DocumentSearchFilters::apply(
            $builder,
            $filters
        );

        return $builder;
    }
}
