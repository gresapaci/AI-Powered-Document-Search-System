<?php

namespace App\Services;

use RuntimeException;
use Smalot\PdfParser\Parser;

class PdfExtractionService
{
    public function extract(string $filePath): array
    {
        $parser = new Parser();

        $pdf = $parser->parseFile($filePath);

        $pages = [];
        $allText = [];

        foreach ($pdf->getPages() as $index => $page) {

            $text = trim($page->getText());

            $text = str_replace("\0", '', $text);

            $text = preg_replace(
                '/[ \t]+/u',
                ' ',
                $text
            ) ?? $text;

            $pages[] = [
                'page_number' => $index + 1,
                'content' => $text,
            ];

            $allText[] = $text;
        }

        $fullText = trim(
            implode("\n\n", $allText)
        );

        if ($fullText === '') {
            throw new RuntimeException(
                'No extractable text found in PDF.'
            );
        }

        $wordCount = preg_match_all(
            '/[\p{L}\p{N}]+/u',
            $fullText
        );

        return [
            'text' => $fullText,
            'pages' => $pages,
            'page_count' => count($pages),
            'word_count' => $wordCount ?: 0,
        ];
    }
}
