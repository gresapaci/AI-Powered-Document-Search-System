<?php

namespace App\Services;

use InvalidArgumentException;

class ChunkingService
{
    public const STANDARD = [
        'name' => 'standard',
        'size' => 80,
        'overlap' => 15,
        'min_tail' => 0,
    ];

    /**
     * The chunking parameters to store for a document.
     *
     * Large documents may use bigger chunks (fewer embedding requests) when
     * adaptive chunking is enabled. Pages are never merged, so every chunk
     * keeps the page it is cited from. The choice is stored on the document
     * so that resuming later re-creates exactly the same chunks.
     */
    public function selectProfile(array $pages, bool $adaptive): array
    {
        if (! $adaptive) {
            return self::STANDARD;
        }

        $standard = self::STANDARD;
        $count = count($this->chunk($pages, $standard['size'], $standard['overlap']));

        if ($count <= (int) config('gemini.chunking.threshold_chunks')) {
            return $standard;
        }

        return [
            'name' => 'large',
            'size' => (int) config('gemini.chunking.large_size'),
            'overlap' => (int) config('gemini.chunking.large_overlap'),
            'min_tail' => (int) config('gemini.chunking.large_min_tail'),
        ];
    }

    /**
     * @param  int  $minTail  A page's last chunk with fewer new words than this is
     *                        folded into the previous chunk of the same page.
     */
    public function chunk(
        array $pages,
        int $chunkSize = 80,
        int $overlap = 15,
        int $minTail = 0
    ): array {

        if (
            $chunkSize <= 0 ||
            $overlap < 0 ||
            $overlap >= $chunkSize ||
            $minTail < 0
        ) {
            throw new InvalidArgumentException(
                'Invalid chunk size or overlap.'
            );
        }

        $chunks = [];

        $chunkIndex = 0;

        foreach ($pages as $page) {

            $text = trim($page['content'] ?? '');

            if ($text === '') {
                continue;
            }

            $words = preg_split(
                '/\s+/u',
                $text,
                -1,
                PREG_SPLIT_NO_EMPTY
            );

            if (! $words) {
                continue;
            }

            $totalWords = count($words);

            $offset = 0;
            $previousOffset = 0;

            while ($offset < $totalWords) {

                if (
                    $minTail > 0 &&
                    $offset > 0 &&
                    $totalWords - $offset < $minTail
                ) {
                    $merged = implode(
                        ' ',
                        array_slice($words, $previousOffset)
                    );
                    $last = array_key_last($chunks);

                    $chunks[$last]['content'] = $merged;
                    $chunks[$last]['word_count'] =
                        $totalWords - $previousOffset;
                    $chunks[$last]['content_hash'] =
                        hash('sha256', $merged);

                    break;
                }

                $chunkWords = array_slice(
                    $words,
                    $offset,
                    $chunkSize
                );

                $content = implode(' ', $chunkWords);

                $chunks[] = [
                    'chunk_index' => $chunkIndex++,

                    'page_number' => $page['page_number'],

                    'content' => $content,

                    'word_count' => count($chunkWords),

                    'content_hash' => hash('sha256', $content),
                ];

                if (
                    $offset + $chunkSize
                    >= $totalWords
                ) {
                    break;
                }

                $previousOffset = $offset;

                $offset += $chunkSize - $overlap;
            }
        }

        return $chunks;
    }
}
