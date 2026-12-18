<?php

namespace Tests\Feature;

use App\Exceptions\GeminiChatException;
use App\Jobs\ProcessSummaryBatch;
use App\Models\Organization;
use App\Models\User;
use App\Services\AdvancedAiService;
use App\Services\DocumentComparisonService;
use App\Services\GeminiService;
use App\Services\HybridSearchService;
use App\Services\OllamaChatService;
use App\Services\RagAnswerValidator;
use App\Services\RagPromptBuilder;
use App\Services\RagService;
use App\Services\StreamingRagService;
use App\Support\ChatModelChoice;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class ProductionReleaseFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'gemini.api_key' => 'test-key',
            'gemini.provider' => 'gemini',
            'gemini.chat_retries' => 2,
            'gemini.chat_retry_base_ms' => 0,
        ]);
    }

    // ---------------------------------------------------------------
    // 1. Gemini streaming
    // ---------------------------------------------------------------

    private function sse(array ...$events): string
    {
        return implode('', array_map(
            fn (array $event) => 'data: '.json_encode($event)."\n\n",
            $events
        ));
    }

    private function text(string $text, ?string $finish = null): array
    {
        return ['candidates' => [[
            'content' => ['parts' => [['text' => $text]]],
            ...($finish ? ['finishReason' => $finish] : []),
        ]], 'usageMetadata' => ['promptTokenCount' => 5, 'candidatesTokenCount' => 3]];
    }

    private function streamText(): string
    {
        $out = '';

        foreach (app(GeminiService::class)->stream([
            ['role' => 'system', 'content' => 'SECRET-SYSTEM'],
            ['role' => 'user', 'content' => 'SECRET-PROMPT'],
        ]) as $event) {
            $out .= $event['message']['content'] ?? '';
        }

        return $out;
    }

    public function test_a_transient_stream_error_is_retried_without_duplicate_text(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push($this->sse(['error' => ['code' => 503, 'status' => 'UNAVAILABLE']]))
            ->push($this->sse($this->text('Hello [1]', 'STOP')))]);

        $this->assertSame('Hello [1]', $this->streamText());
        Http::assertSentCount(2);
    }

    public function test_an_error_after_output_started_is_not_retried(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push($this->sse(
                $this->text('Partial '),
                ['error' => ['code' => 503, 'status' => 'UNAVAILABLE']]
            ))
            ->push($this->sse($this->text('Never used', 'STOP')))]);

        $received = '';

        try {
            foreach (app(GeminiService::class)->stream([['role' => 'user', 'content' => 'q']]) as $event) {
                $received .= $event['message']['content'] ?? '';
            }
            $this->fail('The stream should fail.');
        } catch (GeminiChatException $e) {
            $this->assertSame(GeminiChatException::OVERLOADED, $e->kind);
        }

        $this->assertSame('Partial ', $received);
        Http::assertSentCount(1);
    }

    public function test_retries_are_bounded(): void
    {
        $failure = $this->sse(['error' => ['code' => 500, 'status' => 'INTERNAL']]);
        Http::fake(['*' => Http::sequence()->push($failure)->push($failure)
            ->push($failure)->push($failure)]);

        try {
            $this->streamText();
            $this->fail('Expected a failure.');
        } catch (GeminiChatException $e) {
            $this->assertSame(GeminiChatException::OVERLOADED, $e->kind);
        }

        Http::assertSentCount(3);
    }

    public function test_non_retryable_failures_make_one_request_and_a_safe_message(): void
    {
        Http::fake(['*' => Http::response(
            ['error' => ['code' => 400, 'status' => 'INVALID_ARGUMENT',
                'message' => 'Echo of SECRET-PROMPT and test-key']],
            400
        )]);
        Log::spy();

        try {
            $this->streamText();
            $this->fail('Expected a failure.');
        } catch (GeminiChatException $e) {
            $this->assertSame(GeminiChatException::BAD_REQUEST, $e->kind);
            $this->assertStringNotContainsString('SECRET', $e->getUserMessage());
            $this->assertStringNotContainsString('test-key', $e->getUserMessage());
        }

        Http::assertSentCount(1);
        Log::shouldHaveReceived('warning')->once()->withArgs(
            fn (string $message, array $context) => $message === 'gemini.chat_failed'
                && ! str_contains(json_encode($context), 'SECRET')
                && ! str_contains(json_encode($context), 'test-key')
                && $context['error']['provider_status'] === 'INVALID_ARGUMENT'
        );
    }

    public function test_a_long_rate_limit_is_not_retried_and_is_explained(): void
    {
        Http::fake(['*' => Http::response('{}', 429, ['Retry-After' => '60'])]);

        try {
            $this->streamText();
            $this->fail('Expected a failure.');
        } catch (GeminiChatException $e) {
            $this->assertSame(GeminiChatException::RATE_LIMIT, $e->kind);
            $this->assertStringContainsString('too many requests', $e->getUserMessage());
        }

        Http::assertSentCount(1);
    }

    public function test_safety_and_truncated_finish_reasons_are_classified(): void
    {
        Http::fake(['*' => Http::response($this->sse($this->text('x', 'SAFETY')))]);

        try {
            $this->streamText();
            $this->fail('Expected a failure.');
        } catch (GeminiChatException $e) {
            $this->assertSame(GeminiChatException::SAFETY, $e->kind);
            $this->assertFalse($e->retryable());
        }

        $this->assertSame(
            GeminiChatException::TRUNCATED,
            GeminiChatException::fromFinishReason('MAX_TOKENS')->kind
        );
    }

    public function test_generate_retries_a_transient_failure_once_then_succeeds(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(['error' => ['code' => 503, 'status' => 'UNAVAILABLE']], 503)
            ->push(['candidates' => [['finishReason' => 'STOP',
                'content' => ['parts' => [['text' => 'Done [1]']]]]]])]);

        $result = app(GeminiService::class)->generate([['role' => 'user', 'content' => 'q']]);

        $this->assertSame('Done [1]', $result['answer']);
        Http::assertSentCount(2);
    }

    public function test_the_ask_endpoint_shows_a_safe_classified_message(): void
    {
        [$owner, $org] = $this->workspace();
        $this->mock(RagService::class, fn (MockInterface $m) => $m->shouldReceive('ask')
            ->andThrow(new GeminiChatException(GeminiChatException::OVERLOADED, 503, 'UNAVAILABLE')));

        $this->actingAs($owner)->postJson("/organizations/{$org->id}/ask", ['query' => 'Hello'])
            ->assertStatus(503)
            ->assertJsonPath('message', 'Gemini is temporarily overloaded. Please try again in a moment.');
    }

    // ---------------------------------------------------------------
    // 2. Citations
    // ---------------------------------------------------------------

    private function sources(): array
    {
        return [
            ['source_number' => 1, 'document_id' => 1, 'title' => 'A', 'page_number' => 1,
                'content' => 'Alpha fact.'],
            ['source_number' => 2, 'document_id' => 2, 'title' => 'B', 'page_number' => 1,
                'content' => 'Beta fact.'],
        ];
    }

    public function test_harmless_citation_spellings_are_normalized_not_invented(): void
    {
        $validator = new RagAnswerValidator;

        $this->assertSame('Alpha. [1] [2]', $validator->validate('Alpha. [1, 2]', $this->sources()));
        $this->assertSame('Alpha. [1]', $validator->validate('Alpha. [Source 1]', $this->sources()));
        // A number that does not exist is still rejected after normalizing.
        $this->assertSame(
            RagAnswerValidator::INVALID_CITATIONS,
            $validator->validate('Alpha. [Source 7]', $this->sources())
        );
        $this->assertSame(
            RagAnswerValidator::MISSING_CITATIONS,
            $validator->validate('Alpha is true.', $this->sources())
        );
    }

    public function test_an_abstention_with_an_explanation_is_not_a_missing_citation(): void
    {
        $this->assertSame(
            RagAnswerValidator::ABSTENTION,
            (new RagAnswerValidator)->validate(
                RagAnswerValidator::ABSTENTION.' The documents do not mention it.',
                $this->sources()
            )
        );
    }

    private function ragService(array $answers): array
    {
        $hybrid = Mockery::mock(HybridSearchService::class);
        $hybrid->shouldReceive('search')->andReturn([
            ['chunk_id' => 1, 'document_id' => 1, 'title' => 'A', 'page_number' => 1,
                'content' => 'Alpha fact.', 'author' => null, 'document_date' => null],
        ]);
        $chat = Mockery::mock(OllamaChatService::class);
        $chat->shouldReceive('generate')->times(count($answers))->andReturnUsing(
            function (array $messages) use (&$answers) {
                $this->lastMessages = $messages;

                return ['answer' => array_shift($answers), 'model' => 'm',
                    'input_tokens' => 10, 'output_tokens' => 5];
            }
        );

        return [new RagService($hybrid, $chat), $chat];
    }

    private array $lastMessages = [];

    private function workspace(string $role = 'owner'): array
    {
        $user = User::factory()->create();
        $org = Organization::create(['name' => 'Release '.Str::random(4)]);
        $org->users()->attach($user->id, ['role' => $role]);

        return [$user, $org];
    }

    public function test_a_missing_citation_gets_one_correction_that_is_validated(): void
    {
        [$user, $org] = $this->workspace();
        [$service] = $this->ragService(['Alpha is true.', 'Alpha is true. [1]']);

        $result = $service->ask($user, $org, 'What is alpha?');

        $this->assertSame('Alpha is true. [1]', $result['answer']);
        $this->assertSame(20, $result['metrics']['input_tokens']);
        $this->assertSame('assistant', $this->lastMessages[count($this->lastMessages) - 2]['role']);
    }

    public function test_a_failed_correction_is_never_accepted_or_repeated(): void
    {
        [$user, $org] = $this->workspace();
        // The model keeps inventing source 9: exactly two calls, same rejection.
        [$service] = $this->ragService(['Alpha. [9]', 'Alpha. [9]']);

        $this->assertSame(
            RagAnswerValidator::INVALID_CITATIONS,
            $service->ask($user, $org, 'What is alpha?')['answer']
        );
    }

    public function test_a_correction_that_still_lacks_citations_stays_rejected(): void
    {
        [$user, $org] = $this->workspace();
        [$service] = $this->ragService(['Alpha.', 'Still no citation.']);

        $this->assertSame(
            RagAnswerValidator::MISSING_CITATIONS,
            $service->ask($user, $org, 'What is alpha?')['answer']
        );
    }

    public function test_correction_can_be_disabled_and_valid_answers_need_none(): void
    {
        [$user, $org] = $this->workspace();
        config(['rag_security.citation_correction' => false]);
        [$service] = $this->ragService(['Alpha.']);

        $this->assertSame(
            RagAnswerValidator::MISSING_CITATIONS,
            $service->ask($user, $org, 'q')['answer']
        );

        config(['rag_security.citation_correction' => true]);
        [$service] = $this->ragService(['Alpha. [1]']);

        $this->assertSame('Alpha. [1]', $service->ask($user, $org, 'q')['answer']);
    }

    public function test_a_provider_failure_during_correction_keeps_the_original_rejection(): void
    {
        [$user, $org] = $this->workspace();
        $hybrid = Mockery::mock(HybridSearchService::class);
        $hybrid->shouldReceive('search')->andReturn([
            ['chunk_id' => 1, 'document_id' => 1, 'title' => 'A', 'page_number' => 1,
                'content' => 'Alpha fact.'],
        ]);
        $chat = Mockery::mock(OllamaChatService::class);
        $chat->shouldReceive('generate')->twice()->andReturnUsing(
            function () {
                static $call = 0;

                if (++$call === 1) {
                    return ['answer' => 'Alpha.', 'model' => 'm'];
                }

                throw new GeminiChatException(GeminiChatException::OVERLOADED);
            }
        );

        $this->assertSame(
            RagAnswerValidator::MISSING_CITATIONS,
            (new RagService($hybrid, $chat))->ask($user, $org, 'q')['answer']
        );
    }

    public function test_the_prompt_lists_valid_source_numbers_and_the_citation_format(): void
    {
        $messages = app(RagPromptBuilder::class)->build('Q', $this->sources());
        $payload = json_decode($messages[1]['content'], true);

        $this->assertContains('Valid source numbers: 1, 2.', $payload['answer_requirements']);
        $this->assertStringContainsString('never [1, 2]', implode(' ', $payload['answer_requirements']));
    }

    // ---------------------------------------------------------------
    // 3. Conversation context
    // ---------------------------------------------------------------

    private function turn(int $chat, string $q, string $a, array $scope = []): void
    {
        DB::table('ai_turns')->insert([
            'conversation_id' => $chat, 'request_id' => (string) Str::uuid(),
            'question' => $q, 'answer' => $a, 'mode' => 'ask',
            'scope' => json_encode($scope), 'sources' => '[]', 'metrics' => '[]',
            'model' => 'm', 'duration_ms' => 1, 'input_tokens' => 0, 'output_tokens' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function conversation(User $user, Organization $org): int
    {
        return DB::table('ai_conversations')->insertGetId([
            'organization_id' => $org->id, 'user_id' => $user->id,
            'title' => 'T', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_conversation_requests_are_recognised(): void
    {
        $ai = app(AdvancedAiService::class);

        foreach ([
            'Summarize your previous answers',
            'Can you recap the above?',
            'give me a summary of the conversation so far',
            'Përmbledh përgjigjet e mëparshme',
        ] as $question) {
            $this->assertTrue($ai->isConversationRequest($question), $question);
        }

        foreach ([
            'Summarize the contract',
            'What is the previous employer of the author?',
            'Who signed the agreement?',
        ] as $question) {
            $this->assertFalse($ai->isConversationRequest($question), $question);
        }
    }

    public function test_summarizing_previous_answers_searches_with_the_earlier_topics(): void
    {
        [$user, $org] = $this->workspace();
        $chat = $this->conversation($user, $org);
        $this->turn($chat, 'What is the refund period?', 'The refund period is 30 days. [1]');
        $this->turn($chat, 'Who approves refunds?', 'The manager approves refunds. [2]');
        $ai = app(AdvancedAiService::class);

        $retrieval = $ai->retrievalQuery($chat, 'Summarize your previous answers', 'ask', [], false);
        $this->assertStringContainsString('refund period', $retrieval);
        $this->assertStringContainsString('manager approves refunds', $retrieval);
        $this->assertStringNotContainsString('[1]', $retrieval);

        $prompt = $ai->buildQuestion($user, $chat, 'Summarize your previous answers', 'ask', [], false);
        $this->assertStringContainsString('never evidence', $prompt);
        $this->assertStringContainsString('30 days', $prompt);
        $this->assertStringNotContainsString('[1]', $prompt);
        $this->assertStringContainsString('Do not cite earlier turns', $prompt);
    }

    public function test_a_follow_up_is_completed_with_the_last_question_only_for_retrieval(): void
    {
        [$user, $org] = $this->workspace();
        $chat = $this->conversation($user, $org);
        $this->turn($chat, 'What is the refund period?', 'Thirty days. [1]');
        $ai = app(AdvancedAiService::class);

        $this->assertSame(
            'What is the refund period? And for digital goods?',
            $ai->retrievalQuery($chat, 'And for digital goods?', 'ask', [], true)
        );
        // Without the follow-up flag the question stands alone.
        $this->assertSame(
            'And for digital goods?',
            $ai->retrievalQuery($chat, 'And for digital goods?', 'ask', [], false)
        );
        // Compare and suggest never embed their long instruction prefix.
        $this->assertSame('Compare costs', $ai->retrievalQuery($chat, 'Compare costs', 'compare', [1, 2], false));
    }

    public function test_history_never_leaks_from_another_conversation(): void
    {
        [$user, $org] = $this->workspace();
        [$other, $otherOrg] = $this->workspace();
        $mine = $this->conversation($user, $org);
        $theirs = $this->conversation($other, $otherOrg);
        $this->turn($theirs, 'Confidential merger plan?', 'The merger is with ACME. [1]');
        $this->turn($mine, 'What is the refund period?', 'Thirty days. [1]');

        $text = app(AdvancedAiService::class)
            ->buildQuestion($user, $mine, 'Summarize your previous answers', 'ask', [], false)
            .app(AdvancedAiService::class)
                ->retrievalQuery($mine, 'Summarize your previous answers', 'ask', [], false);

        $this->assertStringNotContainsString('merger', $text);
        $this->assertStringNotContainsString('ACME', $text);
    }

    public function test_send_passes_a_clean_retrieval_query_and_the_mode_to_the_rag_service(): void
    {
        [$user, $org] = $this->workspace();
        $chat = $this->conversation($user, $org);
        $this->turn($chat, 'What is the refund period?', 'Thirty days. [1]');
        $captured = [];

        $this->mock(StreamingRagService::class, function (MockInterface $mock) use (&$captured) {
            $mock->shouldReceive('stream')->once()->andReturnUsing(
                function ($user, $org, $question, $topK, $filters, $options = []) use (&$captured) {
                    $captured = compact('question', 'topK', 'options');

                    yield ['type' => 'done', 'answer' => 'Thirty days. [1]', 'model' => 'm',
                        'sources' => [['source_number' => 1, 'document_id' => 0, 'title' => 'T',
                            'page_number' => 1, 'content' => 'Thirty days.']],
                        'metrics' => []];
                }
            );
        });

        $this->actingAs($user)->postJson("/organizations/{$org->id}/advanced/chats/$chat/send", [
            'question' => 'Summarize your previous answers', 'mode' => 'ask',
            'request_id' => (string) Str::uuid(),
        ])->assertOk()->streamedContent();

        $this->assertSame(5, $captured['topK']);
        $this->assertStringContainsString('refund period', $captured['options']['retrieval_query']);
        $this->assertStringNotContainsString('Answer only the current question', $captured['options']['retrieval_query']);
        $this->assertSame('ask', $captured['options']['mode']);
    }

    // ---------------------------------------------------------------
    // 4. Comparison
    // ---------------------------------------------------------------

    private function compareSources(): array
    {
        return [
            ['source_number' => 1, 'document_id' => 10, 'title' => 'Offer A', 'page_number' => 1,
                'content' => 'Price 100 euros.'],
            ['source_number' => 2, 'document_id' => 10, 'title' => 'Offer A', 'page_number' => 2,
                'content' => 'Delivery 5 days.'],
            ['source_number' => 3, 'document_id' => 20, 'title' => 'Offer B', 'page_number' => 1,
                'content' => 'Price 150 euros.'],
        ];
    }

    public function test_the_comparison_prompt_separates_documents_from_passages(): void
    {
        $messages = app(RagPromptBuilder::class)
            ->build('Compare', $this->compareSources(), ['mode' => 'compare']);
        $payload = json_decode($messages[1]['content'], true);

        $this->assertSame(
            [['label' => 'Document A', 'title' => 'Offer A', 'source_numbers' => [1, 2]],
                ['label' => 'Document B', 'title' => 'Offer B', 'source_numbers' => [3]]],
            $payload['documents']
        );
        $this->assertSame('Document A', $payload['sources'][1]['document_label']);
        $this->assertSame('Document B', $payload['sources'][2]['document_label']);

        // Other modes keep their previous prompt shape.
        $plain = json_decode(app(RagPromptBuilder::class)
            ->build('Q', $this->compareSources())[1]['content'], true);
        $this->assertArrayNotHasKey('documents', $plain);
    }

    public function test_decorated_comparison_lines_are_parsed_into_groups(): void
    {
        $answer = "Here is the comparison:\n"
            ."- **DIFFERENCE:** Price is 100 euros [1] versus 150 euros [3].\n"
            ."2. Similarities - Both offer delivery [2] [3]\n"
            .'* MISSING: Warranty is not stated [1]';

        $result = app(DocumentComparisonService::class)
            ->analyze($answer, $this->compareSources(), [10, 20]);

        $this->assertTrue($result['structured']);
        $this->assertSame(['Price is 100 euros [1] versus 150 euros [3].'], $result['groups']['differences']);
        $this->assertSame(['Both offer delivery [2] [3]'], $result['groups']['similarities']);
        $this->assertSame(['Warranty is not stated [1]'], $result['groups']['missing']);
        $this->assertSame(2, $result['cited_documents']);
        $this->assertTrue($result['coverage_complete']);
    }

    public function test_two_passages_of_one_document_are_not_a_comparison(): void
    {
        // [1] and [2] are two chunks of the SAME document: not two documents.
        $result = app(DocumentComparisonService::class)->analyze(
            'DIFFERENCE: Price is 100 euros [1] and delivery is 5 days [2].',
            $this->compareSources(),
            [10, 20]
        );

        $this->assertFalse($result['structured']);
    }

    public function test_cited_text_outside_the_categories_is_not_discarded(): void
    {
        $result = app(DocumentComparisonService::class)->analyze(
            "DIFFERENCE: Price is 100 euros [1] versus 150 euros [3].\nExtra remark [2].",
            $this->compareSources(),
            [10, 20]
        );

        $this->assertFalse($result['structured']);
    }

    public function test_an_unstructured_comparison_gets_one_restructuring_attempt(): void
    {
        [$user, $org] = $this->workspace();
        $hybrid = Mockery::mock(HybridSearchService::class);
        $hybrid->shouldReceive('search')->andReturn(array_map(
            fn ($s) => [...$s, 'chunk_id' => $s['source_number']],
            $this->compareSources()
        ));
        $chat = Mockery::mock(OllamaChatService::class);
        $chat->shouldReceive('stream')->once()->andReturnUsing(function () {
            yield ['message' => ['content' => 'Offer A costs 100 [1] while Offer B costs 150 [3].'],
                'done' => false];
            yield ['done' => true, 'model' => 'm', 'prompt_eval_count' => 1, 'eval_count' => 1];
        });
        $chat->shouldReceive('generate')->once()->andReturn([
            'answer' => 'DIFFERENCE: Offer A costs 100 [1] while Offer B costs 150 [3].',
            'model' => 'm', 'input_tokens' => 1, 'output_tokens' => 1,
        ]);

        $events = iterator_to_array((new StreamingRagService($hybrid, $chat))->stream(
            $user, $org, 'Compare', 3, [], ['mode' => 'compare', 'scope' => [10, 20]]
        ), false);
        $done = end($events);

        $this->assertSame('done', $done['type']);
        $this->assertStringStartsWith('DIFFERENCE:', $done['answer']);
        $this->assertSame('gemini', $done['provider']);
    }

    // ---------------------------------------------------------------
    // 5. Summaries
    // ---------------------------------------------------------------

    /** A valid 1024-dimension vector literal (pgvector enforces the size). */
    private function vector(): string
    {
        return '['.implode(',', array_fill(0, 1024, 0.01)).']';
    }

    private function summaryRun(User $user, Organization $org): array
    {
        $doc = $org->documents()->create([
            'uploaded_by' => $user->id, 'title' => 'Long', 'original_name' => 'l.pdf',
            'file_path' => 'l.pdf', 'file_size' => 1, 'mime_type' => 'application/pdf',
            'status' => 'ready', 'embedding_status' => 'ready',
        ]);
        $chunk = DB::table('document_chunks')->insertGetId([
            'document_id' => $doc->id, 'organization_id' => $org->id, 'chunk_index' => 0,
            'page_number' => 1, 'word_count' => 1, 'embedding_model' => 'm', 'embedding' => $this->vector(), 'content' => 'Fact.', 'content_hash' => sha1('Fact.'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $run = DB::table('ai_summary_runs')->insertGetId([
            'organization_id' => $org->id, 'user_id' => $user->id, 'document_id' => $doc->id,
            'style' => 'quick', 'language' => 'en', 'model' => config('gemini.chat_model'),
            'status' => 'pending', 'cursor' => 0, 'chunk_ids' => json_encode([$chunk]),
            'sections' => '[]', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$run, $doc];
    }

    public function test_a_transient_provider_failure_keeps_the_summary_alive_for_a_retry(): void
    {
        [$user, $org] = $this->workspace();
        [$run] = $this->summaryRun($user, $org);
        config(['documind_advanced.chat_models' => [config('gemini.chat_model')]]);
        $rag = Mockery::mock(RagService::class);
        $rag->shouldReceive('ask')->andThrow(new GeminiChatException(GeminiChatException::OVERLOADED));

        $job = new ProcessSummaryBatch($run, 0);
        $job->handle($rag, new ChatModelChoice);

        $row = DB::table('ai_summary_runs')->find($run);
        $this->assertSame('processing', $row->status);
        $this->assertNull($row->error);
    }

    public function test_a_permanent_provider_failure_fails_the_summary_with_a_clear_message(): void
    {
        [$user, $org] = $this->workspace();
        [$run] = $this->summaryRun($user, $org);
        $rag = Mockery::mock(RagService::class);
        $rag->shouldReceive('ask')->andThrow(new GeminiChatException(GeminiChatException::SAFETY));

        (new ProcessSummaryBatch($run, 0))->handle($rag, new ChatModelChoice);

        $row = DB::table('ai_summary_runs')->find($run);
        $this->assertSame('failed', $row->status);
        $this->assertSame(
            (new GeminiChatException(GeminiChatException::SAFETY))->getUserMessage(),
            $row->error
        );
    }

    public function test_a_summary_job_is_retried_not_dropped_when_its_lock_is_busy(): void
    {
        [$user, $org] = $this->workspace();
        [$run] = $this->summaryRun($user, $org);
        $lock = Cache::lock('ai-summary:'.$run, 60);
        $this->assertTrue($lock->get());
        $rag = Mockery::mock(RagService::class);
        $rag->shouldNotReceive('ask');

        $job = new ProcessSummaryBatch($run, 0);
        $queued = Mockery::mock(Job::class);
        $queued->shouldReceive('release')->once()->with(20);
        $queued->shouldReceive('attempts')->andReturn(1);
        $job->setJob($queued);
        $job->handle($rag, new ChatModelChoice);

        $lock->release();
        $this->assertSame('pending', DB::table('ai_summary_runs')->find($run)->status);
    }

    public function test_the_summary_size_limit_is_explained(): void
    {
        [$user, $org] = $this->workspace();
        config(['documind_advanced.summary_max_chunks' => 1,
            'documind_advanced.chat_models' => ['qwen2.5:3b']]);
        [, $doc] = $this->summaryRun($user, $org);
        DB::table('document_chunks')->insert([
            'document_id' => $doc->id, 'organization_id' => $org->id, 'chunk_index' => 1,
            'page_number' => 1, 'word_count' => 1, 'embedding_model' => 'm', 'embedding' => $this->vector(), 'content' => 'More.', 'content_hash' => sha1('More.'),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($user)->postJson("/organizations/{$org->id}/advanced/summaries",
            ['document_id' => $doc->id, 'style' => 'quick'])
            ->assertStatus(422)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'up to 1 indexed sections')
                && str_contains($m, 'searched and compared'));
    }

    // ---------------------------------------------------------------
    // 6. Provider labels
    // ---------------------------------------------------------------

    public function test_the_provider_is_reported_instead_of_a_hard_coded_local_label(): void
    {
        [$user] = $this->workspace();

        $this->actingAs($user)->getJson('/user/advanced-preferences')
            ->assertOk()
            ->assertJsonPath('provider', 'gemini')
            ->assertJsonPath('provider_label', 'Gemini Cloud');

        config(['gemini.provider' => 'ollama']);

        $this->getJson('/user/advanced-preferences')
            ->assertJsonPath('provider', 'ollama')
            ->assertJsonPath('provider_label', 'Local Ollama');
    }

    public function test_the_frontend_no_longer_hard_codes_local_ai(): void
    {
        $files = [
            resource_path('js/pages/AiSearch.vue'),
            resource_path('js/pages/WorkspaceTools.vue'),
        ];

        foreach ($files as $file) {
            $source = file_get_contents($file);
            $this->assertStringNotContainsString('Local AI', $source);
            $this->assertStringNotContainsString('Local chat model', $source);
        }
    }

    // ---------------------------------------------------------------
    // 7. Import & OCR
    // ---------------------------------------------------------------

    public function test_import_reports_when_no_converter_is_connected(): void
    {
        [$owner, $org] = $this->workspace();
        config(['documind_advanced.converter_url' => null, 'documind_advanced.converter_token' => null]);

        $this->actingAs($owner)->getJson("/organizations/{$org->id}/advanced/import/status")
            ->assertOk()->assertJsonPath('available', false);

        $this->postJson("/organizations/{$org->id}/advanced/import", [
            'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),
        ])->assertStatus(503)
            ->assertJsonPath('message', 'Import & OCR is not available in this deployment.');

        config(['documind_advanced.converter_url' => 'http://converter:8090',
            'documind_advanced.converter_token' => 'secret']);

        $this->getJson("/organizations/{$org->id}/advanced/import/status")
            ->assertJsonPath('available', true);
    }

    public function test_import_status_is_limited_to_users_who_can_upload(): void
    {
        [, $org] = $this->workspace();
        $viewer = User::factory()->create();
        $org->users()->attach($viewer->id, ['role' => 'viewer']);
        $outsider = User::factory()->create();

        $this->actingAs($viewer)->getJson("/organizations/{$org->id}/advanced/import/status")->assertForbidden();
        $this->actingAs($outsider)->getJson("/organizations/{$org->id}/advanced/import/status")->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->getJson("/organizations/{$org->id}/advanced/import/status")->assertUnauthorized();
    }
}
