<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Organization;
use App\Models\SearchLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private function createWorkspace(
        User $user
    ): Organization {

        $organization = Organization::create([
            'name' => 'Analytics Workspace',
        ]);

        $organization->users()->attach(
            $user->id,
            ['role' => 'owner']
        );

        return $organization;
    }

    private function createLog(
        User $user,
        Organization $organization,
        array $attributes = []
    ): SearchLog {

        return SearchLog::create(
            array_merge([
                'organization_id' => $organization->id,

                'user_id' => $user->id,

                'query' => 'Test analytics question',

                'model' => 'qwen2.5:3b',

                'sources_count' => 5,

                'retrieval_ms' => 200,

                'generation_ms' => 1800,

                'total_ms' => 2000,

                'ttft_ms' => 400,

                'input_tokens' => 500,

                'output_tokens' => 100,

            ], $attributes)
        );
    }

    private function createDocument(
        User $user,
        Organization $organization,
        array $attributes = []
    ): Document {

        return Document::create(
            array_merge([
                'organization_id' => $organization->id,

                'uploaded_by' => $user->id,

                'title' => 'Analytics Test Document',

                'original_name' => 'analytics-test.pdf',

                'file_path' => 'documents/analytics-test.pdf',

                'mime_type' => 'application/pdf',

                'file_size' => 1024,

                'status' => 'ready',

                'embedding_status' => 'ready',

                'embedding_model' =>
                    config('services.ollama.embedding_model'),

                'page_count' => 5,

                'word_count' => 500,

            ], $attributes)
        );
    }

    private function url(
        Organization $organization
    ): string {

        return "/organizations/{$organization->id}/analytics";
    }

    public function test_user_can_view_analytics(): void
    {
        $user = User::factory()->create();

        $organization = $this->createWorkspace($user);

        $this->createLog($user, $organization);

        $this->actingAs($user)
            ->getJson($this->url($organization))
            ->assertOk()
            ->assertJsonPath('period.days', 30)
            ->assertJsonPath('overview.total_searches', 1)
            ->assertJsonStructure([
                'period',
                'overview',
                'activity',
                'models',
                'documents',
            ]);
    }

    public function test_analytics_overview_is_calculated(): void
    {
        $user = User::factory()->create();

        $organization = $this->createWorkspace($user);

        $this->createLog(
            $user,
            $organization,
            [
                'total_ms' => 1000,
                'retrieval_ms' => 100,
                'generation_ms' => 900,
                'ttft_ms' => 200,
                'input_tokens' => 100,
                'output_tokens' => 50,
                'sources_count' => 3,
            ]
        );

        $this->createLog(
            $user,
            $organization,
            [
                'total_ms' => 3000,
                'retrieval_ms' => 300,
                'generation_ms' => 2700,
                'ttft_ms' => 400,
                'input_tokens' => 200,
                'output_tokens' => 150,
                'sources_count' => 5,
            ]
        );

        $response = $this->actingAs($user)
            ->getJson($this->url($organization))
            ->assertOk();

        $overview = $response->json('overview');

        $this->assertSame(
            2,
            $overview['total_searches']
        );

        $this->assertEquals(
            2000,
            $overview['average_response_ms']
        );

        $this->assertEquals(
            200,
            $overview['average_retrieval_ms']
        );

        $this->assertEquals(
            1800,
            $overview['average_generation_ms']
        );

        $this->assertEquals(
            300,
            $overview['average_ttft_ms']
        );

        $this->assertEquals(
            4,
            $overview['average_sources']
        );

        $this->assertSame(
            300,
            $overview['total_input_tokens']
        );

        $this->assertSame(
            200,
            $overview['total_output_tokens']
        );
    }

    public function test_analytics_respects_date_range(): void
    {
        $this->travelTo(
            now()->setDate(2026, 12, 11)->setTime(12, 0)
        );

        $user = User::factory()->create();

        $organization = $this->createWorkspace($user);

        $this->createLog($user, $organization);

        $oldLog = $this->createLog(
            $user,
            $organization
        );

        $oldLog->forceFill([
            'created_at' => now()->subDays(10),
        ])->save();

        $this->actingAs($user)
            ->getJson(
                $this->url($organization) . '?days=7'
            )
            ->assertOk()
            ->assertJsonPath('period.days', 7)
            ->assertJsonPath('period.date_from', '2026-12-05')
            ->assertJsonPath('overview.total_searches', 1)
            ->assertJsonCount(7, 'activity');

        $this->actingAs($user)
            ->getJson(
                $this->url($organization) . '?days=30'
            )
            ->assertOk()
            ->assertJsonPath('overview.total_searches', 2)
            ->assertJsonCount(30, 'activity');
    }

    public function test_invalid_date_range_is_rejected(): void
    {
        $user = User::factory()->create();

        $organization = $this->createWorkspace($user);

        $this->actingAs($user)
            ->getJson(
                $this->url($organization) . '?days=15'
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('days');
    }

    public function test_other_users_searches_are_excluded(): void
    {
        $user = User::factory()->create();

        $otherUser = User::factory()->create();

        $organization = $this->createWorkspace($user);

        $organization->users()->attach(
            $otherUser->id,
            ['role' => 'member']
        );

        $this->createLog($user, $organization);

        $this->createLog(
            $otherUser,
            $organization,
            [
                'model' => 'private-model',
                'input_tokens' => 9999,
            ]
        );

        $this->actingAs($user)
            ->getJson($this->url($organization))
            ->assertOk()
            ->assertJsonPath('overview.total_searches', 1)
            ->assertJsonPath('overview.total_input_tokens', 500)
            ->assertJsonCount(1, 'models')
            ->assertJsonMissing([
                'model' => 'private-model',
            ]);
    }

    public function test_analytics_isolated_between_workspaces(): void
    {
        $user = User::factory()->create();

        $first = $this->createWorkspace($user);

        $second = $this->createWorkspace($user);

        $this->createLog($user, $first);

        $this->createLog($user, $second);

        $this->createDocument($user, $first);

        $this->createDocument($user, $second);

        $this->actingAs($user)
            ->getJson($this->url($first))
            ->assertOk()
            ->assertJsonPath('overview.total_searches', 1)
            ->assertJsonPath('documents.total_documents', 1);
    }

    public function test_non_member_cannot_access_analytics(): void
    {
        $owner = User::factory()->create();

        $outsider = User::factory()->create();

        $organization = $this->createWorkspace($owner);

        $this->actingAs($outsider)
            ->getJson($this->url($organization))
            ->assertForbidden();
    }

    public function test_guest_cannot_access_analytics(): void
    {
        $owner = User::factory()->create();

        $organization = $this->createWorkspace($owner);

        $this->getJson($this->url($organization))
            ->assertUnauthorized();
    }

    public function test_model_distribution_is_grouped(): void
    {
        $user = User::factory()->create();

        $organization = $this->createWorkspace($user);

        $this->createLog($user, $organization);

        $this->createLog($user, $organization);

        $this->createLog(
            $user,
            $organization,
            [
                'model' => 'qwen2.5:1.5b',
            ]
        );

        $this->actingAs($user)
            ->getJson($this->url($organization))
            ->assertOk()
            ->assertJsonCount(2, 'models')
            ->assertJsonPath('models.0.model', 'qwen2.5:3b')
            ->assertJsonPath('models.0.searches', 2)
            ->assertJsonPath('models.1.model', 'qwen2.5:1.5b')
            ->assertJsonPath('models.1.searches', 1);
    }

    public function test_missing_ttft_is_not_treated_as_zero(): void
    {
        $user = User::factory()->create();

        $organization = $this->createWorkspace($user);

        $this->createLog(
            $user,
            $organization,
            ['ttft_ms' => null]
        );

        $this->createLog(
            $user,
            $organization,
            ['ttft_ms' => 600]
        );

        $response = $this->actingAs($user)
            ->getJson($this->url($organization))
            ->assertOk();

        $this->assertEquals(
            600,
            $response->json(
                'overview.average_ttft_ms'
            )
        );
    }

    public function test_empty_analytics_returns_valid_structure(): void
    {
        $user = User::factory()->create();

        $organization = $this->createWorkspace($user);

        $this->actingAs($user)
            ->getJson(
                $this->url($organization) . '?days=7'
            )
            ->assertOk()
            ->assertJsonPath('overview.total_searches', 0)
            ->assertJsonPath('overview.average_response_ms', null)
            ->assertJsonPath('overview.average_ttft_ms', null)
            ->assertJsonPath('overview.total_input_tokens', 0)
            ->assertJsonPath('documents.total_documents', 0)
            ->assertJsonCount(7, 'activity')
            ->assertJsonCount(0, 'models')
            ->assertJsonPath('activity.0.searches', 0)
            ->assertJsonPath(
                'activity.0.average_response_ms',
                null
            );
    }

    public function test_document_processing_statistics(): void
    {
        $user = User::factory()->create();

        $organization = $this->createWorkspace($user);

        $this->createDocument($user, $organization);

        $this->createDocument(
            $user,
            $organization,
            ['embedding_status' => 'failed']
        );

        $this->createDocument(
            $user,
            $organization,
            ['embedding_status' => 'pending']
        );

        $this->actingAs($user)
            ->getJson($this->url($organization))
            ->assertOk()
            ->assertJsonPath('documents.total_documents', 3)
            ->assertJsonPath('documents.ready_documents', 1)
            ->assertJsonPath('documents.failed_documents', 1)
            ->assertJsonPath('documents.pending_documents', 1)
            ->assertJsonPath('documents.total_pages', 15)
            ->assertJsonPath('documents.total_words', 1500);
    }

    public function test_searches_without_model_are_not_in_model_distribution(): void
    {
        $user = User::factory()->create();

        $organization = $this->createWorkspace($user);

        $this->createLog(
            $user,
            $organization,
            [
                'model' => null,
                'sources_count' => 0,
                'input_tokens' => 0,
                'output_tokens' => 0,
                'ttft_ms' => null,
                'generation_ms' => 0,
            ]
        );

        $this->actingAs($user)
            ->getJson($this->url($organization))
            ->assertOk()
            ->assertJsonPath('overview.total_searches', 1)
            ->assertJsonCount(0, 'models');
    }
}
