<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Organization;
use App\Models\SearchLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class WorkspaceStatsController extends Controller
{
    public function index(
        Request $request,
        Organization $organization
    ): JsonResponse {

        Gate::authorize('view', $organization);

        $documents = Document::query()
            ->where('organization_id', $organization->id);

        $totalDocuments = (clone $documents)->count();

        $aiReady = (clone $documents)
            ->where('status', 'ready')
            ->where('embedding_status', 'ready')
            ->count();

        $teamMembers = DB::table('organization_user')
            ->where('organization_id', $organization->id)
            ->count();

        $mySearches = SearchLog::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $request->user()->id)
            ->count();

        return response()->json([
            'organization_id' => $organization->id,
            'total_documents' => $totalDocuments,
            'ai_ready' => $aiReady,
            'team_members' => $teamMembers,
            'my_searches' => $mySearches,
        ]);
    }
}
