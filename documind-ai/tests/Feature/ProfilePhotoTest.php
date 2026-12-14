<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfilePhotoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private function photo(
        string $name = 'avatar.png'
    ): UploadedFile {
        return UploadedFile::fake()->createWithContent(
            $name,
            base64_decode(
                'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAFklEQVR4nGNMTvvIwMDAxMDAwMDAAAAUVAG+nM0ffgAAAABJRU5ErkJggg=='
            )
        );
    }

    public function test_user_can_upload_profile_photo(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/user/profile-photo', [
                'photo' => $this->photo(),
            ])
            ->assertOk()
            ->assertJsonStructure([
                'message',
                'user' => [
                    'id',
                    'name',
                    'email',
                    'profile_photo_url',
                ],
            ])
            ->assertJsonMissingPath(
                'user.profile_photo_path'
            );

        $user->refresh();

        $this->assertNotNull(
            $user->profile_photo_path
        );

        Storage::disk('local')->assertExists(
            $user->profile_photo_path
        );
    }

    public function test_user_can_replace_profile_photo(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/user/profile-photo', [
                'photo' => $this->photo('first.png'),
            ])
            ->assertOk();

        $oldPath = $user->fresh()->profile_photo_path;

        $this->postJson('/user/profile-photo', [
            'photo' => $this->photo('second.png'),
        ])->assertOk();

        $newPath = $user->fresh()->profile_photo_path;

        $this->assertNotSame($oldPath, $newPath);

        Storage::disk('local')->assertMissing(
            $oldPath
        );

        Storage::disk('local')->assertExists(
            $newPath
        );
    }

    public function test_user_can_remove_profile_photo(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/user/profile-photo', [
                'photo' => $this->photo(),
            ])
            ->assertOk();

        $path = $user->fresh()->profile_photo_path;

        $this->deleteJson('/user/profile-photo')
            ->assertOk()
            ->assertJsonPath(
                'user.profile_photo_url',
                null
            );

        $this->assertNull(
            $user->fresh()->profile_photo_path
        );

        Storage::disk('local')->assertMissing($path);
    }

    public function test_invalid_file_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/user/profile-photo', [
                'photo' => UploadedFile::fake()
                    ->createWithContent(
                        'document.pdf',
                        'Not an image.'
                    ),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('photo');
    }

    public function test_large_photo_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/user/profile-photo', [
                'photo' => $this->photo()->size(3072),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('photo');
    }

    public function test_user_can_view_own_photo(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/user/profile-photo', [
                'photo' => $this->photo(),
            ])
            ->assertOk();

        $this->get(
            "/users/{$user->id}/profile-photo"
        )->assertOk()
            ->assertHeader(
                'Content-Type',
                'image/png'
            );
    }

    public function test_workspace_member_can_view_teammate_photo(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();

        $organization = Organization::create([
            'name' => 'Photo Test Workspace',
        ]);

        $organization->users()->attach([
            $owner->id => ['role' => 'owner'],
            $member->id => ['role' => 'member'],
        ]);

        $this->actingAs($owner)
            ->postJson('/user/profile-photo', [
                'photo' => $this->photo(),
            ])
            ->assertOk();

        $this->actingAs($member)
            ->get(
                "/users/{$owner->id}/profile-photo"
            )
            ->assertOk();
    }

    public function test_outsider_cannot_view_photo(): void
    {
        $user = User::factory()->create();
        $outsider = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/user/profile-photo', [
                'photo' => $this->photo(),
            ])
            ->assertOk();

        $this->actingAs($outsider)
            ->getJson(
                "/users/{$user->id}/profile-photo"
            )
            ->assertForbidden();
    }

    public function test_missing_photo_returns_not_found(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson(
                "/users/{$user->id}/profile-photo"
            )
            ->assertNotFound();
    }

    public function test_guest_cannot_upload_photo(): void
    {
        $this->postJson('/user/profile-photo', [
            'photo' => $this->photo(),
        ])->assertUnauthorized();
    }

    public function test_guest_cannot_remove_photo(): void
    {
        $this->deleteJson('/user/profile-photo')
            ->assertUnauthorized();
    }

    public function test_guest_cannot_view_photo(): void
    {
        $user = User::factory()->create();

        $this->getJson(
            "/users/{$user->id}/profile-photo"
        )->assertUnauthorized();
    }
}
