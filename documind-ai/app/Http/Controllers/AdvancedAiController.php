<?php

namespace App\Http\Controllers;

use App\Exceptions\GeminiChatException;
use App\Jobs\ProcessSummaryBatch;
use App\Models\Organization;
use App\Services\AdvancedAiService;
use App\Services\StreamingRagService;
use App\Services\SummaryQualityService;
use App\Support\AdvancedPreferences;
use App\Support\ChatModelChoice;
use App\Support\WorkspaceActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Throwable;

class AdvancedAiController extends Controller
{
    private function chats(Request $r, Organization $org)
    {
        Gate::authorize('search', $org);

        return DB::table('ai_conversations')->where('organization_id', $org->id)
            ->where('user_id', $r->user()->id);
    }

    private function chat(Request $r, Organization $org, int $id): object
    {
        $chat = $this->chats($r, $org)->where('id', $id)->first();
        abort_unless($chat, 404);

        return $chat;
    }

    public function index(Request $r, Organization $organization)
    {
        $q = $r->validate(['q' => 'nullable|string|max:100']);

        return $this->chats($r, $organization)
            ->when($q['q'] ?? null, fn ($builder, $value) => $builder->whereRaw('LOWER(title) LIKE ?', ['%'.mb_strtolower($value).'%']))
            ->latest('updated_at')->paginate(30);
    }

    public function store(Request $r, Organization $organization)
    {
        Gate::authorize('search', $organization);
        $v = $r->validate(['title' => 'nullable|string|max:150']);
        $id = DB::table('ai_conversations')->insertGetId([
            'organization_id' => $organization->id,
            'user_id' => $r->user()->id,
            'title' => $v['title'] ?? 'New conversation',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return response()->json($this->chat($r, $organization, $id), 201);
    }

    public function show(Request $r, Organization $organization, int $chat)
    {
        $record = $this->chat($r, $organization, $chat);
        $turns = DB::table('ai_turns')->where('conversation_id', $chat)
            ->latest('id')->limit(100)->get()->reverse()->values()
            ->map(fn ($row) => AdvancedAiService::turn($row));

        return ['conversation' => $record, 'turns' => $turns];
    }

    public function rename(Request $r, Organization $organization, int $chat)
    {
        $this->chat($r, $organization, $chat);
        $v = $r->validate(['title' => 'required|string|max:150']);
        $this->chats($r, $organization)->where('id', $chat)->update([
            'title' => $v['title'], 'updated_at' => now(),
        ]);

        return $this->chat($r, $organization, $chat);
    }

    public function destroy(Request $r, Organization $organization, int $chat)
    {
        $this->chat($r, $organization, $chat);
        $lock = Cache::lock('ai-chat:'.$chat, 600);
        abort_unless($lock->get(), 409, 'Conversation busy.');
        try {
            $this->chats($r, $organization)->where('id', $chat)->delete();
        } finally {
            $lock->release();
        }

        return response()->noContent();
    }

    public function send(
        Request $r, Organization $organization, int $chat,
        AdvancedAiService $ai, StreamingRagService $rag, ChatModelChoice $choice
    ) {
        $record = $this->chat($r, $organization, $chat);
        $v = $r->validate([
            'question' => 'required|string|max:1000',
            'request_id' => 'required|uuid',
            'mode' => ['required', Rule::in(['ask', 'compare', 'suggest'])],
            'document_ids' => 'sometimes|array|max:5',
            'document_ids.*' => 'integer|distinct|min:1',
            'collection_id' => 'nullable|integer|min:1',
            'follow_up' => 'sometimes|boolean',
        ]);
        $user = $r->user();
        $scope = $ai->resolveScope($organization, $v);
        abort_if($v['mode'] === 'compare' && count($scope) < 2, 422,
            'Select at least two AI Ready documents.');
        abort_if($v['mode'] === 'suggest' && ! $scope, 422,
            'Select a document or collection.');
        $model = AdvancedPreferences::get($user)['chat_model'];
        abort_unless(in_array($model, config('documind_advanced.chat_models'), true), 422);

        return response()->stream(function () use (
            $r, $organization, $chat, $v, $user, $scope,
            $ai, $rag, $choice, $model
        ) {
            $emit = static function (array $event): void {
                echo json_encode($event, JSON_UNESCAPED_UNICODE
                    | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)."\n";
                if (! app()->runningUnitTests()) {
                    if (ob_get_level() > 0) {
                        @ob_flush();
                    }
                    flush();
                }
            };
            $lock = Cache::lock('ai-chat:'.$chat, 600);
            if (! $lock->get()) {
                $emit(['type' => 'error', 'message' => 'Conversation busy.']);

                return;
            }
            try {
                $this->chat($r, $organization, $chat);
                $existing = DB::table('ai_turns')->where('conversation_id', $chat)
                    ->where('request_id', $v['request_id'])->first();
                if ($existing) {
                    $emit(['type' => 'done', 'turn' => AdvancedAiService::turn($existing)]);

                    return;
                }
                abort_if(DB::table('ai_turns')->where('conversation_id', $chat)
                    ->count() >= 100, 422, 'Start a new conversation.');
                $question = $ai->buildQuestion($user, $chat, $v['question'],
                    $v['mode'], $scope, $v['follow_up'] ?? false);
                $filters = $scope ? ['scope_document_ids' => $scope] : [];
                $options = [
                    'mode' => $v['mode'],
                    'scope' => $scope,
                    'retrieval_query' => $ai->retrievalQuery($chat, $v['question'],
                        $v['mode'], $scope, $v['follow_up'] ?? false),
                ];
                $topK = $scope ? min(10, count($scope) * 2) : 3;
                if ($v['mode'] === 'ask' && $ai->isConversationRequest($v['question'])) {
                    $topK = max($topK, 5);
                }
                $emit(['type' => 'status', 'message' => 'Retrieving evidence...']);
                $final = $choice->run($model, function () use (
                    $rag, $user, $organization, $question, $options, $topK, $filters, $emit
                ) {
                    foreach ($rag->stream($user, $organization, $question,
                        $topK, $filters, $options) as $event) {
                        if (connection_aborted()) {
                            return null;
                        }
                        if ($event['type'] === 'status') {
                            $emit($event);
                        }
                        // Do not publish provisional tokens or raw context.
                        if ($event['type'] === 'done') {
                            return $event;
                        }
                        if ($event['type'] === 'error') {
                            throw new \RuntimeException('RAG failed.');
                        }
                    }

                    return null;
                });
                if (connection_aborted()) {
                    return;
                }
                if (! $final) {
                    throw new \RuntimeException('No completed response.');
                }
                $sources = AdvancedAiService::safeSources($final['sources'] ?? []);
                if ($scope) {
                    foreach ($sources as $source) {
                        abort_unless(in_array($source['document_id'], $scope, true), 409);
                    }
                }
                $answer = (string) ($final['answer'] ?? '');
                abort_if(trim($answer) === '', 502);
                $saved = DB::transaction(function () use (
                    $r, $organization, $chat, $v, $scope, $final, $answer, $sources,
                    $model
                ) {
                    Organization::query()->lockForUpdate()->findOrFail($organization->id);
                    $current = $this->chat($r, $organization, $chat);
                    $sourceIds = array_values(array_unique(array_merge(
                        $scope, array_column($sources, 'document_id')
                    )));
                    abort_unless($organization->documents()->whereIn('id', $sourceIds)
                        ->where('status', 'ready')->where('embedding_status', 'ready')
                        ->count() === count($sourceIds), 409, 'Sources changed.');
                    $metrics = $final['metrics'] ?? [];
                    $id = DB::table('ai_turns')->insertGetId([
                        'conversation_id' => $chat, 'request_id' => $v['request_id'],
                        'question' => $v['question'], 'answer' => $answer,
                        'mode' => $v['mode'], 'scope' => json_encode($scope),
                        'sources' => json_encode($sources, JSON_THROW_ON_ERROR),
                        'metrics' => json_encode($final['metrics'] ?? []),
                        'model' => $final['model'] ?? $model,
                        'duration_ms' => max(0, (int) ($metrics['total_ms'] ?? 0)),
                        'input_tokens' => max(0, (int) ($metrics['input_tokens'] ?? 0)),
                        'output_tokens' => max(0, (int) ($metrics['output_tokens'] ?? 0)),
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    foreach ($sourceIds as $sourceId) {
                        DB::table('ai_turn_documents')->insert([
                            'turn_id' => $id, 'document_id' => $sourceId,
                        ]);
                    }
                    $this->chats($r, $organization)->where('id', $chat)->update([
                        'title' => $current->title === 'New conversation'
                            ? mb_substr($v['question'], 0, 70) : $current->title,
                        'updated_at' => now(),
                    ]);
                    WorkspaceActivity::record($organization->id, $r->user()->id,
                        'ai.answer.completed', 'conversation', $chat);

                    return DB::table('ai_turns')->where('id', $id)->first();
                });
                $emit(['type' => 'done', 'turn' => AdvancedAiService::turn($saved)]);
            } catch (Throwable $e) {
                report($e);
                if (! connection_aborted()) {
                    $emit(['type' => 'error',
                        'message' => $e instanceof GeminiChatException
                            ? $e->getUserMessage()
                            : 'Generation failed or access changed. Please retry.']);
                }
            } finally {
                $lock->release();
            }
        }, 200, [
            'Content-Type' => 'application/x-ndjson',
            'Cache-Control' => 'no-store', 'X-Accel-Buffering' => 'no',
        ]);
    }

    public function feedback(Request $r, Organization $organization, int $chat, int $turn)
    {
        $this->chat($r, $organization, $chat);
        $v = $r->validate(['feedback' => ['present', 'nullable', Rule::in(['up', 'down'])]]);
        $query = DB::table('ai_turns')->where('conversation_id', $chat)->where('id', $turn);
        abort_unless($query->exists(), 404);
        $query->update(['feedback' => $v['feedback'], 'updated_at' => now()]);

        return AdvancedAiService::turn($query->first());
    }

    public function summaries(
        Request $r,
        Organization $organization
    ) {
        Gate::authorize('search', $organization);

        return DB::table('ai_summary_runs as run')
            ->join(
                'documents as d',
                'd.id',
                '=',
                'run.document_id'
            )
            ->where(
                'run.organization_id',
                $organization->id
            )
            ->where(
                'run.user_id',
                $r->user()->id
            )
            ->select(
                'run.*',
                'd.title as document_title'
            )
            ->latest('run.id')
            ->limit(20)
            ->get()
            ->map(function ($row) {

                $row->sections = json_decode(
                    $row->sections,
                    true
                ) ?? [];

                $row->total_chunks = count(
                    json_decode(
                        $row->chunk_ids,
                        true
                    ) ?? []
                );

                $row->consolidated = $row->status === 'ready'
                    ? app(SummaryQualityService::class)
                        ->consolidate($row->sections)
                    : null;

                unset($row->chunk_ids);

                return $row;
            });
    }

    public function summarize(Request $r, Organization $organization)
    {
        Gate::authorize('search', $organization);
        $v = $r->validate(['document_id' => 'required|integer|min:1',
            'style' => ['required', Rule::in(['quick', 'detailed', 'key-findings',
                'executive', 'action-items'])]]);

        $prefs = AdvancedPreferences::get($r->user());
        abort_unless(in_array($prefs['chat_model'], config('documind_advanced.chat_models'), true),
            422);
        $id = DB::transaction(function () use ($r, $organization, $v, $prefs) {
            $org = Organization::query()->lockForUpdate()->findOrFail($organization->id);
            Gate::authorize('search', $org);
            $doc = $org->documents()->whereKey($v['document_id'])
                ->where('status', 'ready')->where('embedding_status', 'ready')
                ->lockForUpdate()->firstOrFail();
            $max = (int) config('documind_advanced.summary_max_chunks');
            $ids = $doc->chunks()->orderBy('chunk_index')->limit($max + 1)->pluck('id')->all();
            abort_unless(count($ids), 422, 'This document has no indexed content to summarize.');
            abort_unless(count($ids) <= $max, 422,
                'This document is too long to summarize: summaries currently support '
                ."documents of up to $max indexed sections. It can still be searched "
                .'and compared.');
            abort_if(DB::table('ai_summary_runs')->where('user_id', $r->user()->id)
                ->whereIn('status', ['pending', 'processing'])->count() >= 2, 429);

            return DB::table('ai_summary_runs')->insertGetId([
                'organization_id' => $org->id, 'user_id' => $r->user()->id,
                'document_id' => $doc->id, 'style' => $v['style'],
                'language' => $prefs['language'], 'model' => $prefs['chat_model'],
                'status' => 'pending', 'cursor' => 0,
                'chunk_ids' => json_encode($ids), 'sections' => '[]',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        try {
            ProcessSummaryBatch::dispatch($id, 0);
        } catch (Throwable $e) {
            DB::table('ai_summary_runs')->where('id', $id)->update([
                'status' => 'failed', 'error' => 'Unable to queue summary.']);
            report($e);
            abort(503, 'Unable to queue summary.');
        }

        return response()->json(['id' => $id], 202);
    }
}
