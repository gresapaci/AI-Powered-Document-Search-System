<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_create_organization(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->postJson('/organizations', [
                'name' => 'Tech Solutions',
            ]);

        $response->assertCreated();

        $this->assertDatabaseHas('organization_user', [
            'organization_id' => $response->json('id'),
            'user_id' => $user->id,
            'role' => 'owner',
        ]);
    }

    public function test_user_cannot_view_other_organization(): void
    {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();

        $organization = Organization::create([
            'name' => 'Private Organization',
        ]);

        $organization->users()->attach($owner->id, [
            'role' => 'owner',
        ]);

        $this->actingAs($outsider)
            ->getJson("/organizations/{$organization->id}")
            ->assertForbidden();
    }

    public function test_viewer_cannot_delete_organization(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();

        $organization = Organization::create([
            'name' => 'Test Organization',
        ]);

        $organization->users()->attach($owner->id, [
            'role' => 'owner',
        ]);

        $organization->users()->attach($viewer->id, [
            'role' => 'viewer',
        ]);

        $this->actingAs($viewer)
            ->deleteJson("/organizations/{$organization->id}")
            ->assertForbidden();
    }

    public function test_user_only_lists_own_organizations(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $organizationA = Organization::create([
            'name' => 'Organization A',
        ]);

        $organizationB = Organization::create([
            'name' => 'Organization B',
        ]);

        $organizationA->users()->attach($user->id, [
            'role' => 'owner',
        ]);

        $organizationB->users()->attach($otherUser->id, [
            'role' => 'owner',
        ]);

        $this->actingAs($user)
            ->getJson('/organizations')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $organizationA->id);
    }

    public function test_admin_cannot_assign_admin_role(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $newMember = User::factory()->create();

        $organization = Organization::create([
            'name' => 'Test Organization',
        ]);

        $organization->users()->attach($owner->id, [
            'role' => 'owner',
        ]);

        $organization->users()->attach($admin->id, [
            'role' => 'admin',
        ]);

        $this->actingAs($admin)
            ->postJson(
                "/organizations/{$organization->id}/members",
                [
                    'email' => $newMember->email,
                    'role' => 'admin',
                ]
            )
            ->assertForbidden();
    }
}
