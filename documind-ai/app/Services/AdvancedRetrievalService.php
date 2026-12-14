<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AdvancedRetrievalService
{
    public function __construct(private HybridSearchService $hybrid) {}

    public function search(
        User $user, Organization $org, string $question,
        int $topK = 5, array $filters = []
    ): array {
        Gate::forUser($user)->authorize('search', $org);
        $scope = $filters['scope_document_ids'] ?? null;
        $chunkIds = $filters['scope_chunk_ids'] ?? null;
        unset($filters['scope_document_ids'], $filters['scope_chunk_ids']);

        if ($scope === null && $chunkIds === null) {
            return $this->hybrid->search($user, $org, $question, $topK, $filters);
        }
        $ids = array_values(array_unique(array_map('intval', $scope ?? [])));
        abort_unless(count($ids) >= 1 && count($ids) <= 5, 422);
        $count = $org->documents()->whereIn('id', $ids)
            ->where('status', 'ready')->where('embedding_status', 'ready')->count();
        abort_unless($count === count($ids), 409, 'Documents not AI Ready.');

        if ($chunkIds !== null) {
            // Internal summary batches only; never expose this filter to clients.
            $wanted = array_values(array_unique(array_map('intval', $chunkIds)));
            abort_unless(count($wanted) && count($wanted) <= 4, 422);
            $rows = DB::table('document_chunks as c')
                ->join('documents as d', 'd.id', '=', 'c.document_id')
                ->where('c.organization_id', $org->id)
                ->where('d.organization_id', $org->id)
                ->where('d.status', 'ready')->where('d.embedding_status', 'ready')
                ->whereIn('d.id', $ids)->whereIn('c.id', $wanted)
                ->orderBy('c.chunk_index')
                ->select('c.id', 'c.id as chunk_id', 'c.document_id',
                    'c.page_number', 'c.chunk_index', 'c.content', 'd.title',
                    'd.author', 'd.document_date')
                ->get()->map(fn ($row) => (array) $row)->all();
            abort_unless(count($rows) === count($wanted), 409, 'Chunks changed.');

            return $rows;
        }

        // Balanced retrieval: each selected document gets part of the budget.
        $budget = max(count($ids), min(10, $topK));
        $base = intdiv($budget, count($ids));
        $remainder = $budget % count($ids);
        $out = [];
        foreach ($ids as $i => $id) {
            $k = $base + ($i < $remainder ? 1 : 0);
            $perDoc = array_replace($filters, ['document_id' => $id]);
            $hits = $this->hybrid->search($user, $org, $question, $k, $perDoc);
            // Fail closed if a retrieval adapter ignores the document filter.
            foreach ($hits as $hit) {
                abort_unless((int) ($hit['document_id'] ?? 0) === $id,
                    409, 'Retrieval scope mismatch.');
            }
            foreach (array_slice(array_values($hits), 0, $k) as $hit) {
                $out[] = $hit;
            }
        }
        Gate::forUser($user)->authorize('search', $org);

        return $out;
    }
}
