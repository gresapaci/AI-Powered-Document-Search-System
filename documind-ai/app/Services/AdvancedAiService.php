<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\User;
use App\Support\AdvancedPreferences;
use Illuminate\Support\Facades\DB;

class AdvancedAiService
{
    public function resolveScope(Organization $org, array $input): array
    {
        $ids = array_map('intval', $input['document_ids'] ?? []);
        $collection = $input['collection_id'] ?? null;
        abort_if($collection && $ids, 422, 'Choose documents or a collection.');
        if ($collection) {
            abort_unless($org->collections()->whereKey($collection)->exists(), 404);
            $ids = $org->documents()->where('collection_id', $collection)
                ->where('status', 'ready')->where('embedding_status', 'ready')
                ->limit(6)->pluck('id')->map(fn ($id) => (int) $id)->all();
            abort_unless(count($ids) && count($ids) <= 5, 422,
                'Select a collection containing 1-5 AI Ready documents.');
        }
        $ids = array_values(array_unique($ids));
        sort($ids);
        if ($ids) {
            abort_unless($org->documents()->whereIn('id', $ids)
                ->where('status', 'ready')->where('embedding_status', 'ready')
                ->count() === count($ids), 404, 'Document not available.');
        }

        return $ids;
    }

    public function buildQuestion(
        User $user, int $chatId, string $question, string $mode,
        array $scope, bool $followUp
    ): string {
        $prefs = AdvancedPreferences::get($user);
        $language = $prefs['language'] === 'sq' ? 'Albanian' : 'English';
        $style = $prefs['answer_style'] === 'detailed' ? 'detailed' : 'concise';
        $prefix = match ($mode) {
            'compare' => app(
                DocumentComparisonService::class
            )->buildPrompt(),

            'suggest' => 'Suggest three questions answerable from the sources. '
                .'Write one per line with a valid citation. ',

            default => '',
        };
        $history = [];
        if ($followUp && $mode === 'ask') {
            $history = DB::table('ai_turns')->where('conversation_id', $chatId)
                ->where('mode', 'ask')->latest('id')->limit(6)->get()
                ->filter(fn ($t) => json_decode($t->scope, true) === $scope)
                ->take(2)->reverse()->pluck('question')
                ->map(fn ($q) => mb_substr($q, 0, 250))->values()->all();
        }
        $context = $history ? 'Previous USER questions, for reference only: '
            .json_encode($history, JSON_UNESCAPED_UNICODE)."\n" : '';

        return $prefix.$context.'Answer only the current question. '
            .'Previous questions are not evidence. '
            ."Use $language and a $style style. Current question: ".$question;
    }

    public static function safeSources(array $sources): array
    {
        // The source passage remains private, never export storage paths.
        return array_values(array_map(fn ($s) => [
            'source_number' => (int) ($s['source_number'] ?? 0),
            'document_id' => (int) ($s['document_id'] ?? 0),
            'title' => mb_substr((string) ($s['title'] ?? 'Document'), 0, 255),
            'page_number' => max(1, (int) ($s['page_number'] ?? 1)),
            'content' => mb_substr((string) ($s['content'] ?? ''), 0, 3000),
        ], $sources));
    }

    public static function turn(object $row): array
    {
        $result = (array) $row;

        foreach (['scope', 'sources', 'metrics'] as $field) {
            $result[$field] = json_decode(
                $result[$field],
                true
            ) ?? [];
        }

        if (($result['mode'] ?? '') === 'compare') {
            $result['comparison'] = app(
                DocumentComparisonService::class
            )->analyze(
                (string) ($result['answer'] ?? ''),
                $result['sources'],
                $result['scope']
            );
        }

        return $result;
    }
}
