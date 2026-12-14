<?php

namespace App\Services;

class SummaryQualityService
{
    public function buildPrompt(
        string $language,
        string $style
    ): string {
        $language = $language === 'sq'
            ? 'Albanian'
            : 'English';

        $instructions = match ($style) {
            'quick' => 'Return only the most important facts.',

            'key-findings' => 'Focus on findings, results and conclusions.',

            'executive' => 'Focus on objectives, outcomes, risks and decisions.',

            'action-items' => 'Extract explicitly stated actions, responsibilities and deadlines.',

            default => 'Extract the important facts, findings and relevant details.',
        };

        return "Summarize the provided document passages in $language. "
            .$instructions.' '
            .'Use short, complete bullet points. '
            .'Write one factual point per line. '
            .'Place valid source citations immediately after every point. '
            .'Preserve exact numbers, currencies, dates and names. '
            .'Do not repeat information. '
            .'Do not add introductions or conclusions. '
            .'Do not invent missing facts or actions. '
            .'If no relevant evidence is available, use the required abstention response.';
    }

    public function consolidate(array $sections): array
    {
        $points = [];
        $sources = [];
        $sourceMap = [];
        $skipped = 0;
        $duplicates = 0;

        foreach ($sections as $section) {

            $answer = trim(
                (string) ($section['answer'] ?? '')
            );

            $localSources = $section['sources'] ?? [];

            if (
                $this->isUnavailable($answer)
                || empty($localSources)
            ) {
                $skipped++;

                continue;
            }

            $localMap = [];

            foreach ($localSources as $source) {

                $number = (int) (
                    $source['source_number'] ?? 0
                );

                if (
                    $number < 1
                    || empty($source['document_id'])
                ) {
                    continue;
                }

                $localMap[$number] = $source;
            }

            $lines = preg_split('/\R/u', $answer);

            $accepted = false;

            foreach ($lines ?: [] as $line) {

                $line = trim($line);

                if (
                    $line === ''
                    || $this->isUnavailable($line)
                ) {
                    continue;
                }

                preg_match_all(
                    '/\[(\d+)\]/',
                    $line,
                    $matches
                );

                $numbers = array_map(
                    'intval',
                    $matches[1] ?? []
                );

                if (empty($numbers)) {
                    continue;
                }

                if (
                    array_diff(
                        $numbers,
                        array_keys($localMap)
                    )
                ) {
                    continue;
                }

                $plain = preg_replace(
                    '/^\s*(?:[-*•]|\d+[.)])\s+/u',
                    '',
                    $line
                );

                $plain = preg_replace(
                    '/\[\d+\]/',
                    '',
                    $plain
                );

                $plain = trim($plain);

                if ($plain === '') {
                    continue;
                }

                $key = hash(
                    'sha256',
                    trim(
                        preg_replace(
                            '/\s+/u',
                            ' ',
                            $plain
                        )
                    )
                );

                if (isset($points[$key])) {
                    $duplicates++;
                    $accepted = true;

                    continue;
                }

                $remapped = preg_replace_callback(
                    '/\[(\d+)\]/',
                    function ($match) use (
                        $localMap,
                        &$sourceMap,
                        &$sources
                    ) {
                        $source = $localMap[
                            (int) $match[1]
                        ];

                        $sourceKey = hash(
                            'sha256',
                            json_encode([
                                $source['document_id'],
                                $source['page_number'] ?? 1,
                                $source['content'] ?? '',
                            ], JSON_THROW_ON_ERROR)
                        );

                        if (! isset($sourceMap[$sourceKey])) {

                            $newNumber = count($sources) + 1;

                            $sourceMap[$sourceKey] = $newNumber;

                            $source['source_number'] = $newNumber;

                            $sources[] = $source;
                        }

                        return '['.$sourceMap[$sourceKey].']';
                    },
                    $line
                );

                $remapped = preg_replace(
                    '/^\s*(?:[-*•]|\d+[.)])\s+/u',
                    '',
                    $remapped
                );

                $points[$key] = '• '.trim($remapped);

                $accepted = true;
            }

            if (! $accepted) {
                $skipped++;
            }
        }

        return [
            'answer' => implode(
                "\n\n",
                array_values($points)
            ),

            'sources' => $sources,

            'points_count' => count($points),

            'sections_total' => count($sections),

            'sections_skipped' => $skipped,

            'duplicates_removed' => $duplicates,
        ];
    }

    private function isUnavailable(
        string $answer
    ): bool {
        return in_array(
            mb_strtolower(trim($answer)),
            array_map('mb_strtolower', [
                '',
                RagAnswerValidator::ABSTENTION,
                RagAnswerValidator::NO_SOURCES,
                RagAnswerValidator::INVALID_CITATIONS,
                RagAnswerValidator::MISSING_CITATIONS,
            ]),
            true
        );
    }
}
