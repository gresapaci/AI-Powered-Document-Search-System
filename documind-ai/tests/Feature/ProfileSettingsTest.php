<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_update_name(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->putJson('/user/profile-information', [
                'name' => 'Updated Name',
                'email' => $user->email,
            ])
            ->assertSuccessful();

        $this->assertSame(
            'Updated Name',
            $user->fresh()->name
        );
    }

    public function test_user_can_update_email_with_current_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('CurrentPassword123!'),
        ]);

        $this->actingAs($user)
            ->putJson('/user/profile-information', [
                'name' => $user->name,
                'email' => 'updated@example.test',
                'current_password' => 'CurrentPassword123!',
            ])
            ->assertSuccessful();

        $this->assertSame(
            'updated@example.test',
            $user->fresh()->email
        );

        $this->assertNull(
            $user->fresh()->email_verified_at
        );
    }

    public function test_email_change_requires_current_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->putJson('/user/profile-information', [
                'name' => $user->name,
                'email' => 'updated@example.test',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');
    }

    public function test_wrong_password_prevents_email_change(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('CurrentPassword123!'),
        ]);

        $this->actingAs($user)
            ->putJson('/user/profile-information', [
                'name' => $user->name,
                'email' => 'updated@example.test',
                'current_password' => 'WrongPassword123!',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');

        $this->assertSame(
            $user->email,
            $user->fresh()->email
        );
    }

    public function test_duplicate_email_is_rejected(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('CurrentPassword123!'),
        ]);

        $otherUser = User::factory()->create();

        $this->actingAs($user)
            ->putJson('/user/profile-information', [
                'name' => $user->name,
                'email' => $otherUser->email,
                'current_password' => 'CurrentPassword123!',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_invalid_email_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->putJson('/user/profile-information', [
                'name' => $user->name,
                'email' => 'invalid-email',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_empty_name_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->putJson('/user/profile-information', [
                'name' => '',
                'email' => $user->email,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_user_can_change_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('CurrentPassword123!'),
        ]);

        $this->actingAs($user)
            ->putJson('/user/password', [
                'current_password' => 'CurrentPassword123!',
                'password' => 'NewSecurePassword456!',
                'password_confirmation' => 'NewSecurePassword456!',
            ])
            ->assertSuccessful();

        $this->assertTrue(
            Hash::check(
                'NewSecurePassword456!',
                $user->fresh()->password
            )
        );

        $this->assertFalse(
            Hash::check(
                'CurrentPassword123!',
                $user->fresh()->password
            )
        );
    }

    public function test_incorrect_current_password_is_rejected(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('CurrentPassword123!'),
        ]);

        $this->actingAs($user)
            ->putJson('/user/password', [
                'current_password' => 'WrongPassword123!',
                'password' => 'NewSecurePassword456!',
                'password_confirmation' => 'NewSecurePassword456!',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');

        $this->assertTrue(
            Hash::check(
                'CurrentPassword123!',
                $user->fresh()->password
            )
        );
    }

    public function test_password_confirmation_must_match(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('CurrentPassword123!'),
        ]);

        $this->actingAs($user)
            ->putJson('/user/password', [
                'current_password' => 'CurrentPassword123!',
                'password' => 'NewSecurePassword456!',
                'password_confirmation' => 'DifferentPassword789!',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_guest_cannot_update_profile(): void
    {
        $this->putJson('/user/profile-information', [
            'name' => 'Unauthorized User',
            'email' => 'guest@example.test',
        ])->assertUnauthorized();
    }

    public function test_guest_cannot_change_password(): void
    {
        $this->putJson('/user/password', [
            'current_password' => 'CurrentPassword123!',
            'password' => 'NewSecurePassword456!',
            'password_confirmation' => 'NewSecurePassword456!',
        ])->assertUnauthorized();
    }
}
