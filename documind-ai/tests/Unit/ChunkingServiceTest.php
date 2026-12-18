<?php

namespace Tests\Unit;

use App\Services\ChunkingService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ChunkingServiceTest extends TestCase
{
    public function test_short_text_creates_one_chunk(): void
    {
        $service = new ChunkingService;

        $chunks = $service->chunk([
            [
                'page_number' => 1,
                'content' => 'Employee annual leave policy',
            ],
        ]);

        $this->assertCount(1, $chunks);

        $this->assertSame(
            4,
            $chunks[0]['word_count']
        );
    }

    public function test_chunks_have_overlap(): void
    {
        $service = new ChunkingService;

        $chunks = $service->chunk(
            [
                [
                    'page_number' => 1,
                    'content' => 'one two three four five six seven eight',
                ],
            ],
            4,
            1
        );

        $this->assertCount(3, $chunks);

        $this->assertSame(
            'one two three four',
            $chunks[0]['content']
        );

        $this->assertSame(
            'four five six seven',
            $chunks[1]['content']
        );

        $this->assertSame(
            'seven eight',
            $chunks[2]['content']
        );
    }

    public function test_page_numbers_are_preserved(): void
    {
        $service = new ChunkingService;

        $chunks = $service->chunk([
            [
                'page_number' => 1,
                'content' => 'First page content',
            ],
            [
                'page_number' => 2,
                'content' => 'Second page content',
            ],
        ]);

        $this->assertSame(
            1,
            $chunks[0]['page_number']
        );

        $this->assertSame(
            2,
            $chunks[1]['page_number']
        );
    }

    public function test_empty_pages_are_ignored(): void
    {
        $service = new ChunkingService;

        $chunks = $service->chunk([
            [
                'page_number' => 1,
                'content' => '   ',
            ],
        ]);

        $this->assertEmpty($chunks);
    }

    public function test_invalid_overlap_is_rejected(): void
    {
        $this->expectException(
            InvalidArgumentException::class
        );

        (new ChunkingService)->chunk(
            [],
            100,
            100
        );
    }

    private function page(int $number, int $words): array
    {
        return [
            'page_number' => $number,
            'content' => implode(' ', array_map(fn (int $i) => "p{$number}w{$i}", range(1, $words))),
        ];
    }

    public function test_tail_merging_is_off_by_default(): void
    {
        $service = new ChunkingService;
        $pages = [$this->page(1, 160)];

        $this->assertSame(
            $service->chunk($pages, 80, 15),
            $service->chunk($pages, 80, 15, 0)
        );
        $this->assertCount(3, $service->chunk($pages, 80, 15));
    }

    public function test_a_short_page_ending_is_folded_into_the_previous_chunk(): void
    {
        $service = new ChunkingService;

        // 160 words: 0-80, 65-145 and a last chunk with only 15 new words.
        $chunks = $service->chunk([$this->page(1, 160)], 80, 15, 40);

        $this->assertCount(2, $chunks);
        $this->assertSame(80, $chunks[0]['word_count']);
        $this->assertSame(95, $chunks[1]['word_count']);
        $this->assertStringEndsWith('p1w160', $chunks[1]['content']);
        $this->assertSame(hash('sha256', $chunks[1]['content']), $chunks[1]['content_hash']);
        $this->assertSame([0, 1], array_column($chunks, 'chunk_index'));
    }

    public function test_chunks_never_cross_pages_so_citations_stay_exact(): void
    {
        $service = new ChunkingService;
        $pages = [$this->page(1, 160), $this->page(2, 30), $this->page(3, 400)];

        foreach ([[80, 15, 0], [150, 25, 50], [250, 40, 70]] as [$size, $overlap, $tail]) {
            $chunks = $service->chunk($pages, $size, $overlap, $tail);
            $byPage = array_column($pages, 'content', 'page_number');

            $this->assertSame(range(0, count($chunks) - 1), array_column($chunks, 'chunk_index'));

            foreach ($chunks as $chunk) {
                $this->assertStringContainsString($chunk['content'], $byPage[$chunk['page_number']]);
                $this->assertSame(count(explode(' ', $chunk['content'])), $chunk['word_count']);
            }

            // The first and last word of every page are covered.
            foreach ($pages as $page) {
                $own = array_values(array_filter($chunks, fn ($c) => $c['page_number'] === $page['page_number']));
                $words = explode(' ', $page['content']);

                $this->assertStringStartsWith($words[0], $own[0]['content']);
                $this->assertStringEndsWith(end($words), end($own)['content']);
            }
        }
    }

    public function test_chunking_is_deterministic_so_a_stored_profile_resumes_identically(): void
    {
        $service = new ChunkingService;
        $pages = [$this->page(1, 333), $this->page(2, 91)];

        $this->assertSame(
            $service->chunk($pages, 150, 25, 50),
            $service->chunk($pages, 150, 25, 50)
        );
    }

    public function test_invalid_tail_length_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new ChunkingService)->chunk([$this->page(1, 10)], 80, 15, -1);
    }
}
