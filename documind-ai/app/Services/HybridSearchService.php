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
        private ReciprocalRankFusion $fusion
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

        $candidateLimit = min(
            20,
            max(10, $limit * 3)
        );

        $semanticResults = $this->vectorSearch->search(
            $user,
            $organization,
            $query,
            $candidateLimit
        );

        $keywordResults = $this->keywordSearch->search(
            $user,
            $organization,
            $query,
            $candidateLimit
        );

        $results = $this->fusion->fuse([
            'semantic' => $semanticResults,
            'keyword' => $keywordResults,
        ]);

        Gate::forUser($user)
            ->authorize('search', $organization);

        return array_slice(
            $results,
            0,
            $limit
        );
    }
}
