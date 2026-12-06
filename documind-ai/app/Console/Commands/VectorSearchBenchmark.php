<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Models\User;
use App\Services\EmbeddingService;
use App\Services\VectorSearchService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Gate;

class VectorSearchBenchmark extends Command
{
    protected $signature = 'vector:benchmark

        {organization : Organization ID}

        {user : User ID}

        {query : Search query}

        {--top=5 : Number of results}

        {--runs=5 : Number of benchmark runs}

        {--ef-search=100 : HNSW search candidates}';

    protected $description =
        'Compare approximate and exact vector retrieval';

    public function handle(
        EmbeddingService $embeddingService,
        VectorSearchService $vectorSearch
    ): int {

        $organization = Organization::findOrFail(
            $this->argument('organization')
        );

        $user = User::findOrFail(
            $this->argument('user')
        );

        Gate::forUser($user)
            ->authorize('search', $organization);

        $query = trim(
            $this->argument('query')
        );

        if ($query === '') {

            $this->error('Query cannot be empty.');

            return self::FAILURE;
        }

        $topK = max(
            1,
            min(20, (int) $this->option('top'))
        );

        $runs = max(
            1,
            min(20, (int) $this->option('runs'))
        );

        $efSearch = max(
            1,
            min(
                1000,
                (int) $this->option('ef-search')
            )
        );

        config([
            'retrieval.hnsw.ef_search' => $efSearch,
        ]);

        $this->info('DocuMind AI – Vector Benchmark');

        $this->line(
            'Organization: ' . $organization->name
        );

        $this->line('Top K: ' . $topK);

        $this->line('Runs: ' . $runs);

        $this->line('ef_search: ' . $efSearch);

        $this->newLine();

        // Generate one embedding for both methods.

        $embedding = $embeddingService
            ->generateQuery($query);

        // Warm up both search methods.

        foreach (['hnsw', 'exact'] as $mode) {

            $vectorSearch->searchByEmbedding(
                $user,
                $organization,
                $embedding,
                $topK,
                [],
                $mode,
                false
            );
        }

        $hnswTimes = [];
        $exactTimes = [];
        $recalls = [];
        $rows = [];

        for ($i = 1; $i <= $runs; $i++) {

            // Alternate order to reduce cache bias.

            $modes = $i % 2 === 0
                ? ['exact', 'hnsw']
                : ['hnsw', 'exact'];

            $results = [];
            $times = [];

            foreach ($modes as $mode) {

                $startedAt = hrtime(true);

                $results[$mode] =
                    $vectorSearch->searchByEmbedding(
                        $user,
                        $organization,
                        $embedding,
                        $topK,
                        [],
                        $mode,
                        false
                    );

                $times[$mode] =
                    (hrtime(true) - $startedAt)
                    / 1_000_000;
            }

            $hnswIds = array_column(
                $results['hnsw'],
                'chunk_id'
            );

            $exactIds = array_column(
                $results['exact'],
                'chunk_id'
            );

            $matches = count(
                array_intersect(
                    $hnswIds,
                    $exactIds
                )
            );

            $recall = count($exactIds) > 0
                ? $matches / count($exactIds)
                : null;

            $hnswTimes[] = $times['hnsw'];

            $exactTimes[] = $times['exact'];

            if ($recall !== null) {
                $recalls[] = $recall;
            }

            $rows[] = [

                $i,

                number_format(
                    $times['hnsw'],
                    2
                ) . ' ms',

                number_format(
                    $times['exact'],
                    2
                ) . ' ms',

                count($hnswIds),

                count($exactIds),

                $recall !== null
                    ? number_format(
                        $recall * 100,
                        1
                    ) . '%'
                    : 'N/A',
            ];
        }

        $this->table(

            [
                'Run',
                'HNSW',
                'Exact',
                'HNSW Results',
                'Exact Results',
                'Recall',
            ],

            $rows
        );

        $this->newLine();

        $this->info(
            'Average HNSW: '
            . number_format(
                array_sum($hnswTimes) / $runs,
                2
            )
            . ' ms'
        );

        $this->info(
            'Average Exact: '
            . number_format(
                array_sum($exactTimes) / $runs,
                2
            )
            . ' ms'
        );

        if (!empty($recalls)) {

            $this->info(
                'Average Recall: '
                . number_format(
                    array_sum($recalls)
                    / count($recalls)
                    * 100,
                    2
                )
                . '%'
            );

        } else {

            $this->warn(
                'Recall unavailable: no reference results.'
            );
        }

        $this->warn(
            'Check EXPLAIN to confirm actual HNSW index usage.'
        );

        return self::SUCCESS;
    }
}
