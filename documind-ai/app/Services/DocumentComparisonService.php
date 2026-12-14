<?php

namespace App\Services;

class DocumentComparisonService
{
    public function buildPrompt(): string
    {
        return 'Compare the selected document sources '
            .'for the current request. '
            .'Compare the same aspect across documents. '
            .'Preserve exact numbers, currencies, dates, units and names. '
            .'Never change 100 into 1 or confuse percentages with amounts. '
            .'Do not assume that missing information means zero. '
            .'Distinguish missing evidence from contradictory evidence. '
            .'Use only the provided sources. '
            .'Return one complete comparison point per line. '
            .'Start each line with exactly one of these labels: '
            .'DIFFERENCE:, SIMILARITY:, MISSING:. '
            .'Keep these labels in English, but write the content '
            .'in the requested answer language. '
            .'For differences and similarities, cite the evidence '
            .'from every document involved. '
            .'Place citations directly after supported claims. '
            .'For missing information, cite available evidence '
            .'without inventing a citation for absent evidence. '
            .'Never combine citation numbers inside one bracket. '
            .'Use [1] [3], not [1, 3]. '
            .'Each category must start on a new line. '
            .'Example format: '
            .'DIFFERENCE: Price is 100 euros [1] versus 150 euros [2]. '
            .'Do not reuse the example values unless supported by the sources. '
            .'Do not add introductions, headings or conclusions. '
            .'If no comparison can be supported, use the required '
            .'abstention response. ';
    }

    public function analyze(
        string $answer,
        array $sources,
        array $scope
    ): array {
        $answer = preg_replace_callback(
            '/\[(\d+(?:\s*,\s*\d+)+)\]/',
            static function (array $match): string {
                $numbers = preg_split(
                    '/\s*,\s*/',
                    $match[1]
                );

                return implode(' ', array_map(
                    static fn ($number) => '['.$number.']',
                    $numbers
                ));
            },
            $answer
        );

        $answer = preg_replace(
            '/\s+(?=(?:DIFFERENCE|SIMILARITY|MISSING):)/iu',
            "\n",
            $answer
        );

        $groups = [
            'differences' => [],
            'similarities' => [],
            'missing' => [],
        ];

        $validSources = [];

        foreach ($sources as $source) {
            $number = (int) (
                $source['source_number'] ?? 0
            );

            $documentId = (int) (
                $source['document_id'] ?? 0
            );

            if ($number < 1 || $documentId < 1) {
                continue;
            }

            $validSources[$number] = $source;
        }

        $scope = array_values(array_unique(
            array_filter(array_map('intval', $scope))
        ));

        preg_match_all(
            '/\[(\d+)\]/',
            $answer,
            $matches
        );

        $citationNumbers = array_values(array_unique(
            array_map('intval', $matches[1] ?? [])
        ));

        $invalidCitations = array_values(array_diff(
            $citationNumbers,
            array_keys($validSources)
        ));

        $citedDocumentIds = [];

        foreach ($citationNumbers as $number) {
            if (! isset($validSources[$number])) {
                continue;
            }

            $citedDocumentIds[] = (int)
                $validSources[$number]['document_id'];
        }

        $citedDocumentIds = array_values(
            array_unique($citedDocumentIds)
        );

        $missingDocumentIds = array_values(array_diff(
            $scope,
            $citedDocumentIds
        ));

        $outsideDocumentIds = array_values(array_diff(
            $citedDocumentIds,
            $scope
        ));

        $fallback = false;
        $lines = preg_split('/\R/u', trim($answer));

        foreach ($lines ?: [] as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            if (! preg_match(
                '/^(DIFFERENCE|SIMILARITY|MISSING):\s*(.+)$/iu',
                $line,
                $parts
            )) {
                $fallback = true;

                continue;
            }

            $type = strtoupper($parts[1]);
            $content = trim($parts[2]);

            preg_match_all(
                '/\[(\d+)\]/',
                $content,
                $lineMatches
            );

            $lineNumbers = array_values(array_unique(
                array_map(
                    'intval',
                    $lineMatches[1] ?? []
                )
            ));

            if (
                empty($lineNumbers)
                || array_diff(
                    $lineNumbers,
                    array_keys($validSources)
                )
            ) {
                $fallback = true;

                continue;
            }

            $lineDocuments = [];

            foreach ($lineNumbers as $number) {
                $lineDocuments[] = (int)
                    $validSources[$number]['document_id'];
            }

            $lineDocuments = array_values(
                array_unique($lineDocuments)
            );

            if (
                $type !== 'MISSING'
                && count($lineDocuments) < 2
            ) {
                $fallback = true;

                continue;
            }

            if (array_diff($lineDocuments, $scope)) {
                $fallback = true;

                continue;
            }

            $group = match ($type) {
                'DIFFERENCE' => 'differences',
                'SIMILARITY' => 'similarities',
                'MISSING' => 'missing',
            };

            $groups[$group][] = $content;
        }

        $pointCount = count($groups['differences'])
            + count($groups['similarities'])
            + count($groups['missing']);

        $structured = ! $fallback
            && $pointCount > 0
            && empty($invalidCitations)
            && empty($outsideDocumentIds);

        return [
            'structured' => $structured,

            'groups' => $structured
                ? $groups
                : [
                    'differences' => [],
                    'similarities' => [],
                    'missing' => [],
                ],

            'selected_documents' => count($scope),

            'cited_documents' => count(array_intersect(
                $scope,
                $citedDocumentIds
            )),

            'missing_document_ids' => $missingDocumentIds,

            'invalid_citations' => $invalidCitations,

            'points_count' => $structured
                ? $pointCount
                : 0,

            'coverage_complete' => ! empty($scope)
                && empty($missingDocumentIds)
                && empty($invalidCitations)
                && empty($outsideDocumentIds),
        ];
    }
}
