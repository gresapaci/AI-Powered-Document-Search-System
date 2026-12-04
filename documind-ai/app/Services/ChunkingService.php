<?php

namespace App\Services;

use InvalidArgumentException;

class ChunkingService
{
    public function chunk(
        array $pages,
        int $chunkSize = 400,
        int $overlap = 60
    ): array {

        if (
            $chunkSize <= 0 ||
            $overlap < 0 ||
            $overlap >= $chunkSize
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

            if (!$words) {
                continue;
            }

            $totalWords = count($words);

            $offset = 0;

            while ($offset < $totalWords) {

                $chunkWords = array_slice(
                    $words,
                    $offset,
                    $chunkSize
                );

                $content = implode(' ', $chunkWords);

                $chunks[] = [
                    'chunk_index' => $chunkIndex++,

                    'page_number' =>
                        $page['page_number'],

                    'content' => $content,

                    'word_count' =>
                        count($chunkWords),

                    'content_hash' =>
                        hash('sha256', $content),
                ];

                if (
                    $offset + $chunkSize
                    >= $totalWords
                ) {
                    break;
                }

                $offset += $chunkSize - $overlap;
            }
        }

        return $chunks;
    }
}
