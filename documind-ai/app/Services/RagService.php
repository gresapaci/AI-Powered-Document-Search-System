<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\User;
use App\Support\ProviderLabel;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class RagService
{
    public function __construct(
        private HybridSearchService $hybridSearch,
        private OllamaChatService $chatService
    ) {}

    public function ask(
        User $user,
        Organization $organization,
        string $question,
        int $topK = 5,
        array $filters = []
    ): array {

        Gate::forUser($user)
            ->authorize('search', $organization);

        $startTime = microtime(true);

        $retrievalStart = microtime(true);

        // 1. Retrieve relevant document chunks.

        $chunks = (new AdvancedRetrievalService($this->hybridSearch))->search(
            $user,
            $organization,
            $question,
            $topK,
            $filters
        );

        Gate::forUser($user)
            ->authorize('search', $organization);

        // 2. Filter suspicious document context.

        $detector = app(
            PromptInjectionDetectionService::class
        );

        $safeChunks = $detector->filterChunks(
            $chunks
        );

        $retrievalTime = (int) round(
            (microtime(true) - $retrievalStart)
            * 1000
        );

        // 3. Handle empty or rejected retrieval.

        if (empty($safeChunks)) {

            return [
                'answer' => empty($chunks)
                    ? RagAnswerValidator::NO_SOURCES
                    : RagAnswerValidator::ABSTENTION,

                'sources' => [],

                'model' => null,

                'metrics' => [
                    'retrieval_ms' => $retrievalTime,

                    'generation_ms' => 0,

                    'total_ms' => (int) round(
                        (microtime(true) - $startTime)
                        * 1000
                    ),

                    'input_tokens' => 0,

                    'output_tokens' => 0,
                ],
            ];
        }

        // 4. Number sources after security filtering.

        $sources = [];

        foreach ($safeChunks as $index => $chunk) {

            $sources[] = [
                ...$chunk,
                'source_number' => $index + 1,
            ];
        }

        // 5. Build shared secure RAG prompt.

        $messages = app(
            RagPromptBuilder::class
        )->build(
            $question,
            $sources
        );

        Gate::forUser($user)
            ->authorize('search', $organization);

        // 6. Generate answer.

        $generationStart = microtime(true);

        $result = $this->chatService->generate(
            $messages
        );

        $generationTime = (int) round(
            (microtime(true) - $generationStart)
            * 1000
        );

        Gate::forUser($user)
            ->authorize('search', $organization);

        // 7. Validate generated answer.

        $validator = app(RagAnswerValidator::class);

        $answer = $validator->validate(
            $result['answer'],
            $sources
        );

        // One bounded correction attempt; still validated, never trusted.

        if ($validator->isCitationFailure($answer)) {
            $fixed = app(RagCitationCorrector::class)->correct(
                $this->chatService,
                $messages,
                $result['answer'],
                $sources,
                $answer
            );

            if ($fixed !== null) {
                $answer = $fixed['answer'];
                $result['input_tokens'] = (int) ($result['input_tokens'] ?? 0)
                    + $fixed['input_tokens'];
                $result['output_tokens'] = (int) ($result['output_tokens'] ?? 0)
                    + $fixed['output_tokens'];
            }

            Log::info('rag.citation_correction', [
                'recovered' => ! $validator->isCitationFailure($answer),
            ]);
        }

        Gate::forUser($user)
            ->authorize('search', $organization);

        // 8. Return response and metrics.

        return [
            'answer' => $answer,

            'sources' => $sources,

            'model' => $result['model'] ?? null,

            'provider' => ProviderLabel::key(),

            'metrics' => [
                'retrieval_ms' => $retrievalTime,

                'generation_ms' => $generationTime,

                'total_ms' => (int) round(
                    (microtime(true) - $startTime)
                    * 1000
                ),

                'input_tokens' => (int) (
                    $result['input_tokens'] ?? 0
                ),

                'output_tokens' => (int) (
                    $result['output_tokens'] ?? 0
                ),
            ],
        ];
    }
}
