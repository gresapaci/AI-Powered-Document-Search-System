<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Organization;
use App\Models\SearchLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AnalyticsController extends Controller
{
    public function index(
        Request $request,
        Organization $organization
    ): JsonResponse {

        Gate::forUser($request->user())
            ->authorize('search', $organization);

        $validated = $request->validate([
            'days' => [
                'nullable',
                'integer',
                'in:7,30,90',
            ],
        ]);

        $days = (int) ($validated['days'] ?? 30);

        $endDate = now()->endOfDay();

        $startDate = $endDate->copy()
            ->subDays($days - 1)
            ->startOfDay();

        // Only the current user's search activity
        // inside the selected workspace.

        $searchQuery = SearchLog::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $request->user()->id)
            ->whereBetween('created_at', [
                $startDate,
                $endDate,
            ]);

        // -----------------------------------------
        // 1. SEARCH PERFORMANCE OVERVIEW
        // -----------------------------------------

        $overview = (clone $searchQuery)
            ->selectRaw('
                COUNT(*) AS total_searches,
                AVG(total_ms) AS average_response_ms,
                AVG(retrieval_ms) AS average_retrieval_ms,
                AVG(generation_ms) AS average_generation_ms,
                AVG(ttft_ms) AS average_ttft_ms,
                AVG(sources_count) AS average_sources,
                COALESCE(SUM(input_tokens), 0) AS total_input_tokens,
                COALESCE(SUM(output_tokens), 0) AS total_output_tokens
            ')
            ->first();

        // -----------------------------------------
        // 2. DAILY SEARCH ACTIVITY
        // -----------------------------------------

        $dailyResults = (clone $searchQuery)
            ->selectRaw('
                DATE(created_at) AS date,
                COUNT(*) AS searches,
                AVG(total_ms) AS average_response_ms,
                AVG(retrieval_ms) AS average_retrieval_ms,
                AVG(generation_ms) AS average_generation_ms,
                AVG(ttft_ms) AS average_ttft_ms,
                COALESCE(SUM(input_tokens), 0) AS input_tokens,
                COALESCE(SUM(output_tokens), 0) AS output_tokens
            ')
            ->groupByRaw('DATE(created_at)')
            ->orderByRaw('DATE(created_at)')
            ->get()
            ->keyBy('date');

        $activity = [];

        for ($i = 0; $i < $days; $i++) {

            $date = $startDate->copy()
                ->addDays($i)
                ->format('Y-m-d');

            $row = $dailyResults->get($date);

            $activity[] = [
                'date' => $date,

                'searches' =>
                    (int) ($row->searches ?? 0),

                'average_response_ms' =>
                    $this->roundMetric(
                        $row->average_response_ms ?? null
                    ),

                'average_retrieval_ms' =>
                    $this->roundMetric(
                        $row->average_retrieval_ms ?? null
                    ),

                'average_generation_ms' =>
                    $this->roundMetric(
                        $row->average_generation_ms ?? null
                    ),

                'average_ttft_ms' =>
                    $this->roundMetric(
                        $row->average_ttft_ms ?? null
                    ),

                'input_tokens' =>
                    (int) ($row->input_tokens ?? 0),

                'output_tokens' =>
                    (int) ($row->output_tokens ?? 0),
            ];
        }

        // -----------------------------------------
        // 3. AI MODEL DISTRIBUTION
        // -----------------------------------------

        $models = (clone $searchQuery)
            ->whereNotNull('model')
            ->selectRaw('
                model,
                COUNT(*) AS searches,
                AVG(total_ms) AS average_response_ms,
                AVG(generation_ms) AS average_generation_ms,
                AVG(ttft_ms) AS average_ttft_ms,
                COALESCE(SUM(input_tokens), 0) AS input_tokens,
                COALESCE(SUM(output_tokens), 0) AS output_tokens
            ')
            ->groupBy('model')
            ->orderByDesc('searches')
            ->orderBy('model')
            ->get()
            ->map(fn ($row) => [
                'model' => $row->model,

                'searches' => (int) $row->searches,

                'average_response_ms' =>
                    $this->roundMetric(
                        $row->average_response_ms
                    ),

                'average_generation_ms' =>
                    $this->roundMetric(
                        $row->average_generation_ms
                    ),

                'average_ttft_ms' =>
                    $this->roundMetric(
                        $row->average_ttft_ms
                    ),

                'input_tokens' =>
                    (int) $row->input_tokens,

                'output_tokens' =>
                    (int) $row->output_tokens,
            ])
            ->values();

        // -----------------------------------------
        // 4. WORKSPACE DOCUMENT STATISTICS
        // -----------------------------------------

        $documentQuery = Document::query()
            ->where(
                'organization_id',
                $organization->id
            );

        $documentSummary = (clone $documentQuery)
            ->selectRaw('
                COUNT(*) AS total_documents,

                COALESCE(SUM(
                    CASE
                        WHEN status = ?
                        AND embedding_status = ?
                        THEN 1 ELSE 0
                    END
                ), 0) AS ready_documents,

                COALESCE(SUM(
                    CASE
                        WHEN status = ?
                        OR embedding_status = ?
                        THEN 1 ELSE 0
                    END
                ), 0) AS failed_documents,

                COALESCE(SUM(page_count), 0) AS total_pages,

                COALESCE(SUM(word_count), 0) AS total_words
            ', [
                'ready',
                'ready',
                'failed',
                'failed',
            ])
            ->first();

        $totalDocuments =
            (int) $documentSummary->total_documents;

        $readyDocuments =
            (int) $documentSummary->ready_documents;

        $failedDocuments =
            (int) $documentSummary->failed_documents;

        $pendingDocuments = max(
            0,
            $totalDocuments
            - $readyDocuments
            - $failedDocuments
        );

        $totalChunks = DB::table('document_chunks as c')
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
            ->count();

        // -----------------------------------------
        // 5. FINAL AUTHORIZATION
        // -----------------------------------------

        Gate::forUser($request->user())
            ->authorize('search', $organization);

        return response()->json([

            'period' => [
                'days' => $days,

                'date_from' =>
                    $startDate->format('Y-m-d'),

                'date_to' =>
                    $endDate->format('Y-m-d'),
            ],

            'overview' => [

                'total_searches' =>
                    (int) $overview->total_searches,

                'average_response_ms' =>
                    $this->roundMetric(
                        $overview->average_response_ms
                    ),

                'average_retrieval_ms' =>
                    $this->roundMetric(
                        $overview->average_retrieval_ms
                    ),

                'average_generation_ms' =>
                    $this->roundMetric(
                        $overview->average_generation_ms
                    ),

                'average_ttft_ms' =>
                    $this->roundMetric(
                        $overview->average_ttft_ms
                    ),

                'average_sources' =>
                    $this->roundMetric(
                        $overview->average_sources
                    ),

                'total_input_tokens' =>
                    (int) $overview->total_input_tokens,

                'total_output_tokens' =>
                    (int) $overview->total_output_tokens,
            ],

            'activity' => $activity,

            'models' => $models,

            'documents' => [

                'total_documents' =>
                    $totalDocuments,

                'ready_documents' =>
                    $readyDocuments,

                'failed_documents' =>
                    $failedDocuments,

                'pending_documents' =>
                    $pendingDocuments,

                'total_chunks' =>
                    $totalChunks,

                'total_pages' =>
                    (int) $documentSummary->total_pages,

                'total_words' =>
                    (int) $documentSummary->total_words,
            ],
        ]);
    }

    private function roundMetric($value): ?float
    {
        return $value === null
            ? null
            : round((float) $value, 2);
    }
}
