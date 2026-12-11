<?php

namespace App\Console\Commands;

use App\Services\RegressionEvaluationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class EvaluateRegression extends Command
{
    protected $signature = 'rag:regression

        {baseline : Baseline JSON report path}

        {current : Current JSON report path}

        {--type=retrieval : retrieval or answers}';

    protected $description =
        'Compare RAG evaluation reports and detect regressions';

    public function handle(
        RegressionEvaluationService $service
    ): int {

        $type = (string) $this->option('type');

        if (!in_array($type, ['retrieval', 'answers'], true)) {

            $this->error(
                'Type must be retrieval or answers.'
            );

            return self::FAILURE;
        }

        try {

            $baselinePath = base_path(
                $this->argument('baseline')
            );

            $currentPath = base_path(
                $this->argument('current')
            );

            $baseline = $this->loadReport(
                $baselinePath
            );

            $current = $this->loadReport(
                $currentPath
            );

            $service->validateCompatibility(

                $baseline,

                $current,

                $type
            );

            $rules = config(
                "regression.{$type}",
                []
            );

            $result = $service->compare(

                $baseline['summary'],

                $current['summary'],

                $rules
            );

            $latency = [];

            if ($type === 'retrieval') {

                foreach (
                    [
                        'average_latency_ms',
                        'p95_latency_ms',
                        'avg_latency_ms',
                    ] as $metric
                ) {

                    $old = $baseline['summary'][$metric]
                        ?? null;

                    $new = $current['summary'][$metric]
                        ?? null;

                    if (
                        is_numeric($old)
                        && is_numeric($new)
                        && $old > 0
                    ) {

                        $latency[$metric] =
                            $service->compareLatency(

                                (float) $old,

                                (float) $new,

                                (float) config(
                                    'regression.latency.relative_tolerance',
                                    0.25
                                )
                            );
                    }
                }
            }

            $this->info(
                'DocuMind AI - Regression Evaluation'
            );

            $this->line('Type: ' . $type);

            $this->line(
                'Top K: ' . $baseline['top_k']
            );

            $this->line(
                'Baseline: '
                . basename($baselinePath)
            );

            $this->line(
                'Current: '
                . basename($currentPath)
            );

            $this->newLine();

            $rows = [];

            foreach (
                $result['metrics']
                as $name => $metric
            ) {

                $isCount = in_array(

                    $name,

                    [
                        'error_count',
                        'citation_error_count',
                    ],

                    true
                );

                $rows[] = [

                    $name,

                    $this->formatValue(
                        $metric['baseline'],
                        $isCount
                    ),

                    $this->formatValue(
                        $metric['current'],
                        $isCount
                    ),

                    $this->formatDelta(
                        $metric['delta'],
                        $isCount
                    ),

                    $metric['status'],
                ];
            }

            $this->table(

                [
                    'Metric',
                    'Baseline',
                    'Current',
                    'Change',
                    'Status',
                ],

                $rows
            );

            if (!empty($latency)) {

                $this->newLine();

                $this->info(
                    'Latency Comparison'
                );

                $latencyRows = [];

                foreach (
                    $latency as $name => $metric
                ) {

                    $latencyRows[] = [

                        $name,

                        number_format(
                            $metric['baseline_ms'],
                            2
                        ) . ' ms',

                        number_format(
                            $metric['current_ms'],
                            2
                        ) . ' ms',

                        sprintf(
                            '%+.2f%%',
                            $metric['relative_change']
                                * 100
                        ),

                        $metric['status'],
                    ];
                }

                $this->table(

                    [
                        'Metric',
                        'Baseline',
                        'Current',
                        'Change',
                        'Status',
                    ],

                    $latencyRows
                );

                $this->warn(
                    'Latency warnings do not fail the quality gate.'
                );
            }

            $this->newLine();

            $this->line(
                'Passed metrics: '
                . $result['passed_count']
            );

            $this->line(
                'Failed metrics: '
                . $result['failed_count']
            );

            $this->line(
                'Skipped metrics: '
                . $result['skipped_count']
            );

            $report = [

                'created_at' =>
                    now()->toIso8601String(),

                'type' => $type,

                'organization_id' =>
                    $baseline['organization_id'],

                'dataset_hash' =>
                    $baseline['dataset_hash'],

                'top_k' =>
                    $baseline['top_k'],

                'baseline_report' =>
                    basename($baselinePath),

                'baseline_report_hash' =>
                    hash_file(
                        'sha256',
                        $baselinePath
                    ),

                'current_report' =>
                    basename($currentPath),

                'current_report_hash' =>
                    hash_file(
                        'sha256',
                        $currentPath
                    ),

                'rules' => $rules,

                'result' => $result,

                'latency' => $latency,
            ];

            $filename =

                'evaluation/'

                . $baseline['organization_id']

                . '/regression/'

                . now()->format('Y-m-d_H-i-s-u')

                . '_'

                . $type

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

                throw new RuntimeException(
                    'Unable to save regression report.'
                );
            }

            $this->info(

                'Report saved: '

                . Storage::disk('local')->path(
                    $filename
                )
            );

            if (!$result['passed']) {

                $this->error(
                    'REGRESSION CHECK: FAILED'
                );

                return self::FAILURE;
            }

            $this->info(
                'REGRESSION CHECK: PASSED'
            );

            return self::SUCCESS;

        } catch (Throwable $exception) {

            $this->error(
                $exception->getMessage()
            );

            return self::FAILURE;
        }
    }

    private function loadReport(
        string $path
    ): array {

        if (!is_file($path)) {

            throw new RuntimeException(
                'Report not found: ' . $path
            );
        }

        $report = json_decode(

            file_get_contents($path),

            true,

            512,

            JSON_THROW_ON_ERROR
        );

        if (!is_array($report)) {

            throw new RuntimeException(
                'Invalid report format.'
            );
        }

        return $report;
    }

    private function formatValue(
        ?float $value,
        bool $isCount
    ): string {

        if ($value === null) {

            return 'N/A';
        }

        if ($isCount) {

            return (string) $value;
        }

        return number_format(
            $value * 100,
            2
        ) . '%';
    }

    private function formatDelta(
        ?float $value,
        bool $isCount
    ): string {

        if ($value === null) {

            return 'N/A';
        }

        if ($isCount) {

            return sprintf(
                '%+.0f',
                $value
            );
        }

        return sprintf(
            '%+.2f pp',
            $value * 100
        );
    }
}
