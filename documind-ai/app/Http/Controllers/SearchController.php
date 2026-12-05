<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\SearchLog;
use App\Services\RagService;
use App\Services\VectorSearchService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Throwable;

class SearchController extends Controller
{
    public function search(
        Request $request,
        Organization $organization,
        VectorSearchService $service
    ) {
        Gate::authorize('search', $organization);

        $validated = $request->validate([
            'query' => [
                'required',
                'string',
                'max:500',
            ],
            'top_k' => [
                'nullable',
                'integer',
                'min:1',
                'max:10',
            ],
        ]);

        try {

            $results = $service->search(
                $request->user(),
                $organization,
                $validated['query'],
                $validated['top_k']
                    ?? config('services.ollama.top_k', 5)
            );

            return response()->json([
                'results' => $results,
            ]);

        } catch (Throwable $exception) {

            report($exception);

            return response()->json([
                'message' =>
                    'Semantic search failed. Please check the local AI service.',
            ], 503);
        }
    }

    public function ask(
        Request $request,
        Organization $organization,
        RagService $service
    ) {
        Gate::authorize('search', $organization);
          set_time_limit(360);

        $validated = $request->validate([
            'query' => [
                'required',
                'string',
                'max:500',
            ],

            'top_k' => [
                'nullable',
                'integer',
                'min:1',
                'max:5',
            ],
        ]);

        try {

            $result = $service->ask(
                $request->user(),
                $organization,
                $validated['query'],
                $validated['top_k']
                    ?? config('services.ollama.top_k', 5)
            );

            Gate::authorize('search', $organization);

            SearchLog::create([
                'organization_id' => $organization->id,

                'user_id' => $request->user()->id,

                'query' => $validated['query'],

                'model' => $result['model'],

                'sources_count' =>
                    count($result['sources']),

                ...$result['metrics'],
            ]);

            return response()->json($result);

        } catch (
            \Illuminate\Auth\Access\AuthorizationException $exception
        ) {
            throw $exception;

        } catch (Throwable $exception) {

            report($exception);

            return response()->json([
                'message' =>
                    'AI generation failed. Please check that Ollama is running.',
            ], 503);
        }
    }

    public function history(
        Request $request,
        Organization $organization
    ) {
        Gate::authorize('search', $organization);

        return response()->json(
            SearchLog::query()
                ->where(
                    'organization_id',
                    $organization->id
                )
                ->where(
                    'user_id',
                    $request->user()->id
                )
                ->latest()
                ->paginate(20)
        );
    }
}
