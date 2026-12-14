<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkspaceSettingsTest extends TestCase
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

        Storage::fake('local');

        $this->owner = User::factory()->create();
        $this->admin = User::factory()->create();
        $this->member = User::factory()->create();
        $this->viewer = User::factory()->create();
        $this->outsider = User::factory()->create();

        $this->organization = Organization::create([
            'name' => 'Workspace Settings Test',
            'description' => 'Original description',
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
        return "/organizations/{$this->organization->id}";
    }

    private function logo(
        string $name = 'logo.png'
    ): UploadedFile {
        return UploadedFile::fake()->createWithContent(
            $name,
            base64_decode(
                'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAFklEQVR4nGNMTvvIwMDAxMDAwMDAAAAUVAG+nM0ffgAAAABJRU5ErkJggg=='
            )
        );
    }

    public function test_owner_can_update_workspace_settings(): void
    {
        $this->actingAs($this->owner)
            ->patchJson($this->endpoint(), [
                'name' => 'Updated Workspace',
                'description' => 'Updated description',
            ])
            ->assertOk()
            ->assertJsonPath(
                'name',
                'Updated Workspace'
            )
            ->assertJsonPath(
                'description',
                'Updated description'
            );

        $this->assertDatabaseHas('organizations', [
            'id' => $this->organization->id,
            'name' => 'Updated Workspace',
            'description' => 'Updated description',
        ]);
    }

    public function test_admin_can_update_workspace_settings(): void
    {
        $this->actingAs($this->admin)
            ->patchJson($this->endpoint(), [
                'name' => 'Admin Updated Workspace',
                'description' => 'Admin description',
            ])
            ->assertOk();
    }

    public function test_name_update_preserves_description(): void
    {
        $this->actingAs($this->owner)
            ->patchJson($this->endpoint(), [
                'name' => 'Renamed Workspace',
            ])
            ->assertOk()
            ->assertJsonPath(
                'description',
                'Original description'
            );
    }

    public function test_description_can_be_removed(): void
    {
        $this->actingAs($this->owner)
            ->patchJson($this->endpoint(), [
                'name' => $this->organization->name,
                'description' => null,
            ])
            ->assertOk();

        $this->assertNull(
            $this->organization->fresh()->description
        );
    }

    public function test_description_length_is_validated(): void
    {
        $this->actingAs($this->owner)
            ->patchJson($this->endpoint(), [
                'name' => $this->organization->name,
                'description' => str_repeat('a', 1001),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('description');
    }

    public function test_member_cannot_update_settings(): void
    {
        $this->actingAs($this->member)
            ->patchJson($this->endpoint(), [
                'name' => 'Unauthorized Change',
            ])
            ->assertForbidden();
    }

    public function test_viewer_cannot_update_settings(): void
    {
        $this->actingAs($this->viewer)
            ->patchJson($this->endpoint(), [
                'name' => 'Unauthorized Change',
            ])
            ->assertForbidden();
    }

    public function test_outsider_cannot_update_settings(): void
    {
        $this->actingAs($this->outsider)
            ->patchJson($this->endpoint(), [
                'name' => 'Unauthorized Change',
            ])
            ->assertForbidden();
    }

    public function test_owner_can_upload_workspace_logo(): void
    {
        $this->actingAs($this->owner)
            ->postJson($this->endpoint().'/logo', [
                'logo' => $this->logo(),
            ])
            ->assertOk()
            ->assertJsonStructure([
                'message',
                'organization' => [
                    'id',
                    'name',
                    'logo_url',
                ],
            ])
            ->assertJsonMissingPath(
                'organization.logo_path'
            );

        $path = $this->organization
            ->fresh()
            ->logo_path;

        $this->assertNotNull($path);

        Storage::disk('local')->assertExists($path);
    }

    public function test_admin_can_upload_workspace_logo(): void
    {
        $this->actingAs($this->admin)
            ->postJson($this->endpoint().'/logo', [
                'logo' => $this->logo(),
            ])
            ->assertOk();
    }

    public function test_viewer_cannot_upload_logo(): void
    {
        $this->actingAs($this->viewer)
            ->postJson($this->endpoint().'/logo', [
                'logo' => $this->logo(),
            ])
            ->assertForbidden();
    }

    public function test_member_cannot_remove_logo(): void
    {
        $this->actingAs($this->member)
            ->deleteJson($this->endpoint().'/logo')
            ->assertForbidden();
    }

    public function test_replacing_logo_deletes_old_file(): void
    {
        $this->actingAs($this->owner)
            ->postJson($this->endpoint().'/logo', [
                'logo' => $this->logo('first.png'),
            ])
            ->assertOk();

        $oldPath = $this->organization
            ->fresh()
            ->logo_path;

        $this->postJson($this->endpoint().'/logo', [
            'logo' => $this->logo('second.png'),
        ])->assertOk();

        $newPath = $this->organization
            ->fresh()
            ->logo_path;

        $this->assertNotSame($oldPath, $newPath);

        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($newPath);
    }

    public function test_owner_can_remove_logo(): void
    {
        $this->actingAs($this->owner)
            ->postJson($this->endpoint().'/logo', [
                'logo' => $this->logo(),
            ])
            ->assertOk();

        $path = $this->organization
            ->fresh()
            ->logo_path;

        $this->deleteJson($this->endpoint().'/logo')
            ->assertOk()
            ->assertJsonPath(
                'organization.logo_url',
                null
            );

        $this->assertNull(
            $this->organization->fresh()->logo_path
        );

        Storage::disk('local')->assertMissing($path);
    }

    public function test_invalid_logo_is_rejected(): void
    {
        $this->actingAs($this->owner)
            ->postJson($this->endpoint().'/logo', [
                'logo' => UploadedFile::fake()
                    ->createWithContent(
                        'document.pdf',
                        'Not an image.'
                    ),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('logo');
    }

    public function test_large_logo_is_rejected(): void
    {
        $this->actingAs($this->owner)
            ->postJson($this->endpoint().'/logo', [
                'logo' => $this->logo()->size(3072),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('logo');
    }

    public function test_workspace_member_can_view_logo(): void
    {
        $this->actingAs($this->owner)
            ->postJson($this->endpoint().'/logo', [
                'logo' => $this->logo(),
            ])
            ->assertOk();

        $this->actingAs($this->member)
            ->get($this->endpoint().'/logo')
            ->assertOk()
            ->assertHeader(
                'Content-Type',
                'image/png'
            );
    }

    public function test_outsider_cannot_view_logo(): void
    {
        $this->actingAs($this->owner)
            ->postJson($this->endpoint().'/logo', [
                'logo' => $this->logo(),
            ])
            ->assertOk();

        $this->actingAs($this->outsider)
            ->getJson($this->endpoint().'/logo')
            ->assertForbidden();
    }

    public function test_guest_cannot_upload_logo(): void
    {
        $this->postJson($this->endpoint().'/logo', [
            'logo' => $this->logo(),
        ])->assertUnauthorized();
    }

    public function test_deleting_workspace_also_deletes_logo(): void
    {
        $this->actingAs($this->owner)
            ->postJson($this->endpoint().'/logo', [
                'logo' => $this->logo(),
            ])
            ->assertOk();

        $path = $this->organization
            ->fresh()
            ->logo_path;

        $this->deleteJson($this->endpoint())
            ->assertNoContent();

        $this->assertDatabaseMissing('organizations', [
            'id' => $this->organization->id,
        ]);

        Storage::disk('local')->assertMissing($path);
    }
}
