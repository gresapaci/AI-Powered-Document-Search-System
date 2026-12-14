<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserPreferencesTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_theme_is_light(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/user/preferences')
            ->assertOk()
            ->assertJsonPath(
                'theme_preference',
                'light'
            );
    }

    public function test_user_can_select_dark_mode(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson('/user/preferences', [
                'theme_preference' => 'dark',
            ])
            ->assertOk()
            ->assertJsonPath(
                'theme_preference',
                'dark'
            );

        $this->assertSame(
            'dark',
            $user->fresh()->theme_preference
        );
    }

    public function test_user_can_select_system_mode(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson('/user/preferences', [
                'theme_preference' => 'system',
            ])
            ->assertOk();

        $this->assertSame(
            'system',
            $user->fresh()->theme_preference
        );
    }

    public function test_user_can_return_to_light_mode(): void
    {
        $user = User::factory()->create();

        $user->forceFill([
            'theme_preference' => 'dark',
        ])->save();

        $this->actingAs($user)
            ->patchJson('/user/preferences', [
                'theme_preference' => 'light',
            ])
            ->assertOk();

        $this->assertSame(
            'light',
            $user->fresh()->theme_preference
        );
    }

    public function test_invalid_theme_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson('/user/preferences', [
                'theme_preference' => 'invalid-theme',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(
                'theme_preference'
            );
    }

    public function test_theme_preference_is_required(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson('/user/preferences', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(
                'theme_preference'
            );
    }

    public function test_theme_preference_is_isolated_per_user(): void
    {
        $user = User::factory()->create();

        $otherUser = User::factory()->create();

        $this->actingAs($user)
            ->patchJson('/user/preferences', [
                'theme_preference' => 'dark',
                'user_id' => $otherUser->id,
            ])
            ->assertOk();

        $this->assertSame(
            'dark',
            $user->fresh()->theme_preference
        );

        $this->assertSame(
            'light',
            $otherUser->fresh()->theme_preference
        );
    }

    public function test_saved_theme_can_be_retrieved(): void
    {
        $user = User::factory()->create();

        $user->forceFill([
            'theme_preference' => 'dark',
        ])->save();

        $this->actingAs($user)
            ->getJson('/user/preferences')
            ->assertOk()
            ->assertJsonPath(
                'theme_preference',
                'dark'
            );
    }

    public function test_guest_cannot_read_preferences(): void
    {
        $this->getJson('/user/preferences')
            ->assertUnauthorized();
    }

    public function test_guest_cannot_update_preferences(): void
    {
        $this->patchJson('/user/preferences', [
            'theme_preference' => 'dark',
        ])->assertUnauthorized();
    }
}
