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

        $answer = trim($answer);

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

        if (
            config('rag_security.require_citations', true)
            && empty($citationNumbers)
        ) {
            return self::MISSING_CITATIONS;
        }

        return $answer;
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
