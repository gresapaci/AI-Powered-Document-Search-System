<?php

namespace App\Services;

class AnswerEvaluationService
{
    public function evaluate(
        string $answer,
        string $expectedAnswer,
        array $sources,
        array $expectedSources,
        bool $answerable = true
    ): array {

        // Extract citations from the generated answer.

        preg_match_all(
            '/\[(\d+)\]/',
            $answer,
            $matches
        );

        $citations = array_map(
            'intval',
            $matches[1] ?? []
        );

        $uniqueCitations = array_values(
            array_unique($citations)
        );

        // Build a map of available source numbers.

        $sourceMap = [];

        foreach (array_values($sources) as $index => $source) {

            $number = (int) (
                $source['source_number']
                ?? $index + 1
            );

            $sourceMap[$number] = $source;
        }

        $availableNumbers = array_keys($sourceMap);

        $validCitations = array_values(
            array_intersect(
                $uniqueCitations,
                $availableNumbers
            )
        );

        $invalidCitations = array_values(
            array_diff(
                $uniqueCitations,
                $availableNumbers
            )
        );

        $citationValidity = count($uniqueCitations) > 0

            ? count($validCitations)
                / count($uniqueCitations)

            : null;

        // Check whether cited pages match expected pages.

        $expectedKeys = [];

        foreach ($expectedSources as $source) {

            $expectedKeys[] = $this->sourceKey(
                $source
            );
        }

        $expectedKeys = array_unique(
            $expectedKeys
        );

        $relevantCitations = [];

        $matchedPages = [];

        foreach ($validCitations as $number) {

            $key = $this->sourceKey(
                $sourceMap[$number]
            );

            if (in_array($key, $expectedKeys, true)) {

                $relevantCitations[] = $number;

                $matchedPages[$key] = true;
            }
        }

        $citationRelevance =
            count($uniqueCitations) > 0
            && count($expectedKeys) > 0

                ? count($relevantCitations)
                    / count($uniqueCitations)

                : null;

        $expectedSourceCoverage =
            count($expectedKeys) > 0

                ? count($matchedPages)
                    / count($expectedKeys)

                : null;

        // Detect explicit abstention.

        $abstained = $this->isAbstention(
            $answer
        );

        $citationError = str_contains(
            mb_strtolower($answer),
            'invalid citations'
        );

        return [

            'answerable' => $answerable,

            'abstained' => $abstained,

            'citation_error' => $citationError,

            'abstention_correct' =>
                !$citationError
                && ($answerable
                    ? !$abstained && trim($answer) !== ''
                    : $abstained),

            'citations_count' =>
                count($citations),

            'unique_citations_count' =>
                count($uniqueCitations),

            'valid_citations' =>
                $validCitations,

            'invalid_citations' =>
                $invalidCitations,

            'citation_validity' =>
                $citationValidity,

            'citation_coverage' =>
                $this->citationCoverage(
                    $answer,
                    $validCitations,
                    $abstained || $citationError
                ),

            'citation_relevance' =>
                $citationRelevance,

            'expected_source_coverage' =>
                $expectedSourceCoverage,

            'answer_similarity' =>
                $answerable && !$citationError

                    ? $this->answerSimilarity(
                        $answer,
                        $expectedAnswer
                    )

                    : null,

            // Requires human verification.

            'groundedness_score' => null,

            'factual_accuracy_score' => null,

            'requires_manual_review' => true,
        ];
    }

    private function sourceKey(
        array $source
    ): string {

        return (int) $source['document_id']
            . ':'
            . (int) $source['page_number'];
    }

    public function citationCoverage(
        string $answer,
        array $validCitations,
        bool $abstained = false
    ): ?float {

        if ($abstained || trim($answer) === '') {

            return null;
        }

        // Attach trailing citations to the sentence
        // preceding them before splitting sentences.

        $normalized = preg_replace(
            '/([.!?])\s*((?:\[\d+\]\s*)+)/u',
            ' $2$1 ',
            trim($answer)
        );

        $sentences = preg_split(
            '/(?<=[.!?])\s+|\R+/u',
            $normalized,
            -1,
            PREG_SPLIT_NO_EMPTY
        );

        $sentences = array_values(
            array_filter(
                $sentences,
                function ($sentence) {

                    $text = preg_replace(
                        '/\[\d+\]/',
                        '',
                        $sentence
                    );

                    return preg_match(
                        '/[\p{L}\p{N}]/u',
                        $text
                    ) === 1;
                }
            )
        );

        if (empty($sentences)) {

            return null;
        }

        $citedSentences = 0;

        foreach ($sentences as $sentence) {

            preg_match_all(
                '/\[(\d+)\]/',
                $sentence,
                $matches
            );

            $numbers = array_map(
                'intval',
                $matches[1] ?? []
            );

            if (!empty(
                array_intersect(
                    $numbers,
                    $validCitations
                )
            )) {

                $citedSentences++;
            }
        }

        return $citedSentences
            / count($sentences);
    }

    public function answerSimilarity(
        string $answer,
        string $expectedAnswer
    ): ?float {

        $actualTokens = $this->tokenize(
            $answer
        );

        $expectedTokens = $this->tokenize(
            $expectedAnswer
        );

        if (empty($expectedTokens)) {

            return null;
        }

        if (empty($actualTokens)) {

            return 0.0;
        }

        $common = count(
            array_intersect(
                $actualTokens,
                $expectedTokens
            )
        );

        $precision = $common
            / count($actualTokens);

        $recall = $common
            / count($expectedTokens);

        if (($precision + $recall) === 0.0) {

            return 0.0;
        }

        return 2 * $precision * $recall
            / ($precision + $recall);
    }

    private function tokenize(
        string $text
    ): array {

        // Ignore citation numbers when comparing answers.

        $text = preg_replace(
            '/\[\d+\]/',
            '',
            mb_strtolower($text)
        );

        $tokens = preg_split(
            '/[^\p{L}\p{N}]+/u',
            $text,
            -1,
            PREG_SPLIT_NO_EMPTY
        );

        return array_values(
            array_unique($tokens)
        );
    }

    public function isAbstention(
        string $answer
    ): bool {

        $answer = trim(
            mb_strtolower($answer)
        );

        $patterns = [

            '/^no relevant information was found/u',

            '/^(i could not|i cannot|i can\'t|i couldn\'t) find (sufficient|enough|relevant) information/u',

            '/^(the )?(provided )?(documents|sources|context) (do not|does not|don\'t) (contain|provide|mention|specify|state)/u',

            '/^there is (no|insufficient|not enough) information/u',

            '/^the (answer|information) is not (available|provided|mentioned|specified)/u',

            '/^nuk (kam|mund|ka|gjeta)/u',
        ];

        foreach ($patterns as $pattern) {

            if (preg_match($pattern, $answer)) {

                return true;
            }
        }

        return false;
    }
}
