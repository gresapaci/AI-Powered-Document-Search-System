<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Models\User;
use App\Services\AnswerEvaluationService;
use App\Services\StreamingRagService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Throwable;

class EvaluateAnswers extends Command
{
    protected $signature = 'rag:evaluate-answers

        {organization : Organization ID}

        {user : User ID}

        {--dataset=evaluation/dataset.json}

        {--top=3 : Number of retrieved sources}';

    protected $description =
        'Evaluate generated RAG answers and citations';

    public function handle(
        StreamingRagService $ragService,
        AnswerEvaluationService $evaluationService
    ): int {

        $organization = Organization::findOrFail(
            $this->argument('organization')
        );

        $user = User::findOrFail(
            $this->argument('user')
        );

        Gate::forUser($user)
            ->authorize('search', $organization);

        $topK = max(
            1,
            min(5, (int) $this->option('top'))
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

            $this->error('Invalid dataset JSON.');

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

                'cases.*.expected_answer' => [
                    'required',
                    'string',
                ],

                'cases.*.answerable' => [
                    'sometimes',
                    'boolean',
                ],

                'cases.*.relevant_sources' => [
                    'present',
                    'array',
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

                'cases.*.filters.document_id' => [
                    'nullable',
                    'integer',
                    'min:1',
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

        $documents = $organization->documents()

            ->where('status', 'ready')

            ->where('embedding_status', 'ready')

            ->get([
                'id',
                'page_count',
                'author',
                'document_date',
            ])

            ->keyBy('id');

        foreach ($dataset as $case) {

            $answerable = (bool) (
                $case['answerable'] ?? true
            );

            $filters = $case['filters'] ?? [];

            if (
                $answerable
                && empty($case['relevant_sources'])
            ) {

                $this->error(
                    "Missing expected sources in {$case['id']}."
                );

                return self::FAILURE;
            }

            if (
                !$answerable
                && !empty($case['relevant_sources'])
            ) {

                $this->error(
                    "Unexpected sources in {$case['id']}."
                );

                return self::FAILURE;
            }

            if (
                !empty($filters['document_id'])
                && !$documents->has(
                    $filters['document_id']
                )
            ) {

                $this->error(
                    "Invalid document filter in {$case['id']}."
                );

                return self::FAILURE;
            }

            if (
                !empty($filters['date_from'])
                && !empty($filters['date_to'])
                && $filters['date_from']
                    > $filters['date_to']
            ) {

                $this->error(
                    "Invalid date range in {$case['id']}."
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
                    && (int) $document->id
                        !== (int) $filters['document_id']
                ) {

                    $this->error(
                        "Source conflicts with document filter in {$case['id']}."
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
                        "Source conflicts with date filter in {$case['id']}."
                    );

                    return self::FAILURE;
                }

                if (
                    !empty($filters['author'])
                    && mb_strtolower($document->author ?? '')
                        !== mb_strtolower(trim($filters['author']))
                ) {

                    $this->error(
                        "Source conflicts with author filter in {$case['id']}."
                    );

                    return self::FAILURE;
                }
            }
        }

        $this->info(
            'DocuMind AI - Answer Evaluation'
        );

        $this->line(
            'Organization: ' . $organization->name
        );

        $this->line(
            'Questions: ' . count($dataset)
        );

        $this->line(
            'Top K: ' . $topK
        );

        $this->line(
            'Model: '
            . config('services.ollama.chat_model')
        );

        $this->newLine();

        $details = [];

        $rows = [];

        $scores = [];

        $errors = 0;

        foreach ($dataset as $case) {

            $this->line(
                'Evaluating: ' . $case['id']
            );

            try {

                $result = null;

                foreach (
                    $ragService->stream(
                        $user,
                        $organization,
                        $case['question'],
                        $topK,
                        $case['filters'] ?? []
                    ) as $event
                ) {

                    if ($event['type'] === 'done') {

                        $result = $event;
                    }
                }

                if ($result === null) {

                    throw new \RuntimeException(
                        'Generation did not complete.'
                    );
                }

                $answerable = (bool) (
                    $case['answerable'] ?? true
                );

                $evaluation =
                    $evaluationService->evaluate(
                        $result['answer'],
                        $case['expected_answer'],
                        $result['sources'] ?? [],
                        $case['relevant_sources'],
                        $answerable
                    );

                $scores[] = $evaluation;

                $details[] = [

                    'id' => $case['id'],

                    'question' => $case['question'],

                    'category' =>
                        $case['category'] ?? 'general',

                    'filters' =>
                        $case['filters'] ?? [],

                    'expected_answer' =>
                        $case['expected_answer'],

                    'generated_answer' =>
                        $result['answer'],

                    'expected_sources' =>
                        $case['relevant_sources'],

                    'retrieved_sources' =>
                        $result['sources'] ?? [],

                    'model' =>
                        $result['model'] ?? null,

                    'evaluation' =>
                        $evaluation,

                    'performance' =>
                        $result['metrics'] ?? [],

                    'manual_review' => [

                        'status' => 'pending',

                        'groundedness_score' => null,

                        'factual_accuracy_score' => null,

                        'notes' => null,
                    ],
                ];

                $rows[] = [

                    $case['id'],

                    $this->percentage(
                        $evaluation['citation_validity']
                    ),

                    $this->percentage(
                        $evaluation['citation_coverage']
                    ),

                    $this->percentage(
                        $evaluation['citation_relevance']
                    ),

                    $this->percentage(
                        $evaluation['answer_similarity']
                    ),

                    $evaluation['abstention_correct']
                        ? 'OK'
                        : 'Failed',

                    $evaluation['citation_error']
                        ? 'Invalid citations'
                        : 'Review',
                ];

            } catch (
                \Illuminate\Auth\Access\AuthorizationException
                $exception
            ) {

                throw $exception;

            } catch (Throwable $exception) {

                report($exception);

                $errors++;

                $details[] = [

                    'id' => $case['id'],

                    'question' => $case['question'],

                    'error' => 'Evaluation failed.',
                ];

                $this->error(
                    "Evaluation failed for {$case['id']}."
                );
            }
        }

        $completed = count($scores);

        $answerableScores = array_values(
            array_filter(
                $scores,
                fn ($score) =>
                    $score['answerable']
            )
        );

        $unanswerableScores = array_values(
            array_filter(
                $scores,
                fn ($score) =>
                    !$score['answerable']
            )
        );

        $summary = [

            'questions_count' =>
                count($dataset),

            'completed_count' =>
                $completed,

            'error_count' =>
                $errors,

            'mean_citation_validity' =>
                $this->average(
                    $answerableScores,
                    'citation_validity'
                ),

            'mean_citation_coverage' =>
                $this->average(
                    $answerableScores,
                    'citation_coverage'
                ),

            'mean_citation_relevance' =>
                $this->average(
                    $answerableScores,
                    'citation_relevance'
                ),

            'mean_expected_source_coverage' =>
                $this->average(
                    $answerableScores,
                    'expected_source_coverage'
                ),

            'mean_answer_similarity' =>
                $this->average(
                    $answerableScores,
                    'answer_similarity'
                ),

            'abstention_accuracy' =>
                $completed > 0

                    ? count(
                        array_filter(
                            $scores,
                            fn ($score) =>
                                $score['abstention_correct']
                        )
                    ) / $completed

                    : null,

            'unanswerable_accuracy' =>
                count($unanswerableScores) > 0

                    ? count(
                        array_filter(
                            $unanswerableScores,
                            fn ($score) =>
                                $score['abstention_correct']
                        )
                    ) / count($unanswerableScores)

                    : null,

            'answers_with_valid_citations' =>
                count($answerableScores) > 0

                    ? count(
                        array_filter(
                            $answerableScores,
                            fn ($score) =>
                                $score['citation_validity'] === 1.0
                                && !$score['citation_error']
                        )
                    ) / count($answerableScores)

                    : null,

            'citation_error_count' =>
                count(
                    array_filter(
                        $scores,
                        fn ($score) =>
                            $score['citation_error']
                    )
                ),

            'groundedness_score' => null,

            'factual_accuracy_score' => null,
        ];

        $this->newLine();

        $this->table(

            [
                'Question',
                'Validity',
                'Coverage',
                'Relevance',
                'Similarity',
                'Abstention',
                'Status',
            ],

            $rows
        );

        $this->newLine();

        $this->info(
            'Completed: '
            . $completed
            . '/'
            . count($dataset)
        );

        $this->info(
            'Mean Citation Validity: '
            . $this->percentage(
                $summary['mean_citation_validity']
            )
        );

        $this->info(
            'Mean Citation Coverage: '
            . $this->percentage(
                $summary['mean_citation_coverage']
            )
        );

        $this->info(
            'Mean Citation Relevance: '
            . $this->percentage(
                $summary['mean_citation_relevance']
            )
        );

        $this->info(
            'Mean Expected Source Coverage: '
            . $this->percentage(
                $summary['mean_expected_source_coverage']
            )
        );

        $this->info(
            'Mean Answer Similarity: '
            . $this->percentage(
                $summary['mean_answer_similarity']
            )
        );

        $this->info(
            'Answers With Valid Citations: '
            . $this->percentage(
                $summary['answers_with_valid_citations']
            )
        );

        $this->info(
            'Abstention Accuracy: '
            . $this->percentage(
                $summary['abstention_accuracy']
            )
        );

        $this->info(
            'Unanswerable Accuracy: '
            . $this->percentage(
                $summary['unanswerable_accuracy']
            )
        );

        $this->warn(
            'Groundedness requires manual verification.'
        );

        $report = [

            'created_at' =>
                now()->toIso8601String(),

            'organization_id' =>
                $organization->id,

            'dataset' =>
                $this->option('dataset'),

            'dataset_hash' =>
                hash_file('sha256', $path),

            'top_k' =>
                $topK,

            'chat_model' =>
                config('services.ollama.chat_model'),

            'embedding_model' =>
                config('services.ollama.embedding_model'),

            'summary' =>
                $summary,

            'details' =>
                $details,
        ];

        Gate::forUser($user)
            ->authorize('search', $organization);

        $filename = 'evaluation/'

            . $organization->id

            . '/answers/'

            . now()->format('Y-m-d_H-i-s-u')

            . '_'

            . pathinfo($path, PATHINFO_FILENAME)

            . '_top'

            . $topK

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

        $this->info(
            'Report saved: '
            . Storage::disk('local')->path($filename)
        );

        return $errors === 0

            ? self::SUCCESS

            : self::FAILURE;
    }

    private function average(
        array $scores,
        string $key
    ): ?float {

        $values = [];

        foreach ($scores as $score) {

            $value = $score[$key] ?? null;

            if ($value !== null) {

                $values[] = $value;
            }
        }

        return count($values) > 0

            ? array_sum($values)
                / count($values)

            : null;
    }

    private function percentage(
        ?float $value
    ): string {

        return $value === null

            ? 'N/A'

            : number_format(
                $value * 100,
                2
            ) . '%';
    }
}
