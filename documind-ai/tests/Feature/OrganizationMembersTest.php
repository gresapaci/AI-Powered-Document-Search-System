<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationMembersTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $admin;

    private User $member;

    private User $viewer;

    private User $outsider;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->admin = User::factory()->create();
        $this->member = User::factory()->create();
        $this->viewer = User::factory()->create();
        $this->outsider = User::factory()->create();

        $this->organization = Organization::create([
            'name' => 'Members Test Workspace',
        ]);

        $this->organization->users()->attach([
            $this->owner->id => ['role' => 'owner'],
            $this->admin->id => ['role' => 'admin'],
            $this->member->id => ['role' => 'member'],
            $this->viewer->id => ['role' => 'viewer'],
        ]);
    }

    private function endpoint(): string
    {
        return "/organizations/{$this->organization->id}/members";
    }

    public function test_member_can_list_workspace_members(): void
    {
        $this->actingAs($this->member)
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonCount(4)
            ->assertJsonStructure([
                '*' => [
                    'id',
                    'name',
                    'email',
                    'role',
                    'joined_at',
                ],
            ])
            ->assertJsonMissingPath('0.password');
    }

    public function test_outsider_cannot_list_members(): void
    {
        $this->actingAs($this->outsider)
            ->getJson($this->endpoint())
            ->assertForbidden();
    }

    public function test_viewer_can_list_members(): void
    {
        $this->actingAs($this->viewer)
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonCount(4);
    }

    public function test_owner_can_add_admin(): void
    {
        $this->actingAs($this->owner)
            ->postJson($this->endpoint(), [
                'email' => $this->outsider->email,
                'role' => 'admin',
            ])
            ->assertCreated();

        $this->assertDatabaseHas('organization_user', [
            'organization_id' => $this->organization->id,
            'user_id' => $this->outsider->id,
            'role' => 'admin',
        ]);
    }

    public function test_admin_can_add_member(): void
    {
        $this->actingAs($this->admin)
            ->postJson($this->endpoint(), [
                'email' => $this->outsider->email,
                'role' => 'member',
            ])
            ->assertCreated();
    }

    public function test_admin_cannot_add_admin(): void
    {
        $this->actingAs($this->admin)
            ->postJson($this->endpoint(), [
                'email' => $this->outsider->email,
                'role' => 'admin',
            ])
            ->assertForbidden();
    }

    public function test_viewer_cannot_add_member(): void
    {
        $this->actingAs($this->viewer)
            ->postJson($this->endpoint(), [
                'email' => $this->outsider->email,
                'role' => 'member',
            ])
            ->assertForbidden();
    }

    public function test_duplicate_membership_is_rejected(): void
    {
        $this->actingAs($this->owner)
            ->postJson($this->endpoint(), [
                'email' => $this->member->email,
                'role' => 'viewer',
            ])
            ->assertStatus(409);
    }

    public function test_unknown_email_is_rejected(): void
    {
        $this->actingAs($this->owner)
            ->postJson($this->endpoint(), [
                'email' => 'unknown@example.test',
                'role' => 'member',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_owner_can_update_member_role(): void
    {
        $this->actingAs($this->owner)
            ->patchJson(
                $this->endpoint()."/{$this->member->id}",
                ['role' => 'viewer']
            )
            ->assertOk();

        $this->assertDatabaseHas('organization_user', [
            'organization_id' => $this->organization->id,
            'user_id' => $this->member->id,
            'role' => 'viewer',
        ]);
    }

    public function test_admin_cannot_update_member_role(): void
    {
        $this->actingAs($this->admin)
            ->patchJson(
                $this->endpoint()."/{$this->member->id}",
                ['role' => 'viewer']
            )
            ->assertForbidden();
    }

    public function test_owner_role_cannot_be_changed(): void
    {
        $this->actingAs($this->owner)
            ->patchJson(
                $this->endpoint()."/{$this->owner->id}",
                ['role' => 'member']
            )
            ->assertForbidden();
    }

    public function test_owner_can_remove_member_without_deleting_account(): void
    {
        $this->actingAs($this->owner)
            ->deleteJson(
                $this->endpoint()."/{$this->member->id}"
            )
            ->assertOk();

        $this->assertDatabaseMissing('organization_user', [
            'organization_id' => $this->organization->id,
            'user_id' => $this->member->id,
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $this->member->id,
        ]);

        $this->actingAs($this->member)
            ->getJson($this->endpoint())
            ->assertForbidden();
    }

    public function test_admin_cannot_remove_member(): void
    {
        $this->actingAs($this->admin)
            ->deleteJson(
                $this->endpoint()."/{$this->member->id}"
            )
            ->assertForbidden();
    }

    public function test_owner_cannot_be_removed(): void
    {
        $this->actingAs($this->owner)
            ->deleteJson(
                $this->endpoint()."/{$this->owner->id}"
            )
            ->assertForbidden();
    }

    public function test_non_member_cannot_be_removed(): void
    {
        $this->actingAs($this->owner)
            ->deleteJson(
                $this->endpoint()."/{$this->outsider->id}"
            )
            ->assertNotFound();
    }

    public function test_guest_cannot_list_members(): void
    {
        $this->getJson($this->endpoint())
            ->assertUnauthorized();
    }
}
