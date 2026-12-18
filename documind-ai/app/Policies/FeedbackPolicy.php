<?php

namespace App\Policies;

use App\Models\Feedback;
use App\Models\User;

/**
 * Global feedback is visible only to platform administrators
 * (config feedback.admin_user_ids: immutable account IDs), never to workspace owners/admins.
 */
class FeedbackPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isPlatformAdmin();
    }

    public function view(User $user, Feedback $feedback): bool
    {
        return $user->isPlatformAdmin();
    }

    public function update(User $user, Feedback $feedback): bool
    {
        return $user->isPlatformAdmin();
    }
}
