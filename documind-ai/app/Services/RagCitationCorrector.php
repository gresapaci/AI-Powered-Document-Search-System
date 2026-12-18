<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One bounded correction attempt for an answer that failed citation
 * validation. The corrected answer goes through the same validator, so a
 * second failure is reported exactly as before: citations are never invented
 * and grounding validation is never relaxed.
 */
class RagCitationCorrector
{
    public function __construct(private RagAnswerValidator $validator) {}

    /**
     * @param  array  $messages  the original prompt
     * @param  array  $sources  numbered sources the answer may cite
     * @return array{answer: string, input_tokens: int, output_tokens: int, model: ?string}|null
     */
    public function correct(
        OllamaChatService $chat,
        array $messages,
        string $draft,
        array $sources,
        string $failure
    ): ?array {
        if (! config('rag_security.citation_correction', true)) {
            return null;
        }

        $numbers = array_values(array_unique(array_map(
            'intval',
            array_column($sources, 'source_number')
        )));

        if ($numbers === []) {
            return null;
        }

        $reason = $failure === RagAnswerValidator::INVALID_CITATIONS
            ? 'it cited source numbers that do not exist'
            : 'it contained no source citations';

        $messages[] = [
            'role' => 'assistant',
            'content' => mb_substr($draft, 0, 6000),
        ];

        $messages[] = [
            'role' => 'user',
            'content' => 'Your previous answer was rejected because '.$reason.'. '
                .'Rewrite it using only the supplied sources. '
                .'Place a citation such as [1] immediately after every factual claim, '
                .'written as separate brackets like [1] [2], never [1, 2]. '
                .'The only valid source numbers are: '.implode(', ', $numbers).'. '
                .'Do not add facts that are not in the sources. '
                .'If the sources do not answer the question, reply exactly: '
                .RagAnswerValidator::ABSTENTION.' '
                .'Return only the final answer.',
        ];

        try {
            $result = $chat->generate($messages);
        } catch (Throwable $e) {
            // The original validation failure stands.
            Log::warning('rag.citation_correction_failed', [
                'error' => $e::class,
            ]);

            return null;
        }

        return [
            'answer' => $this->validator->validate((string) $result['answer'], $sources),
            'input_tokens' => (int) ($result['input_tokens'] ?? 0),
            'output_tokens' => (int) ($result['output_tokens'] ?? 0),
            'model' => $result['model'] ?? null,
        ];
    }

    /**
     * One attempt to turn an unstructured comparison into DIFFERENCE /
     * SIMILARITY / MISSING lines. Returns null unless the rewrite is both
     * validly cited and structured, so the original answer is kept otherwise.
     *
     * @return array{answer: string, input_tokens: int, output_tokens: int}|null
     */
    public function restructureComparison(
        OllamaChatService $chat,
        array $messages,
        string $draft,
        array $sources,
        array $scope
    ): ?array {
        if (! config('rag_security.comparison_correction', true)) {
            return null;
        }

        $messages[] = [
            'role' => 'assistant',
            'content' => mb_substr($draft, 0, 6000),
        ];

        $messages[] = [
            'role' => 'user',
            'content' => 'Rewrite your comparison as one point per line. '
                .'Start every line with exactly DIFFERENCE:, SIMILARITY: or MISSING:. '
                .'Every DIFFERENCE and SIMILARITY line must cite passages from at least '
                .'two different documents, written as [1] [3] and never [1, 3]. '
                .'Use only the supplied sources and source numbers. '
                .'No introduction, headings, tables or conclusion. '
                .'Return only those lines.',
        ];

        try {
            $result = $chat->generate($messages);
        } catch (Throwable $e) {
            Log::warning('rag.comparison_correction_failed', ['error' => $e::class]);

            return null;
        }

        $answer = $this->validator->validate((string) $result['answer'], $sources);

        $analysis = app(DocumentComparisonService::class)
            ->analyze($answer, $sources, $scope);

        if ($this->validator->isCitationFailure($answer) || ! $analysis['structured']) {
            return null;
        }

        return [
            'answer' => $answer,
            'input_tokens' => (int) ($result['input_tokens'] ?? 0),
            'output_tokens' => (int) ($result['output_tokens'] ?? 0),
        ];
    }
}
