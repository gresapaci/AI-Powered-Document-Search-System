<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Services\RagService;
use App\Services\VectorSearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_invalid_date_range_is_rejected(): void
    {
        $user = User::factory()->create();

        $organization = Organization::create([
            'name' => 'Test Organization',
        ]);

        $organization->users()->attach(
            $user->id,
            ['role' => 'owner']
        );

        $this->actingAs($user)
            ->postJson(
                "/organizations/{$organization->id}/ask",
                [
                    'query' => 'Company policy',
                    'top_k' => 3,
                    'filters' => [
                        'date_from' => '2026-12-31',
                        'date_to' => '2026-01-01',
                    ],
                ]
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'filters.date_to',
            ]);
    }

    public function test_invalid_date_format_is_rejected(): void
    {
        $user = User::factory()->create();

        $organization = Organization::create([
            'name' => 'Test Organization',
        ]);

        $organization->users()->attach(
            $user->id,
            ['role' => 'owner']
        );

        $this->actingAs($user)
            ->postJson(
                "/organizations/{$organization->id}/ask",
                [
                    'query' => 'Company policy',
                    'filters' => [
                        'date_from' => 'invalid-date',
                    ],
                ]
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'filters.date_from',
            ]);
    }

    private function workspace(
        User $user,
        string $role = 'owner'
    ): Organization {

        $organization = Organization::create([
            'name' => 'Test Workspace',
        ]);

        $organization->users()->attach(
            $user->id,
            ['role' => $role]
        );

        return $organization;
    }

    public function test_outsider_cannot_search(): void
    {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();

        $organization = $this->workspace($owner);

        $this->mock(VectorSearchService::class)
            ->shouldNotReceive('search');

        $this->actingAs($outsider)
            ->postJson(
                "/organizations/{$organization->id}/search",
                ['query' => 'Annual leave']
            )
            ->assertForbidden();
    }

    public function test_outsider_cannot_ask_ai(): void
    {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();

        $organization = $this->workspace($owner);

        $this->mock(RagService::class)
            ->shouldNotReceive('ask');

        $this->actingAs($outsider)
            ->postJson(
                "/organizations/{$organization->id}/ask",
                ['query' => 'Company policies']
            )
            ->assertForbidden();
    }

    public function test_empty_query_is_rejected(): void
    {
        $user = User::factory()->create();

        $organization = $this->workspace($user);

        $this->actingAs($user)
            ->postJson(
                "/organizations/{$organization->id}/ask",
                ['query' => '']
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('query');
    }

    public function test_viewer_can_ask_ai(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();

        $organization = $this->workspace($owner);

        $organization->users()->attach(
            $viewer->id,
            ['role' => 'viewer']
        );

        $this->mock(RagService::class)
            ->shouldReceive('ask')
            ->once()
            ->andReturn([
                'answer' => 'Employees receive annual leave. [1]',

                'sources' => [
                    ['source_number' => 1],
                ],

                'model' => 'qwen2.5:3b',

                'metrics' => [
                    'retrieval_ms' => 100,
                    'generation_ms' => 500,
                    'total_ms' => 600,
                    'input_tokens' => 50,
                    'output_tokens' => 10,
                ],
            ]);

        $this->actingAs($viewer)
            ->postJson(
                "/organizations/{$organization->id}/ask",
                [
                    'query' => 'Annual leave policy',
                ]
            )
            ->assertOk()
            ->assertJsonPath(
                'answer',
                'Employees receive annual leave. [1]'
            );

        $this->assertDatabaseHas('search_logs', [
            'organization_id' => $organization->id,
            'user_id' => $viewer->id,
            'query' => 'Annual leave policy',
        ]);
    }

    public function test_outsider_cannot_view_history(): void
    {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();

        $organization = $this->workspace($owner);

        $this->actingAs($outsider)
            ->getJson(
                "/organizations/{$organization->id}/search-history"
            )
            ->assertForbidden();
    }
}
