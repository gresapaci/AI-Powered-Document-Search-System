<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\User;
use App\Support\ProviderLabel;
use Generator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class StreamingRagService
{
    public function __construct(
        private HybridSearchService $hybridSearch,
        private OllamaChatService $chatService
    ) {}

    public function stream(
        User $user,
        Organization $organization,
        string $question,
        int $topK = 3,
        array $filters = [],
        array $options = []
    ): Generator {

        Gate::forUser($user)
            ->authorize('search', $organization);

        $startedAt = microtime(true);

        yield [
            'type' => 'status',
            'message' => 'Retrieving relevant documents...',
        ];

        // 1. Hybrid retrieval.

        $retrievalStartedAt = microtime(true);

        $chunks = (new AdvancedRetrievalService($this->hybridSearch))->search(
            $user,
            $organization,
            (string) ($options['retrieval_query'] ?? $question),
            $topK,
            $filters
        );

        Gate::forUser($user)
            ->authorize('search', $organization);

        if (connection_aborted()) {
            return;
        }

        // 2. Inspect and filter suspicious context.

        $detector = app(
            PromptInjectionDetectionService::class
        );

        $safeChunks = $detector->filterChunks(
            $chunks
        );

        $retrievalMs = (int) round(
            (microtime(true) - $retrievalStartedAt)
            * 1000
        );

        // 3. Handle empty or rejected context.

        if (empty($safeChunks)) {

            yield [
                'type' => 'done',

                'answer' => empty($chunks)
                    ? RagAnswerValidator::NO_SOURCES
                    : RagAnswerValidator::ABSTENTION,

                'sources' => [],

                'model' => null,

                'metrics' => [
                    'retrieval_ms' => $retrievalMs,

                    'generation_ms' => 0,

                    'total_ms' => (int) round(
                        (microtime(true) - $startedAt)
                        * 1000
                    ),

                    'ttft_ms' => null,

                    'input_tokens' => 0,

                    'output_tokens' => 0,
                ],
            ];

            return;
        }

        // 4. Number sources after security filtering.

        $sources = [];

        foreach ($safeChunks as $index => $chunk) {

            $sources[] = [
                ...$chunk,
                'source_number' => $index + 1,
            ];
        }

        Gate::forUser($user)
            ->authorize('search', $organization);

        yield [
            'type' => 'sources',
            'sources' => $sources,
        ];

        // 5. Build shared prompt.

        $messages = app(
            RagPromptBuilder::class
        )->build(
            $question,
            $sources,
            $options
        );

        Gate::forUser($user)
            ->authorize('search', $organization);

        if (connection_aborted()) {
            return;
        }

        yield [
            'type' => 'status',
            'message' => 'Generating your answer...',
        ];

        // 6. Streaming configuration.

        $bufferOutput = (bool) config(
            'rag_security.buffer_streaming_output',
            false
        );

        $generationStartedAt = microtime(true);

        $answer = '';

        $ttftMs = null;

        $inputTokens = 0;

        $outputTokens = 0;

        $completed = false;

        $model = config(
            'services.ollama.chat_model'
        );

        // 7. Consume Ollama response.

        foreach (
            $this->chatService->stream($messages) as $data
        ) {

            if (connection_aborted()) {
                return;
            }

            Gate::forUser($user)
                ->authorize('search', $organization);

            $token = $data['message']['content'] ?? '';

            if ($token !== '') {

                if ($ttftMs === null) {

                    $ttftMs = (int) round(
                        (microtime(true) - $startedAt)
                        * 1000
                    );
                }

                $answer .= $token;

                // In real-time mode, tokens are provisional.

                if (! $bufferOutput) {

                    yield [
                        'type' => 'token',

                        'content' => $token,
                    ];
                }
            }

            if (($data['done'] ?? false) === true) {

                $completed = true;

                $model = $data['model'] ?? $model;

                $inputTokens = (int) (
                    $data['prompt_eval_count'] ?? 0
                );

                $outputTokens = (int) (
                    $data['eval_count'] ?? 0
                );

                break;
            }
        }

        if (connection_aborted()) {
            return;
        }

        if (! $completed || trim($answer) === '') {

            throw new RuntimeException(
                'AI generation did not complete.'
            );
        }

        // 8. Validate complete generated answer.

        $validator = app(RagAnswerValidator::class);

        $draft = $answer;

        $answer = $validator->validate($draft, $sources);

        // One bounded correction attempt; still validated, never trusted.

        if ($validator->isCitationFailure($answer)) {

            yield [
                'type' => 'status',
                'message' => 'Verifying citations...',
            ];

            $fixed = app(RagCitationCorrector::class)->correct(
                $this->chatService,
                $messages,
                $draft,
                $sources,
                $answer
            );

            if ($fixed !== null) {
                $answer = $fixed['answer'];
                $inputTokens += $fixed['input_tokens'];
                $outputTokens += $fixed['output_tokens'];
            }

            Log::info('rag.citation_correction', [
                'recovered' => ! $validator->isCitationFailure($answer),
            ]);
        }

        // Comparison answers must be structured for the comparison view.

        if (
            ($options['mode'] ?? null) === 'compare'
            && ! $validator->isCitationFailure($answer)
            && ! $validator->isAbstention($answer)
            && ! app(DocumentComparisonService::class)
                ->analyze($answer, $sources, (array) ($options['scope'] ?? []))['structured']
        ) {
            $fixed = app(RagCitationCorrector::class)->restructureComparison(
                $this->chatService,
                $messages,
                $answer,
                $sources,
                (array) ($options['scope'] ?? [])
            );

            if ($fixed !== null) {
                $answer = $fixed['answer'];
                $inputTokens += $fixed['input_tokens'];
                $outputTokens += $fixed['output_tokens'];
            }
        }

        $generationMs = (int) round(
            (microtime(true) - $generationStartedAt)
            * 1000
        );

        Gate::forUser($user)
            ->authorize('search', $organization);

        if (connection_aborted()) {
            return;
        }

        // 9. Release only validated output in buffered mode.

        if ($bufferOutput) {

            yield [
                'type' => 'token',

                'content' => $answer,
            ];
        }

        // 10. Return final answer and performance metrics.

        yield [
            'type' => 'done',

            'answer' => $answer,

            'sources' => $sources,

            'model' => $model,

            'provider' => ProviderLabel::key(),

            'metrics' => [
                'retrieval_ms' => $retrievalMs,

                'generation_ms' => $generationMs,

                'total_ms' => (int) round(
                    (microtime(true) - $startedAt)
                    * 1000
                ),

                'ttft_ms' => $ttftMs,

                'input_tokens' => $inputTokens,

                'output_tokens' => $outputTokens,
            ],
        ];
    }
}
