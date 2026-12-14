<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Organization extends Model
{
    protected $fillable = [
        'name',
        'description',
    ];

    protected $hidden = [
        'logo_path',
    ];

    protected $appends = [
        'logo_url',
    ];

    public function documents()
    {
        return $this->hasMany(Document::class);
    }

    public function collections()
    {
        return $this->hasMany(DocumentCollection::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    public function roleFor(User $user): ?string
    {
        return $this->users()
            ->where('users.id', $user->id)
            ->first()
            ?->pivot->role;
    }

    public function getLogoUrlAttribute(): ?string
    {
        if (! $this->logo_path) {
            return null;
        }

        return route(
            'workspace-logo.show',
            [
                'organization' => $this->id,
                'v' => basename($this->logo_path),
            ],
            false
        );
    }
}
