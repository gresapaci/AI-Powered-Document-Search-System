<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'profile_photo_path'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public function organizations()
    {
        return $this->belongsToMany(Organization::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * Platform administrators are an allowlist of immutable account IDs set
     * by the server operator (PLATFORM_ADMIN_USER_IDS). Neither workspace
     * roles nor the email address, name or any request input can grant it.
     */
    public function isPlatformAdmin(): bool
    {
        return $this->exists
            && $this->getKey() !== null
            && in_array((int) $this->getKey(), config('feedback.admin_user_ids', []), true);
    }

    public function profilePhotoUrl(): ?string
    {
        if (! $this->profile_photo_path) {
            return null;
        }

        return route(
            'profile-photo.show',
            [
                'user' => $this->id,
                'v' => basename($this->profile_photo_path),
            ],
            false
        );
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'advanced_preferences' => 'array',
        ];
    }
}
