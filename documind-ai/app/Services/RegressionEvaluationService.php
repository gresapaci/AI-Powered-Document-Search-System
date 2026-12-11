<?php

namespace App\Services;

use InvalidArgumentException;

class RegressionEvaluationService
{
    private const EPSILON = 0.000001;

    public function compare(
        array $baseline,
        array $current,
        array $rules
    ): array {

        if (empty($rules)) {

            throw new InvalidArgumentException(
                'Regression rules cannot be empty.'
            );
        }

        $metrics = [];

        $passed = 0;

        $failed = 0;

        $skipped = 0;

        foreach ($rules as $metric => $rule) {

            if (
                !array_key_exists($metric, $baseline)
                || !array_key_exists($metric, $current)
            ) {

                throw new InvalidArgumentException(
                    "Missing regression metric: {$metric}"
                );
            }

            $baselineValue = $baseline[$metric];

            $currentValue = $current[$metric];

            $nullable = $rule['nullable'] ?? false;

            if (
                $baselineValue === null
                || $currentValue === null
            ) {

                if (!$nullable) {

                    throw new InvalidArgumentException(
                        "Metric cannot be null: {$metric}"
                    );
                }

                // Both reports mark the metric as not applicable.

                if (
                    $baselineValue === null
                    && $currentValue === null
                ) {

                    $metrics[$metric] = [

                        'baseline' => null,

                        'current' => null,

                        'delta' => null,

                        'status' => 'SKIPPED',

                        'reason' => 'Not applicable.',
                    ];

                    $skipped++;

                    continue;
                }

                // A metric becoming unavailable is suspicious.

                $metrics[$metric] = [

                    'baseline' => $baselineValue,

                    'current' => $currentValue,

                    'delta' => null,

                    'status' => 'FAIL',

                    'reason' =>
                        'Metric availability changed.',
                ];

                $failed++;

                continue;
            }

            if (
                !is_numeric($baselineValue)
                || !is_numeric($currentValue)
            ) {

                throw new InvalidArgumentException(
                    "Invalid numeric metric: {$metric}"
                );
            }

            $baselineValue = (float) $baselineValue;

            $currentValue = (float) $currentValue;

            if (
                !is_finite($baselineValue)
                || !is_finite($currentValue)
            ) {

                throw new InvalidArgumentException(
                    "Non-finite metric: {$metric}"
                );
            }

            $direction = $rule['direction'] ?? 'higher';

            $tolerance = (float) (
                $rule['tolerance'] ?? 0
            );

            if (
                !in_array(
                    $direction,
                    ['higher', 'lower'],
                    true
                )
                || !is_finite($tolerance)
                || $tolerance < 0
            ) {

                throw new InvalidArgumentException(
                    "Invalid regression rule: {$metric}"
                );
            }

            $delta = $currentValue - $baselineValue;

            $regression = $direction === 'higher'

                ? max(0, -$delta)

                : max(0, $delta);

            $isPassed = $regression
                <= $tolerance + self::EPSILON;

            if (
                isset($rule['maximum'])
                && $currentValue > $rule['maximum']
            ) {

                $isPassed = false;
            }

            if (
                isset($rule['minimum'])
                && $currentValue < $rule['minimum']
            ) {

                $isPassed = false;
            }

            $metrics[$metric] = [

                'baseline' => $baselineValue,

                'current' => $currentValue,

                'delta' => round($delta, 6),

                'regression' => round($regression, 6),

                'tolerance' => $tolerance,

                'direction' => $direction,

                'status' =>
                    $isPassed ? 'PASS' : 'FAIL',
            ];

            if ($isPassed) {

                $passed++;

            } else {

                $failed++;
            }
        }

        return [

            'passed' =>
                $failed === 0 && $passed > 0,

            'metrics_count' => count($metrics),

            'passed_count' => $passed,

            'failed_count' => $failed,

            'skipped_count' => $skipped,

            'metrics' => $metrics,
        ];
    }

    public function validateCompatibility(
        array $baseline,
        array $current,
        string $type
    ): void {

        if (!in_array($type, ['retrieval', 'answers'], true)) {

            throw new InvalidArgumentException(
                'Invalid report type.'
            );
        }

        $requiredFields = [

            'organization_id',

            'dataset_hash',

            'top_k',

            'embedding_model',
        ];

        if ($type === 'retrieval') {

            $requiredFields[] = 'mode';

        } else {

            $requiredFields[] = 'chat_model';
        }

        foreach ($requiredFields as $field) {

            if (
                !isset($baseline[$field])
                || !isset($current[$field])
                || $baseline[$field] === ''
                || $current[$field] === ''
            ) {

                throw new InvalidArgumentException(
                    "Missing report metadata: {$field}"
                );
            }

            if (
                $baseline[$field] !== $current[$field]
            ) {

                throw new InvalidArgumentException(
                    "Incompatible reports: {$field} differs."
                );
            }
        }

        if (
            !isset($baseline['summary'])
            || !isset($current['summary'])
            || !is_array($baseline['summary'])
            || !is_array($current['summary'])
        ) {

            throw new InvalidArgumentException(
                'Report summary is missing.'
            );
        }

        $baselineCount =
            $baseline['summary']['questions_count'] ?? null;

        $currentCount =
            $current['summary']['questions_count'] ?? null;

        if (
            !is_int($baselineCount)
            || $baselineCount < 1
            || $baselineCount !== $currentCount
        ) {

            throw new InvalidArgumentException(
                'Question counts do not match.'
            );
        }

        if ($type === 'answers') {

            foreach ([$baseline, $current] as $report) {

                $summary = $report['summary'];

                if (
                    ($summary['completed_count'] ?? null)
                        !== $baselineCount

                    || ($summary['error_count'] ?? null)
                        !== 0
                ) {

                    throw new InvalidArgumentException(
                        'Answer report contains incomplete evaluations.'
                    );
                }
            }
        }
    }

    public function compareLatency(
        float $baseline,
        float $current,
        float $relativeTolerance = 0.25
    ): array {

        if (
            !is_finite($baseline)
            || !is_finite($current)
            || !is_finite($relativeTolerance)
            || $baseline <= 0
            || $current < 0
            || $relativeTolerance < 0
        ) {

            throw new InvalidArgumentException(
                'Invalid latency values.'
            );
        }

        $change = ($current - $baseline)
            / $baseline;

        return [

            'baseline_ms' => $baseline,

            'current_ms' => $current,

            'relative_change' => round($change, 6),

            'status' =>

                $change > $relativeTolerance
                    + self::EPSILON

                    ? 'WARNING'

                    : 'PASS',
        ];
    }
}
