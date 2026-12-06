<?php

namespace Tests\Feature;

use App\Support\VectorSearchSettings;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VectorSearchIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'pgsql') {

            $this->markTestSkipped(
                'Requires PostgreSQL and pgvector.'
            );
        }

        $this->assertSame(
            'documind_test',
            DB::connection()->getDatabaseName(),
            'Integration tests require documind_test.'
        );
    }

    public function test_pgvector_extension_exists(): void
    {
        $extension = DB::selectOne(
            "SELECT extversion
             FROM pg_extension
             WHERE extname = 'vector'"
        );

        $this->assertNotNull($extension);
    }

    public function test_cosine_distance_works(): void
    {
        $result = DB::selectOne(
            "SELECT
                '[1,0,0]'::vector
                <=>
                '[1,0,0]'::vector
                AS distance"
        );

        $this->assertEqualsWithDelta(
            0.0,
            (float) $result->distance,
            0.000001
        );
    }

    public function test_hnsw_settings_are_applied(): void
    {
        config([
            'retrieval.hnsw.ef_search' => 100,
        ]);

        DB::transaction(function () {

            app(VectorSearchSettings::class)
                ->apply('hnsw');

            $result = DB::selectOne(
                "SELECT current_setting(
                    'hnsw.ef_search'
                ) AS value"
            );

            $this->assertSame(
                '100',
                (string) $result->value
            );
        });
    }

    public function test_exact_mode_disables_index_scan(): void
    {
        DB::transaction(function () {

            app(VectorSearchSettings::class)
                ->apply('exact');

            $result = DB::selectOne(
                'SHOW enable_indexscan'
            );

            $this->assertSame(
                'off',
                $result->enable_indexscan
            );
        });
    }

    public function test_cosine_hnsw_retrieval_with_filter(): void
    {
        DB::transaction(function () {

            DB::statement("
                CREATE TEMP TABLE vector_test_items (
                    id integer PRIMARY KEY,
                    organization_id integer NOT NULL,
                    embedding vector(3) NOT NULL
                ) ON COMMIT DROP
            ");

            DB::statement("
                INSERT INTO vector_test_items
                    (id, organization_id, embedding)
                VALUES
                    (1, 1, '[1,0,0]'),
                    (2, 1, '[0.9,0.1,0]'),
                    (3, 2, '[1,0,0]'),
                    (4, 1, '[0,1,0]')
            ");

            DB::statement("
                CREATE INDEX vector_test_hnsw
                ON vector_test_items
                USING hnsw (
                    embedding vector_cosine_ops
                )
            ");

            app(VectorSearchSettings::class)
                ->apply('hnsw');

            DB::statement(
                'SET LOCAL enable_seqscan = off'
            );

            $results = DB::select("
                SELECT id, organization_id
                FROM vector_test_items
                WHERE organization_id = 1
                ORDER BY embedding <=> '[1,0,0]'::vector
                LIMIT 2
            ");

            $this->assertCount(2, $results);

            $this->assertSame(
                [1, 2],
                array_map(
                    fn ($row) => (int) $row->id,
                    $results
                )
            );

            foreach ($results as $row) {

                $this->assertSame(
                    1,
                    (int) $row->organization_id
                );
            }
        });
    }
}
