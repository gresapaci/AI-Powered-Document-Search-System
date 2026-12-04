<?php

namespace Tests\Unit;

use App\Services\ChunkingService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ChunkingServiceTest extends TestCase
{
    public function test_short_text_creates_one_chunk(): void
    {
        $service = new ChunkingService();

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
        $service = new ChunkingService();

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
        $service = new ChunkingService();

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
        $service = new ChunkingService();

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

        (new ChunkingService())->chunk(
            [],
            100,
            100
        );
    }
}
