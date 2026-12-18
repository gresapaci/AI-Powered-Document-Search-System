<?php

namespace App\Services;

class RagAnswerValidator
{
    public const ABSTENTION =
        'I could not find sufficient information in the provided documents.';

    public const NO_SOURCES =
        'No relevant information was found in your documents.';

    public const INVALID_CITATIONS =
        'The generated answer contained invalid citations. Please try again.';

    public const MISSING_CITATIONS =
        'The generated answer contained missing citations. Please try again.';

    public function validate(
        string $answer,
        array $sources
    ): string {

        $answer = $this->normalizeCitations(trim($answer));

        if ($answer === '') {
            return self::ABSTENTION;
        }

        preg_match_all(
            '/\[(\d+)\]/',
            $answer,
            $matches
        );

        $citationNumbers = array_values(
            array_unique(
                array_map(
                    'intval',
                    $matches[1] ?? []
                )
            )
        );

        $validNumbers = array_map(
            'intval',
            array_column(
                $sources,
                'source_number'
            )
        );

        $invalidCitations = array_diff(
            $citationNumbers,
            $validNumbers
        );

        if (! empty($invalidCitations)) {
            return self::INVALID_CITATIONS;
        }

        if ($this->isAbstention($answer)) {
            return $answer;
        }

        // The abstention sentence followed by an explanation and no claims
        // with citations is still an abstention, not a missing citation.
        if (
            empty($citationNumbers)
            && stripos($answer, self::ABSTENTION) === 0
        ) {
            return self::ABSTENTION;
        }

        if (
            config('rag_security.require_citations', true)
            && empty($citationNumbers)
        ) {
            return self::MISSING_CITATIONS;
        }

        return $answer;
    }

    /** True when validate() rejected the answer because of its citations. */
    public function isCitationFailure(string $validated): bool
    {
        return in_array($validated, [
            self::INVALID_CITATIONS,
            self::MISSING_CITATIONS,
        ], true);
    }

    /**
     * Rewrites harmless citation spellings into the canonical "[n]" form:
     * "[1, 2]" -> "[1] [2]", "[Source 1]" -> "[1]". Numbers are never added,
     * removed or changed, so grounding checks see exactly what the model cited.
     */
    public function normalizeCitations(string $answer): string
    {
        $normalized = preg_replace_callback(
            '/[\[\x{3010}]\s*(?:sources?|src|burimi|burimet)?\s*[:#]?\s*'
            .'(\d+(?:\s*(?:,|;|and|dhe)\s*(?:sources?\s*)?\d+)*)\s*[\]\x{3011}]/iu',
            static function (array $match): string {
                preg_match_all('/\d+/', $match[1], $numbers);

                return implode(' ', array_map(
                    static fn (string $n): string => '['.$n.']',
                    $numbers[0]
                ));
            },
            $answer
        );

        return $normalized ?? $answer;
    }

    public function isAbstention(string $answer): bool
    {
        return in_array(
            mb_strtolower(trim($answer)),
            [
                mb_strtolower(self::ABSTENTION),
                mb_strtolower(self::NO_SOURCES),
            ],
            true
        );
    }
}
