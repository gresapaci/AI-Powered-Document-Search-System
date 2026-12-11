<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SearchLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function createWorkspace(User $user): Organization
    {
        $organization = Organization::create([
            'name' => 'Test Workspace',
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
                'query' => 'What is the research methodology?',
                'model' => 'qwen2.5:3b',
                'sources_count' => 5,
                'retrieval_ms' => 230,
                'generation_ms' => 5000,
                'total_ms' => 5230,
                'ttft_ms' => 450,
                'input_tokens' => 500,
                'output_tokens' => 80,
            ], $attributes)
        );
    }

    private function historyUrl(
        Organization $organization
    ): string {

        return "/organizations/{$organization->id}/search-history";
    }

    public function test_user_can_view_own_search_history(): void
    {
        $user = User::factory()->create();

        $organization = $this->createWorkspace($user);

        $log = $this->createLog(
            $user,
            $organization
        );

        $this->actingAs($user)
            ->getJson($this->historyUrl($organization))
            ->assertOk()
            ->assertJsonPath('history.total', 1)
            ->assertJsonPath('history.data.0.id', $log->id)
            ->assertJsonPath('statistics.total_searches', 1);
    }

    public function test_other_members_history_is_not_visible(): void
    {
        $user = User::factory()->create();

        $otherUser = User::factory()->create();

        $organization = $this->createWorkspace($user);

        $organization->users()->attach(
            $otherUser->id,
            ['role' => 'member']
        );

        $ownLog = $this->createLog(
            $user,
            $organization
        );

        $this->createLog(
            $otherUser,
            $organization,
            ['query' => 'Private question from another user']
        );

        $this->actingAs($user)
            ->getJson($this->historyUrl($organization))
            ->assertOk()
            ->assertJsonPath('history.total', 1)
            ->assertJsonPath('history.data.0.id', $ownLog->id)
            ->assertJsonMissing([
                'query' => 'Private question from another user',
            ]);
    }

    public function test_history_is_isolated_between_workspaces(): void
    {
        $user = User::factory()->create();

        $first = $this->createWorkspace($user);

        $second = $this->createWorkspace($user);

        $this->createLog(
            $user,
            $first,
            ['query' => 'First workspace question']
        );

        $this->createLog(
            $user,
            $second,
            ['query' => 'Second workspace question']
        );

        $this->actingAs($user)
            ->getJson($this->historyUrl($first))
            ->assertOk()
            ->assertJsonPath('history.total', 1)
            ->assertJsonPath(
                'history.data.0.query',
                'First workspace question'
            )
            ->assertJsonMissing([
                'query' => 'Second workspace question',
            ]);
    }

    public function test_non_member_cannot_access_history(): void
    {
        $owner = User::factory()->create();

        $outsider = User::factory()->create();

        $organization = $this->createWorkspace($owner);

        $this->actingAs($outsider)
            ->getJson($this->historyUrl($organization))
            ->assertForbidden();
    }

    public function test_history_can_be_filtered_by_question(): void
    {
        $user = User::factory()->create();

        $organization = $this->createWorkspace($user);

        $this->createLog(
            $user,
            $organization,
            ['query' => 'Research methodology']
        );

        $this->createLog(
            $user,
            $organization,
            ['query' => 'Database technologies']
        );

        $this->actingAs($user)
            ->getJson(
                $this->historyUrl($organization)
                . '?search=METHODOLOGY'
            )
            ->assertOk()
            ->assertJsonPath('history.total', 1)
            ->assertJsonPath(
                'history.data.0.query',
                'Research methodology'
            )
            ->assertJsonPath('statistics.total_searches', 1);
    }

    public function test_history_can_be_filtered_by_date(): void
    {
        $user = User::factory()->create();

        $organization = $this->createWorkspace($user);

        $first = $this->createLog($user, $organization);

        $first->forceFill([
            'created_at' => '2026-12-01 10:00:00',
        ])->save();

        $second = $this->createLog($user, $organization);

        $second->forceFill([
            'created_at' => '2026-12-10 10:00:00',
        ])->save();

        $this->actingAs($user)
            ->getJson(
                $this->historyUrl($organization)
                . '?date_from=2026-12-05&date_to=2026-12-11'
            )
            ->assertOk()
            ->assertJsonPath('history.total', 1)
            ->assertJsonPath(
                'history.data.0.id',
                $second->id
            );
    }

    public function test_invalid_date_range_is_rejected(): void
    {
        $user = User::factory()->create();

        $organization = $this->createWorkspace($user);

        $this->actingAs($user)
            ->getJson(
                $this->historyUrl($organization)
                . '?date_from=2026-12-11&date_to=2026-12-01'
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date_to');
    }

    public function test_history_is_paginated(): void
    {
        $user = User::factory()->create();

        $organization = $this->createWorkspace($user);

        for ($i = 1; $i <= 25; $i++) {

            $this->createLog(
                $user,
                $organization,
                ['query' => "Question {$i}"]
            );
        }

        $this->actingAs($user)
            ->getJson($this->historyUrl($organization))
            ->assertOk()
            ->assertJsonCount(20, 'history.data')
            ->assertJsonPath('history.total', 25)
            ->assertJsonPath('history.last_page', 2)
            ->assertJsonPath('statistics.total_searches', 25);

        $this->actingAs($user)
            ->getJson(
                $this->historyUrl($organization) . '?page=2'
            )
            ->assertOk()
            ->assertJsonCount(5, 'history.data')
            ->assertJsonPath('history.current_page', 2);
    }

    public function test_history_statistics_are_calculated(): void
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
            ]
        );

        $response = $this->actingAs($user)
            ->getJson($this->historyUrl($organization))
            ->assertOk();

        $statistics = $response->json('statistics');

        $this->assertSame(
            2,
            $statistics['total_searches']
        );

        $this->assertEquals(
            2000,
            $statistics['average_response_ms']
        );

        $this->assertEquals(
            200,
            $statistics['average_retrieval_ms']
        );

        $this->assertEquals(
            300,
            $statistics['average_ttft_ms']
        );

        $this->assertSame(
            300,
            $statistics['total_input_tokens']
        );

        $this->assertSame(
            200,
            $statistics['total_output_tokens']
        );
    }

    public function test_empty_history_returns_empty_results(): void
    {
        $user = User::factory()->create();

        $organization = $this->createWorkspace($user);

        $this->actingAs($user)
            ->getJson($this->historyUrl($organization))
            ->assertOk()
            ->assertJsonCount(0, 'history.data')
            ->assertJsonPath('statistics.total_searches', 0)
            ->assertJsonPath(
                'statistics.average_response_ms',
                null
            );
    }

    public function test_unauthenticated_user_cannot_access_history(): void
    {
        $owner = User::factory()->create();

        $organization = $this->createWorkspace($owner);

        $this->getJson($this->historyUrl($organization))
            ->assertUnauthorized();
    }
}
