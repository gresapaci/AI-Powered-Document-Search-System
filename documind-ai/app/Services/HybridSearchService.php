<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class HybridSearchService
{
    public function __construct(
        private VectorSearchService $vectorSearch,
        private KeywordSearchService $keywordSearch,
        private ReciprocalRankFusion $fusion,
        private CandidateRerankingService $reranker
    ) {}

    public function search(
        User $user,
        Organization $organization,
        string $query,
        int $limit = 5,
        array $filters = []
    ): array {

        Gate::forUser($user)
            ->authorize('search', $organization);

        $limit = max(1, min(20, $limit));

        $candidateLimit = min(
            20,
            max(15, $limit * 3)
        );

        // Semantic search with metadata filters.

        $semanticResults =
            $this->vectorSearch->search(
                $user,
                $organization,
                $query,
                $candidateLimit,
                $filters
            );

        // Keyword search with metadata filters.

        $keywordResults =
            $this->keywordSearch->search(
                $user,
                $organization,
                $query,
                $candidateLimit,
                $filters
            );

        // Reciprocal Rank Fusion.

        $fusedResults = $this->fusion->fuse([
            'semantic' => $semanticResults,
            'keyword' => $keywordResults,
        ]);

        // Candidate reranking and deduplication.

        $results = $this->reranker->rerank(
            $query,
            $fusedResults,
            $limit
        );

        Gate::forUser($user)
            ->authorize('search', $organization);

        return $results;
    }
}
