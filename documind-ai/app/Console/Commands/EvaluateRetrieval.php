<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Models\User;
use App\Services\VectorSearchService;
use App\Services\HybridSearchService;
use App\Services\RetrievalMetricsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Throwable;

class EvaluateRetrieval extends Command
{
    protected $signature = 'rag:evaluate

        {organization : Organization ID}

        {user : User ID}

        {--dataset=evaluation/dataset.json}

        {--mode=hybrid : semantic or hybrid}

        {--top=5 : Number of results}';

    protected $description =
        'Evaluate document retrieval quality and latency';

    public function handle(
        VectorSearchService $vectorSearch,
        HybridSearchService $hybridSearch,
        RetrievalMetricsService $metricsService
    ): int {

        $organization = Organization::findOrFail(
            $this->argument('organization')
        );

        $user = User::findOrFail(
            $this->argument('user')
        );

        Gate::forUser($user)
            ->authorize('search', $organization);

        $mode = $this->option('mode');

        if (!in_array(
            $mode,
            ['semantic', 'hybrid'],
            true
        )) {

            $this->error('Invalid retrieval mode.');

            return self::FAILURE;
        }

        $topK = max(
            1,
            min(20, (int) $this->option('top'))
        );

        $path = base_path(
            $this->option('dataset')
        );

        if (!is_file($path)) {

            $this->error(
                'Evaluation dataset not found.'
            );

            return self::FAILURE;
        }

        try {

            $dataset = json_decode(
                file_get_contents($path),
                true,
                512,
                JSON_THROW_ON_ERROR
            );

        } catch (Throwable $exception) {

            $this->error(
                'Invalid dataset JSON.'
            );

            return self::FAILURE;
        }

        $validator = Validator::make(
            ['cases' => $dataset],
            [
                'cases' => [
                    'required',
                    'array',
                    'min:1',
                ],

                'cases.*.id' => [
                    'required',
                    'string',
                    'distinct',
                ],

                'cases.*.question' => [
                    'required',
                    'string',
                    'max:500',
                ],

                'cases.*.category' => [
                    'sometimes',
                    'string',
                ],

                'cases.*.expected_answer' => [
                    'sometimes',
                    'string',
                ],

                'cases.*.relevant_sources' => [
                    'required',
                    'array',
                    'min:1',
                ],

                'cases.*.relevant_sources.*.document_id' => [
                    'required',
                    'integer',
                    'min:1',
                ],

                'cases.*.relevant_sources.*.page_number' => [
                    'required',
                    'integer',
                    'min:1',
                ],

                'cases.*.filters' => [
                    'sometimes',
                    'array:date_from,date_to,author,document_id',
                ],

                'cases.*.filters.date_from' => [
                    'nullable',
                    'date_format:Y-m-d',
                ],

                'cases.*.filters.date_to' => [
                    'nullable',
                    'date_format:Y-m-d',
                ],

                'cases.*.filters.author' => [
                    'nullable',
                    'string',
                    'max:255',
                ],

                'cases.*.filters.document_id' => [
                    'nullable',
                    'integer',
                    'min:1',
                ],
            ]
        );

        if ($validator->fails()) {

            foreach (
                $validator->errors()->all()
                as $error
            ) {

                $this->error($error);
            }

            return self::FAILURE;
        }

        // Verify dataset sources belong to
        // the selected organization.

        $documents = $organization->documents()

            ->where('status', 'ready')

            ->where('embedding_status', 'ready')

            ->get([
                'id',
                'page_count',
                'document_date',
                'author',
            ])

            ->keyBy('id');

        foreach ($dataset as $case) {

            $filters = $case['filters'] ?? [];

            if (
                !empty($filters['date_from'])
                && !empty($filters['date_to'])
                && $filters['date_from'] > $filters['date_to']
            ) {

                $this->error(
                    "Invalid date range in {$case['id']}."
                );

                return self::FAILURE;
            }

            if (
                !empty($filters['document_id'])
                && !$documents->has($filters['document_id'])
            ) {

                $this->error(
                    "Invalid document filter in {$case['id']}."
                );

                return self::FAILURE;
            }

            foreach (
                $case['relevant_sources']
                as $source
            ) {

                $document = $documents->get(
                    $source['document_id']
                );

                if (
                    !$document
                    || $source['page_number']
                        > $document->page_count
                ) {

                    $this->error(
                        "Invalid expected source in {$case['id']}."
                    );

                    return self::FAILURE;
                }

                if (
                    !empty($filters['document_id'])
                    && $document->id != $filters['document_id']
                ) {

                    $this->error(
                        "Expected source conflicts with document filter in {$case['id']}."
                    );

                    return self::FAILURE;
                }

                $date = $document->document_date
                    ? $document->document_date->format('Y-m-d')
                    : null;

                if (
                    (
                        !empty($filters['date_from'])
                        && (
                            !$date
                            || $date < $filters['date_from']
                        )
                    )
                    ||
                    (
                        !empty($filters['date_to'])
                        && (
                            !$date
                            || $date > $filters['date_to']
                        )
                    )
                ) {

                    $this->error(
                        "Expected source conflicts with date filters in {$case['id']}."
                    );

                    return self::FAILURE;
                }

                if (
                    !empty($filters['author'])
                    && mb_strtolower($document->author ?? '')
                        !== mb_strtolower(trim($filters['author']))
                ) {

                    $this->error(
                        "Expected source conflicts with author filter in {$case['id']}."
                    );

                    return self::FAILURE;
                }
            }
        }

        $service = $mode === 'semantic'
            ? $vectorSearch
            : $hybridSearch;

        $this->info(
            'DocuMind AI - Retrieval Evaluation'
        );

        $this->line(
            'Organization: ' . $organization->name
        );

        $this->line('Mode: ' . $mode);

        $this->line('Top K: ' . $topK);

        $this->line(
            'Questions: ' . count($dataset)
        );

        $this->newLine();

        $evaluations = [];

        $rows = [];

        $details = [];

        foreach ($dataset as $case) {

            $this->line(
                'Evaluating: ' . $case['id']
            );

            $startedAt = hrtime(true);

            try {

                $results = $service->search(
                    $user,
                    $organization,
                    $case['question'],
                    $topK,
                    $case['filters'] ?? []
                );

            } catch (Throwable $exception) {

                report($exception);

                $this->error(
                    "Retrieval failed for {$case['id']}."
                );

                return self::FAILURE;
            }

            $latencyMs = (
                hrtime(true) - $startedAt
            ) / 1_000_000;

            $evaluation = $metricsService->evaluate(
                $results,
                $case['relevant_sources'],
                $topK
            );

            $evaluation['latency_ms'] = round(
                $latencyMs,
                2
            );

            $evaluations[] = $evaluation;

            $details[] = [

                'id' => $case['id'],

                'question' => $case['question'],

                'category' =>
                    $case['category'] ?? 'general',

                'filters' =>
                    $case['filters'] ?? [],

                'expected_sources' =>
                    $case['relevant_sources'],

                'retrieved_sources' => array_map(
                    fn ($source) => [

                        'chunk_id' =>
                            $source['chunk_id'],

                        'document_id' =>
                            $source['document_id'],

                        'title' =>
                            $source['title'],

                        'page_number' =>
                            $source['page_number'],
                    ],
                    $results
                ),

                'metrics' => $evaluation,
            ];

            $rows[] = [

                $case['id'],

                $case['category'] ?? 'general',

                number_format(
                    $evaluation['precision'] * 100,
                    1
                ) . '%',

                number_format(
                    $evaluation['recall'] * 100,
                    1
                ) . '%',

                number_format(
                    $evaluation['reciprocal_rank'],
                    3
                ),

                number_format(
                    $evaluation['latency_ms'],
                    2
                ) . ' ms',
            ];
        }

        $summary = $metricsService->aggregate(
            $evaluations
        );

        $latencies = array_column(
            $evaluations,
            'latency_ms'
        );

        sort($latencies);

        $summary['average_latency_ms'] =
            array_sum($latencies)
            / count($latencies);

        $p95Index = max(
            0,
            (int) ceil(count($latencies) * 0.95) - 1
        );

        $summary['p95_latency_ms'] =
            $latencies[$p95Index];

        $this->newLine();

        $this->table(
            [
                'Question',
                'Category',
                'Precision',
                'Recall',
                'RR',
                'Latency',
            ],
            $rows
        );

        $this->newLine();

        $this->info(
            'Mean Precision: '
            . number_format(
                $summary['mean_precision'] * 100,
                2
            )
            . '%'
        );

        $this->info(
            'Mean Recall: '
            . number_format(
                $summary['mean_recall'] * 100,
                2
            )
            . '%'
        );

        $this->info(
            'MRR: '
            . number_format(
                $summary['mrr'],
                4
            )
        );

        $this->info(
            'Mean F1: '
            . number_format(
                $summary['mean_f1'] * 100,
                2
            )
            . '%'
        );

        $this->info(
            'Hit Rate: '
            . number_format(
                $summary['hit_rate'] * 100,
                2
            )
            . '%'
        );

        $this->info(
            'Average Latency: '
            . number_format(
                $summary['average_latency_ms'],
                2
            )
            . ' ms'
        );

        $this->info(
            'P95 Latency: '
            . number_format(
                $summary['p95_latency_ms'],
                2
            )
            . ' ms'
        );

        $report = [

            'created_at' => now()->toIso8601String(),

            'organization_id' => $organization->id,

            'mode' => $mode,

            'top_k' => $topK,

            'dataset_hash' => hash_file(
                'sha256',
                $path
            ),

            'embedding_model' => config(
                'services.ollama.embedding_model'
            ),

            'summary' => $summary,

            'details' => $details,
        ];

        $filename = 'evaluation/'

            . $organization->id . '/'

            . now()->format('Y-m-d_H-i-s-u')

            . '_' . $mode

            . '_top' . $topK

            . '.json';

        $saved = Storage::disk('local')->put(
            $filename,
            json_encode(
                $report,
                JSON_PRETTY_PRINT
                | JSON_UNESCAPED_UNICODE
                | JSON_THROW_ON_ERROR
            )
        );

        if (!$saved) {

            $this->error(
                'Unable to save evaluation report.'
            );

            return self::FAILURE;
        }

        $this->newLine();

        $this->info(
            'Report saved: '
            . Storage::disk('local')->path($filename)
        );

        return self::SUCCESS;
    }
}
