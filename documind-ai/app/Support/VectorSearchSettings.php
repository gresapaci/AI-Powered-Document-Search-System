<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class VectorSearchSettings
{
    public function apply(
        string $mode = 'hnsw'
    ): void {

        if (DB::getDriverName() !== 'pgsql') {

            throw new RuntimeException(
                'Vector search requires PostgreSQL.'
            );
        }

        if (DB::transactionLevel() < 1) {

            throw new RuntimeException(
                'Vector settings require an active transaction.'
            );
        }

        if ($mode === 'exact') {

            DB::statement(
                'SET LOCAL enable_indexscan = off'
            );

            DB::statement(
                'SET LOCAL enable_indexonlyscan = off'
            );

            DB::statement(
                'SET LOCAL enable_bitmapscan = off'
            );

            return;
        }

        $efSearch = max(
            1,
            min(
                1000,
                (int) config(
                    'retrieval.hnsw.ef_search',
                    100
                )
            )
        );

        DB::selectOne(
            "SELECT set_config(
                'hnsw.ef_search',
                ?,
                true
            )",
            [(string) $efSearch]
        );

        $version = DB::selectOne(
            "SELECT extversion
             FROM pg_extension
             WHERE extname = 'vector'"
        );

        if (
            $version
            && version_compare(
                $version->extversion,
                '0.8.0',
                '>='
            )
        ) {

            $iterativeScan = config(
                'retrieval.hnsw.iterative_scan',
                'strict_order'
            );

            if (! in_array(
                $iterativeScan,
                ['off', 'strict_order'],
                true
            )) {

                $iterativeScan = 'strict_order';
            }

            $maxScanTuples = max(
                1,
                (int) config(
                    'retrieval.hnsw.max_scan_tuples',
                    20000
                )
            );

            DB::selectOne(
                "SELECT set_config(
                    'hnsw.iterative_scan',
                    ?,
                    true
                )",
                [$iterativeScan]
            );

            DB::selectOne(
                "SELECT set_config(
                    'hnsw.max_scan_tuples',
                    ?,
                    true
                )",
                [(string) $maxScanTuples]
            );
        }
    }
}
