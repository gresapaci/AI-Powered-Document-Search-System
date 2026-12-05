<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\User;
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
        int $limit = 5
    ): array {

        Gate::forUser($user)
            ->authorize('search', $organization);

        $limit = max(1, min(20, $limit));

        $embedding = $this->embeddingService
            ->generateQuery($query);

        $vector = json_encode(
            $embedding,
            JSON_THROW_ON_ERROR
        );

        $model = config(
            'services.ollama.embedding_model'
        );

        $results = DB::table('document_chunks as c')

            ->join('documents as d', function ($join) {
                $join->on('d.id', '=', 'c.document_id')
                    ->on(
                        'd.organization_id',
                        '=',
                        'c.organization_id'
                    );
            })

            ->where(
                'c.organization_id',
                $organization->id
            )

            ->whereExists(function ($query) use ($user) {
                $query->selectRaw('1')
                    ->from('organization_user as ou')
                    ->whereColumn(
                        'ou.organization_id',
                        'c.organization_id'
                    )
                    ->where('ou.user_id', $user->id);
            })

            ->where('d.status', 'ready')
            ->where('d.embedding_status', 'ready')
            ->where('c.embedding_model', $model)
            ->where('d.embedding_model', $model)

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
                '1 - (c.embedding <=> CAST(? AS vector))
                AS similarity',
                [$vector]
            )

            ->orderByRaw(
                'c.embedding <=> CAST(? AS vector)',
                [$vector]
            )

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
                'similarity' => round(
                    (float) $row->similarity,
                    4
                ),
            ];
        })->all();
    }
}
