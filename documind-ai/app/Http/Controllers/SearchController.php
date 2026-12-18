<?php

namespace App\Http\Controllers;

use App\Exceptions\GeminiChatException;
use App\Models\Organization;
use App\Models\SearchLog;
use App\Services\RagService;
use App\Services\StreamingRagService;
use App\Services\VectorSearchService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class SearchController extends Controller
{
    /**
     * Semantic vector search.
     */
    public function search(
        Request $request,
        Organization $organization,
        VectorSearchService $service
    ): JsonResponse {

        Gate::authorize('search', $organization);

        set_time_limit(360);

        $validated = $request->validate([

            'query' => [
                'required',
                'string',
                'max:500',
            ],

            'top_k' => [
                'sometimes',
                'integer',
                'min:1',
                'max:10',
            ],

            ...$this->filterRules(
                $request,
                $organization
            ),
        ]);

        try {

            $results = $service->search(
                $request->user(),
                $organization,
                $validated['query'],
                $validated['top_k'] ?? 5,
                $validated['filters'] ?? []
            );

            Gate::authorize('search', $organization);

            return response()->json([
                'results' => $results,
            ]);

        } catch (AuthorizationException $exception) {

            throw $exception;
        } catch (Throwable $exception) {

            report($exception);

            return response()->json([
                'message' => 'Unable to perform semantic search. Please try again.',
            ], 503);
        }
    }

    /**
     * Hybrid retrieval and RAG answer generation.
     */
    public function ask(
        Request $request,
        Organization $organization,
        RagService $service
    ): JsonResponse {

        Gate::authorize('search', $organization);

        set_time_limit(360);

        $validated = $request->validate([

            'query' => [
                'required',
                'string',
                'max:500',
            ],

            'top_k' => [
                'sometimes',
                'integer',
                'min:1',
                'max:5',
            ],

            ...$this->filterRules(
                $request,
                $organization
            ),
        ]);

        try {

            // Generate the RAG answer using hybrid search,
            // candidate reranking and metadata filters.

            $result = $service->ask(
                $request->user(),
                $organization,
                $validated['query'],
                $validated['top_k'] ?? 5,
                $validated['filters'] ?? []
            );

            // Recheck authorization before returning results.

            Gate::authorize('search', $organization);

            // Save search history and performance metrics.

            SearchLog::create([

                'organization_id' => $organization->id,

                'user_id' => $request->user()->id,

                'query' => $validated['query'],

                'model' => $result['model'] ?? null,

                'sources_count' => count($result['sources'] ?? []),

                'retrieval_ms' => $result['metrics']['retrieval_ms'] ?? 0,

                'generation_ms' => $result['metrics']['generation_ms'] ?? 0,

                'total_ms' => $result['metrics']['total_ms'] ?? 0,

                'input_tokens' => $result['metrics']['input_tokens'] ?? 0,

                'output_tokens' => $result['metrics']['output_tokens'] ?? 0,
            ]);

            return response()->json($result);

        } catch (AuthorizationException $exception) {

            throw $exception;
        } catch (Throwable $exception) {

            report($exception);

            return response()->json([
                'message' => $exception instanceof GeminiChatException
                    ? $exception->getUserMessage()
                    : 'Unable to generate an answer. Please try again.',
            ], 503);
        }
    }

    public function askStream(
        Request $request,
        Organization $organization,
        StreamingRagService $service
    ): StreamedResponse {

        Gate::authorize('search', $organization);

        set_time_limit(360);

        $validated = $request->validate([

            'query' => [
                'required',
                'string',
                'max:500',
            ],

            'top_k' => [
                'sometimes',
                'integer',
                'min:1',
                'max:5',
            ],

            ...$this->filterRules(
                $request,
                $organization
            ),
        ]);

        $user = $request->user();

        return response()->stream(

            function () use (
                $user,
                $organization,
                $validated,
                $service
            ) {

                $emit = function (array $event): void {

                    echo json_encode(
                        $event,
                        JSON_UNESCAPED_UNICODE
                        | JSON_THROW_ON_ERROR
                    )."\n";

                    if (ob_get_level() > 0) {
                        ob_flush();
                    }

                    flush();
                };

                try {

                    foreach (
                        $service->stream(
                            $user,
                            $organization,
                            $validated['query'],
                            $validated['top_k'] ?? 3,
                            $validated['filters'] ?? []
                        ) as $event
                    ) {

                        if (connection_aborted()) {
                            break;
                        }

                        Gate::forUser($user)
                            ->authorize(
                                'search',
                                $organization
                            );

                        if ($event['type'] === 'done') {

                            $metrics =
                                $event['metrics'] ?? [];

                            SearchLog::create([

                                'organization_id' => $organization->id,

                                'user_id' => $user->id,

                                'query' => $validated['query'],

                                'model' => $event['model'] ?? null,

                                'sources_count' => count(
                                    $event['sources'] ?? []
                                ),

                                'retrieval_ms' => $metrics['retrieval_ms'] ?? 0,

                                'generation_ms' => $metrics['generation_ms'] ?? 0,

                                'total_ms' => $metrics['total_ms'] ?? 0,

                                'ttft_ms' => $metrics['ttft_ms'] ?? null,

                                'input_tokens' => $metrics['input_tokens'] ?? 0,

                                'output_tokens' => $metrics['output_tokens'] ?? 0,
                            ]);
                        }

                        $emit($event);
                    }

                } catch (AuthorizationException $exception) {

                    if (! connection_aborted()) {

                        $emit([
                            'type' => 'error',
                            'message' => 'You no longer have access to this organization.',
                        ]);
                    }

                } catch (Throwable $exception) {

                    report($exception);

                    if (! connection_aborted()) {

                        $emit([
                            'type' => 'error',
                            'message' => $exception instanceof GeminiChatException
                                ? $exception->getUserMessage()
                                : 'Unable to complete AI generation. Please try again.',
                        ]);
                    }
                }
            },

            200,

            [
                'Content-Type' => 'application/x-ndjson; charset=UTF-8',

                'Cache-Control' => 'no-cache, no-store, no-transform',

                'X-Accel-Buffering' => 'no',
            ]
        );
    }

    /**
     * Retrieve the authenticated user's search history
     * within the selected organization.
     */
    public function history(
        Request $request,
        Organization $organization
    ) {
        Gate::forUser($request->user())
            ->authorize('search', $organization);

        $validated = $request->validate([
            'search' => [
                'nullable',
                'string',
                'max:500',
            ],

            'date_from' => [
                'nullable',
                'date_format:Y-m-d',
            ],

            'date_to' => [
                'nullable',
                'date_format:Y-m-d',
            ],

            'page' => [
                'nullable',
                'integer',
                'min:1',
            ],
        ]);

        if (
            ! empty($validated['date_from'])
            && ! empty($validated['date_to'])
            && $validated['date_from'] > $validated['date_to']
        ) {
            throw ValidationException::withMessages([
                'date_to' => [
                    'The end date must be after or equal to the start date.',
                ],
            ]);
        }

        $query = SearchLog::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $request->user()->id);

        // Filter by question.

        if (! empty($validated['search'])) {

            $search = mb_strtolower(
                trim($validated['search'])
            );

            $query->whereRaw(
                'LOWER(query) LIKE ?',
                ['%'.$search.'%']
            );
        }

        // Filter by date.

        if (! empty($validated['date_from'])) {

            $query->whereDate(
                'created_at',
                '>=',
                $validated['date_from']
            );
        }

        if (! empty($validated['date_to'])) {

            $query->whereDate(
                'created_at',
                '<=',
                $validated['date_to']
            );
        }

        // Calculate statistics for the filtered results.

        $statistics = (clone $query)
            ->selectRaw('
            COUNT(*) AS total_searches,
            AVG(total_ms) AS average_response_ms,
            AVG(retrieval_ms) AS average_retrieval_ms,
            AVG(ttft_ms) AS average_ttft_ms,
            COALESCE(SUM(input_tokens), 0) AS total_input_tokens,
            COALESCE(SUM(output_tokens), 0) AS total_output_tokens
        ')
            ->first();

        // Return paginated search history.

        $history = (clone $query)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        Gate::forUser($request->user())
            ->authorize('search', $organization);

        return response()->json([
            'history' => $history,

            'statistics' => [
                'total_searches' => (int) $statistics->total_searches,

                'average_response_ms' => $statistics->average_response_ms !== null
                        ? round($statistics->average_response_ms, 2)
                        : null,

                'average_retrieval_ms' => $statistics->average_retrieval_ms !== null
                        ? round($statistics->average_retrieval_ms, 2)
                        : null,

                'average_ttft_ms' => $statistics->average_ttft_ms !== null
                        ? round($statistics->average_ttft_ms, 2)
                        : null,

                'total_input_tokens' => (int) $statistics->total_input_tokens,

                'total_output_tokens' => (int) $statistics->total_output_tokens,
            ],
        ]);
    }

    /**
     * Shared metadata filter validation rules.
     */
    private function filterRules(
        Request $request,
        Organization $organization
    ): array {

        return [

            // Only allow supported metadata filters.

            'filters' => [
                'sometimes',
                'array:date_from,date_to,author,document_id',
            ],

            // Start date.

            'filters.date_from' => [
                'nullable',
                'date_format:Y-m-d',
            ],

            // End date must not precede the start date.

            'filters.date_to' => [
                'nullable',
                'date_format:Y-m-d',

                Rule::when(
                    $request->filled('filters.date_from'),
                    ['after_or_equal:filters.date_from']
                ),
            ],

            // Document author.

            'filters.author' => [
                'nullable',
                'string',
                'max:255',
            ],

            // Only allow documents belonging
            // to the selected organization.

            'filters.document_id' => [
                'nullable',
                'integer',
                'min:1',

                Rule::exists('documents', 'id')
                    ->where(
                        'organization_id',
                        $organization->id
                    ),
            ],
        ];
    }
}
