<?php

namespace Tests\Feature;

use App\Jobs\ProcessSummaryBatch;
use App\Models\Organization;
use App\Models\User;
use App\Services\AdvancedRetrievalService;
use App\Services\HybridSearchService;
use App\Services\StreamingRagService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AdvancedAiPlatformTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $viewer;

    private User $outsider;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->viewer = User::factory()->create();
        $this->outsider = User::factory()->create();
        $this->org = Organization::create(['name' => 'Advanced tests']);
        $this->org->users()->attach([
            $this->owner->id => ['role' => 'owner'],
            $this->viewer->id => ['role' => 'viewer'],
        ]);
    }

    private function path(string $suffix): string
    {
        return "/organizations/{$this->org->id}/advanced/$suffix";
    }

    private function doc(string $title = 'Policy')
    {
        return $this->org->documents()->create([
            'uploaded_by' => $this->owner->id, 'title' => $title,
            'original_name' => 'test.pdf', 'file_path' => 'test/'.Str::uuid().'.pdf',
            'file_size' => 1024, 'mime_type' => 'application/pdf',
            'status' => 'ready', 'embedding_status' => 'ready',
        ]);
    }

    private function chat(): int
    {
        return $this->actingAs($this->owner)->postJson($this->path('chats'), [])
            ->assertCreated()->json('id');
    }

    public function test_guest_cannot_create_chat(): void
    {
        $this->postJson($this->path('chats'), [])->assertUnauthorized();
    }

    public function test_chat_is_private_even_to_other_workspace_members(): void
    {
        $id = $this->chat();
        $this->actingAs($this->viewer)->getJson($this->path("chats/$id"))->assertNotFound();
        $this->getJson($this->path('chats'))->assertJsonCount(0, 'data');
        $this->actingAs($this->outsider)->getJson($this->path('chats'))->assertForbidden();
    }

    public function test_owner_can_rename_and_delete_chat(): void
    {
        $id = $this->chat();
        $this->patchJson($this->path("chats/$id"), ['title' => 'Policies'])
            ->assertOk()->assertJsonPath('title', 'Policies');
        $this->deleteJson($this->path("chats/$id"))->assertNoContent();
        $this->assertDatabaseMissing('ai_conversations', ['id' => $id]);
    }

    public function test_scoped_send_persists_only_completed_answer_and_feedback(): void
    {
        $doc = $this->doc();
        $chat = $this->chat();
        $this->mock(StreamingRagService::class, function (MockInterface $mock) use ($doc) {
            $mock->shouldReceive('stream')->once()->andReturnUsing(
                function ($user, $org, $q, $k, $filters) use ($doc) {
                    $this->assertSame([$doc->id], $filters['scope_document_ids']);
                    yield ['type' => 'status', 'message' => 'Searching'];
                    yield ['type' => 'token', 'content' => 'PROVISIONAL'];
                    yield ['type' => 'done', 'answer' => 'Policy statement. [1]',
                        'sources' => [['source_number' => 1, 'document_id' => $doc->id,
                            'title' => 'Policy', 'page_number' => 1, 'content' => 'Policy statement.']],
                        'metrics' => ['total_ms' => 123], 'model' => 'qwen2.5:3b'];
                }
            );
        });
        $payload = ['question' => 'What is the policy?', 'mode' => 'ask',
            'request_id' => (string) Str::uuid(), 'document_ids' => [$doc->id]];
        $stream = $this->postJson($this->path("chats/$chat/send"), $payload)->assertOk();
        $this->assertStringContainsString('Policy statement.', $stream->streamedContent());
        $this->assertStringNotContainsString('PROVISIONAL', $stream->streamedContent());
        $turn = DB::table('ai_turns')->where('conversation_id', $chat)->first();
        $this->assertNotNull($turn);
        $this->patchJson($this->path("chats/$chat/turns/{$turn->id}/feedback"),
            ['feedback' => 'up'])->assertOk()->assertJsonPath('feedback', 'up');
        $this->getJson($this->path('analytics'))->assertJsonPath('positive', 1);
        // A retry with the same request ID must not call RAG twice.
        $this->postJson($this->path("chats/$chat/send"), $payload)->assertOk()->streamedContent();
        $this->assertDatabaseCount('ai_turns', 1);
    }

    public function test_scoped_retrieval_fails_closed_on_wrong_document(): void
    {
        $doc = $this->doc();
        $other = $this->doc('Unrelated');
        $this->mock(HybridSearchService::class, function (MockInterface $mock) use ($other) {
            $mock->shouldReceive('search')->once()->andReturn([['document_id' => $other->id]]);
        });
        $this->expectException(HttpException::class);
        app(AdvancedRetrievalService::class)->search($this->owner, $this->org, 'Test', 3,
            ['scope_document_ids' => [$doc->id]]);
    }

    public function test_outside_document_cannot_be_used_as_scope(): void
    {
        $chat = $this->chat();
        $other = Organization::create(['name' => 'Private']);
        $doc = $other->documents()->create([
            'uploaded_by' => $this->outsider->id, 'title' => 'Private',
            'original_name' => 'private.pdf', 'file_path' => 'private.pdf',
            'file_size' => 1, 'mime_type' => 'application/pdf',
            'status' => 'ready', 'embedding_status' => 'ready',
        ]);
        $this->postJson($this->path("chats/$chat/send"), ['question' => 'Test',
            'mode' => 'ask', 'request_id' => (string) Str::uuid(),
            'document_ids' => [$doc->id]])->assertNotFound();
    }

    public function test_invalid_model_is_rejected_and_preferences_are_private(): void
    {
        $prefs = ['language' => 'sq', 'answer_style' => 'detailed', 'page_size' => 50,
            'notifications' => false, 'chat_model' => 'qwen2.5:1.5b'];

        $this->actingAs($this->owner)->patchJson('/user/advanced-preferences',
            array_replace($prefs, ['chat_model' => 'unknown']))->assertUnprocessable();

        $this->patchJson('/user/advanced-preferences', $prefs)
            ->assertOk()->assertJsonPath('preferences.language', 'sq');

        $this->actingAs($this->viewer)->getJson('/user/advanced-preferences')
            ->assertJsonPath('preferences.language', 'en');
    }

    public function test_viewer_cannot_invite_or_read_audit(): void
    {
        $this->actingAs($this->viewer)->postJson($this->path('invitations'), [
            'email' => 'test@example.test', 'role' => 'member',
        ])->assertForbidden();
        $this->getJson($this->path('audit'))->assertForbidden();
    }

    public function test_invitation_is_single_use_and_email_bound(): void
    {
        $token = Str::random(64);
        DB::table('workspace_invitations')->insert([
            'organization_id' => $this->org->id, 'invited_by' => $this->owner->id,
            'email' => strtolower($this->outsider->email), 'role' => 'member',
            'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($this->viewer)->postJson('/invitations/accept', ['token' => $token])
            ->assertNotFound();
        $this->actingAs($this->outsider)->postJson('/invitations/accept', ['token' => $token])
            ->assertOk()->assertJsonPath('organization_id', $this->org->id);
        $this->assertDatabaseHas('organization_user', ['organization_id' => $this->org->id,
            'user_id' => $this->outsider->id, 'role' => 'member']);
        $this->postJson('/invitations/accept', ['token' => $token])->assertNotFound();
    }

    public function test_pagination_filters_metadata_and_does_not_return_extracted_text(): void
    {
        $this->doc('Alpha');
        $this->doc('Beta');
        $this->actingAs($this->viewer)->getJson($this->path('documents-page?q=alpha&per_page=10'))
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.title', 'Alpha')
            ->assertJsonMissingPath('data.0.file_path')->assertJsonMissingPath('data.0.extracted_text');
    }

    public function test_summary_without_chunks_cannot_be_queued(): void
    {
        Queue::fake();
        $doc = $this->doc();
        $this->actingAs($this->owner)->postJson($this->path('summaries'), [
            'document_id' => $doc->id, 'style' => 'detailed',
        ])->assertUnprocessable();
        Queue::assertNotPushed(ProcessSummaryBatch::class);
    }

    public function test_notifications_are_private(): void
    {
        DB::table('workspace_notifications')->insert([
            'organization_id' => $this->org->id, 'user_id' => $this->owner->id,
            'message' => 'Private notification', 'created_at' => now(),
        ]);
        $this->actingAs($this->viewer)->getJson($this->path('notifications'))
            ->assertJsonPath('unread', 0)->assertJsonCount(0, 'items');
        $this->actingAs($this->owner)->patchJson($this->path('notifications/read'), [])
            ->assertOk()->assertJsonPath('unread', 0);
    }

    private function invitation(string $token, array $overrides = []): void
    {
        DB::table('workspace_invitations')->insert(array_merge([
            'organization_id' => $this->org->id, 'invited_by' => $this->owner->id,
            'email' => strtolower($this->outsider->email), 'role' => 'member',
            'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay(),
            'created_at' => now(), 'updated_at' => now(),
        ], $overrides));
    }

    public function test_expired_and_revoked_invitations_cannot_be_accepted(): void
    {
        $expired = Str::random(64);
        $revoked = Str::random(64);
        $this->invitation($expired, ['expires_at' => now()->subMinute()]);
        $this->invitation($revoked, ['revoked_at' => now()]);
        $this->actingAs($this->outsider);
        $this->postJson('/invitations/accept', ['token' => $expired])->assertNotFound();
        $this->postJson('/invitations/accept', ['token' => $revoked])->assertNotFound();
        $this->assertDatabaseMissing('organization_user', [
            'organization_id' => $this->org->id, 'user_id' => $this->outsider->id,
        ]);
    }

    public function test_admin_can_invite_and_read_audit_but_member_cannot(): void
    {
        Mail::fake();
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $this->org->users()->attach([
            $admin->id => ['role' => 'admin'], $member->id => ['role' => 'member'],
        ]);
        $body = ['email' => 'Invitee@Example.test', 'role' => 'viewer'];
        $this->actingAs($member)->postJson($this->path('invitations'), $body)->assertForbidden();
        $this->getJson($this->path('audit'))->assertForbidden();
        $this->actingAs($admin)->postJson($this->path('invitations'), $body)->assertSuccessful();
        $this->getJson($this->path('audit'))->assertOk();
        $this->assertDatabaseHas('workspace_invitations', [
            'organization_id' => $this->org->id, 'email' => 'invitee@example.test',
        ]);
        $this->assertDatabaseMissing('workspace_invitations', ['token_hash' => 'invitee@example.test']);
        $this->actingAs($this->outsider)->getJson($this->path('invitations'))->assertForbidden();
    }

    public function test_compare_and_suggest_modes_require_scope(): void
    {
        $chat = $this->chat();
        $doc = $this->doc();
        $base = ['question' => 'Compare', 'request_id' => (string) Str::uuid()];
        $this->postJson($this->path("chats/$chat/send"),
            $base + ['mode' => 'compare', 'document_ids' => [$doc->id]])->assertUnprocessable();
        $this->postJson($this->path("chats/$chat/send"),
            ['request_id' => (string) Str::uuid()] + $base + ['mode' => 'suggest'])
            ->assertUnprocessable();
        $this->postJson($this->path("chats/$chat/send"),
            $base + ['mode' => 'delete'])->assertUnprocessable();
        $this->assertDatabaseCount('ai_turns', 0);
    }

    public function test_feedback_on_another_users_chat_is_not_found(): void
    {
        $chat = $this->chat();
        $this->actingAs($this->viewer)
            ->patchJson($this->path("chats/$chat/turns/1/feedback"), ['feedback' => 'up'])
            ->assertNotFound();
    }

    public function test_outsider_cannot_read_workspace_advanced_data(): void
    {
        $this->actingAs($this->outsider);
        foreach (['summaries', 'notifications', 'analytics', 'documents-page', 'chats'] as $suffix) {
            $this->getJson($this->path($suffix))->assertForbidden();
        }
    }

    public function test_outsider_cannot_open_workspace_document_files(): void
    {
        $doc = $this->doc();
        $url = "/organizations/{$this->org->id}/documents/{$doc->id}";
        $this->actingAs($this->outsider)->get("$url/download")->assertForbidden();
        $this->get("$url/preview")->assertForbidden();
    }

    public function test_import_requires_upload_permission_and_a_supported_file(): void
    {
        config(['documind_advanced.converter_url' => 'http://127.0.0.1:8090',
            'documind_advanced.converter_token' => 'test-token']);
        Http::fake();
        $txt = UploadedFile::fake()->createWithContent('notes.txt', 'Hello');
        $this->actingAs($this->viewer)->post($this->path('import'), ['file' => $txt],
            ['Accept' => 'application/json'])->assertForbidden();
        $exe = UploadedFile::fake()->createWithContent('run.exe', 'MZ');
        $this->actingAs($this->owner)->post($this->path('import'), ['file' => $exe],
            ['Accept' => 'application/json'])->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_import_fails_closed_without_converter_or_with_invalid_output(): void
    {
        $txt = UploadedFile::fake()->createWithContent('notes.txt', 'Hello');
        config(['documind_advanced.converter_url' => null,
            'documind_advanced.converter_token' => null]);
        $this->actingAs($this->owner)->post($this->path('import'), ['file' => $txt],
            ['Accept' => 'application/json'])->assertStatus(503);

        config(['documind_advanced.converter_url' => 'http://127.0.0.1:8090',
            'documind_advanced.converter_token' => 'test-token']);
        Http::fake(['*' => Http::response('<html>not a pdf</html>', 200)]);
        $this->post($this->path('import'), ['file' => $txt], ['Accept' => 'application/json'])
            ->assertUnprocessable();
        $this->assertDatabaseCount('documents', 0);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization')
            && str_contains($request->url(), 'kind=txt'));
    }

    private function collectionSend(int $chat, array $extra, string $mode = 'ask')
    {
        return $this->postJson($this->path("chats/$chat/send"), array_merge([
            'question' => 'What is the policy?', 'mode' => $mode,
            'request_id' => (string) Str::uuid(),
        ], $extra));
    }

    public function test_collection_scope_only_passes_documents_of_that_collection(): void
    {
        $collection = $this->org->collections()->create(['name' => 'Vendors']);
        $inside = $this->doc('Inside');
        $inside->update(['collection_id' => $collection->id]);
        $this->doc('Outside');
        $chat = $this->chat();
        $this->mock(StreamingRagService::class, function (MockInterface $mock) use ($inside) {
            $mock->shouldReceive('stream')->once()->andReturnUsing(
                function ($user, $org, $q, $k, $filters) use ($inside) {
                    $this->assertSame([$inside->id], $filters['scope_document_ids']);
                    yield ['type' => 'done', 'answer' => 'Inside. [1]',
                        'sources' => [['source_number' => 1, 'document_id' => $inside->id,
                            'title' => 'Inside', 'page_number' => 1, 'content' => 'Inside.']],
                        'metrics' => [], 'model' => 'qwen2.5:3b'];
                }
            );
        });
        $this->collectionSend($chat, ['collection_id' => $collection->id])->assertOk()
            ->streamedContent();
        $this->assertDatabaseCount('ai_turns', 1);
    }

    public function test_empty_or_not_ready_collection_is_rejected(): void
    {
        $chat = $this->chat();
        $empty = $this->org->collections()->create(['name' => 'Empty']);
        $pending = $this->org->collections()->create(['name' => 'Pending']);
        $doc = $this->doc('Pending doc');
        $doc->update(['collection_id' => $pending->id, 'embedding_status' => 'pending']);
        $this->collectionSend($chat, ['collection_id' => $empty->id])->assertUnprocessable();
        $this->collectionSend($chat, ['collection_id' => $pending->id])->assertUnprocessable();
        $this->assertDatabaseCount('ai_turns', 0);
    }

    public function test_cross_workspace_deleted_and_mixed_collection_scopes_are_rejected(): void
    {
        $chat = $this->chat();
        $foreign = Organization::create(['name' => 'Foreign']);
        $foreignCollection = $foreign->collections()->create(['name' => 'Foreign']);
        $own = $this->org->collections()->create(['name' => 'Own']);
        $doc = $this->doc('Own doc');
        $doc->update(['collection_id' => $own->id]);

        $this->collectionSend($chat, ['collection_id' => $foreignCollection->id])->assertNotFound();
        $this->collectionSend($chat, ['collection_id' => $own->id,
            'document_ids' => [$doc->id]])->assertUnprocessable();

        $this->deleteJson("/organizations/{$this->org->id}/collections/{$own->id}")
            ->assertSuccessful();
        $this->collectionSend($chat, ['collection_id' => $own->id])->assertNotFound();
        $this->assertDatabaseCount('ai_turns', 0);
    }

    public function test_collection_larger_than_five_documents_is_rejected(): void
    {
        $chat = $this->chat();
        $collection = $this->org->collections()->create(['name' => 'Big']);
        foreach (range(1, 6) as $i) {
            $this->doc("Doc $i")->update(['collection_id' => $collection->id]);
        }
        $this->collectionSend($chat, ['collection_id' => $collection->id])->assertUnprocessable();
    }
}
