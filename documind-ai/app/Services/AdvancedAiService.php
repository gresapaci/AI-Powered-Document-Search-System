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
        $context = '';
        if ($mode === 'ask' && $this->isConversationRequest($question)) {
            $turns = $this->previousTurns($chatId, $scope, 4, true);
            $context = $turns ? 'Earlier turns of this conversation (reference only, '
                .'never evidence): '.json_encode($turns, JSON_UNESCAPED_UNICODE)."\n"
                .'The user asks about those earlier turns. Summarize them using only '
                .'facts supported by the supplied sources, with valid citations. '
                .'Do not cite earlier turns. ' : '';
        } elseif ($followUp && $mode === 'ask') {
            $history = array_column($this->previousTurns($chatId, $scope, 2, false), 'question');
            $context = $history ? 'Previous USER questions, for reference only: '
                .json_encode($history, JSON_UNESCAPED_UNICODE)."\n" : '';
        }

        return $prefix.$context.'Answer only the current question. '
            .'Previous questions and answers are not evidence. '
            ."Use $language and a $style style. Current question: ".$question;
    }

    /**
     * The text used to find evidence. It is the user's own question, completed
     * with the topic of earlier turns for follow-ups, and never the long
     * instructions that wrap the prompt: those would dominate the embedding.
     */
    public function retrievalQuery(
        int $chatId, string $question, string $mode, array $scope, bool $followUp
    ): string {
        if ($mode !== 'ask') {
            return mb_substr($question, 0, 500);
        }

        if ($this->isConversationRequest($question)) {
            $turns = $this->previousTurns($chatId, $scope, 4, true);
            $parts = [];
            foreach ($turns as $turn) {
                $parts[] = $turn['question'];
                $parts[] = mb_substr((string) ($turn['answer'] ?? ''), 0, 200);
            }

            return mb_substr(trim(implode(' ', array_filter($parts)).' '.$question), 0, 1200);
        }

        if ($followUp) {
            $last = $this->previousTurns($chatId, $scope, 1, false)[0]['question'] ?? '';

            return mb_substr(trim($last.' '.$question), 0, 800);
        }

        return mb_substr($question, 0, 500);
    }

    /**
     * Requests such as "summarize your previous answers" talk about the
     * conversation itself and cannot be matched to documents by their words.
     */
    public function isConversationRequest(string $question): bool
    {
        $action = '(?:summari[sz]e|summary|recap|sum\s+up|overview|tl;?dr|rewrite|repeat|'
            .'p[eë]rmbledh\w*|permbledh\w*|shkurto\w*|p[eë]rs[eë]rit\w*)';
        $target = '(?:previous|earlier|above|prior|so\s+far|last|answers?|conversation|'
            .'chat|discussion|said|p[eë]rgjigj\w*|m[eë]\s+sip[eë]r|deri\s+tani|biseda\w*)';

        return (bool) preg_match(
            '/\b'.$action.'\b.{0,60}\b'.$target.'\b|\b'.$target.'\b.{0,60}\b'.$action.'\b/iu',
            $question
        );
    }

    /**
     * @return array<int, array{question: string, answer?: string}>
     */
    private function previousTurns(int $chatId, array $scope, int $limit, bool $withAnswers): array
    {
        $rows = DB::table('ai_turns')->where('conversation_id', $chatId)
            ->where('mode', 'ask')->latest('id')->limit(8)->get();

        if (! $withAnswers) {
            // Plain follow-ups only reuse questions asked about the same scope.
            $rows = $rows->filter(fn ($t) => json_decode($t->scope, true) === $scope);
        }

        return $rows->take($limit)->reverse()->map(function ($t) use ($withAnswers) {
            $turn = ['question' => mb_substr((string) $t->question, 0, 250)];
            if ($withAnswers) {
                $answer = preg_replace('/\s*\[\d+\]/', '', (string) $t->answer);
                $turn['answer'] = mb_substr(trim((string) $answer), 0, 500);
            }

            return $turn;
        })->values()->all();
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
