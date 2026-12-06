<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\User;
use App\Support\DocumentSearchFilters;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class KeywordSearchService
{
    public function search(
        User $user,
        Organization $organization,
        string $query,
        int $limit = 10,
        array $filters = []
    ): array {

        Gate::forUser($user)
            ->authorize('search', $organization);

        $query = trim($query);

        if ($query === '') {
            return [];
        }

        $limit = max(1, min(50, $limit));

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
                    ->where('ou.user_id', $user->id);
            })

            ->where('d.status', 'ready')
            ->where('d.embedding_status', 'ready')

            ->where(
                'c.embedding_model',
                config('services.ollama.embedding_model')
            )

            ->where(
                'd.embedding_model',
                config('services.ollama.embedding_model')
            )

            ->whereRaw(
                "c.search_vector @@
                websearch_to_tsquery('simple', ?)",
                [$query]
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
                "ts_rank_cd(
                    c.search_vector,
                    websearch_to_tsquery('simple', ?)
                ) AS keyword_score",
                [$query]
            )

            ->orderByDesc('keyword_score')
            ->orderBy('c.id');

        DocumentSearchFilters::apply(
            $builder,
            $filters
        );

        $results = $builder
            ->limit($limit)
            ->get();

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

                'keyword_score' => round(
                    (float) $row->keyword_score,
                    6
                ),
            ];

        })->all();
    }
}
