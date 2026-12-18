<?php

namespace App\Http\Controllers;

use App\Services\EmbeddingRecovery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Optional wake-up call for hosts that stop idle services (Render Free).
 *
 * A request from a free scheduler wakes the service, which starts the queue
 * worker; the worker then runs any job that came due while it slept. The
 * endpoint is POST only, disabled unless EMBEDDING_RESUME_TOKEN holds a long
 * secret, and only queues work for documents that are already waiting.
 */
class EmbeddingRecoveryController extends Controller
{
    private const MIN_TOKEN_LENGTH = 32;

    public function __invoke(Request $request, EmbeddingRecovery $recovery): JsonResponse
    {
        $secret = (string) config('gemini.embedding.resume_token');

        // A short or missing secret leaves the endpoint switched off.
        abort_if(strlen($secret) < self::MIN_TOKEN_LENGTH, 404);

        $given = (string) ($request->bearerToken() ?? $request->header('X-Resume-Token'));

        abort_unless(hash_equals($secret, $given), 403);

        // Repeated calls within half a minute do no extra work.
        if (! Cache::add('embedding-resume-cooldown', true, 30)) {
            return response()->json(['resumed' => 0, 'cooldown' => true]);
        }

        return response()->json(['resumed' => $recovery->resumeLost()]);
    }
}
