<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class WorkspaceActivity
{
    public static function record(
        int $org, ?int $actor, string $event,
        ?string $type = null, ?int $id = null
    ): void {
        DB::table('workspace_activity')->insert([
            'organization_id' => $org,
            'actor_id' => $actor,
            'event' => $event,
            'subject_type' => $type,
            'subject_id' => $id,
            'created_at' => now(),
        ]);
    }

    public static function notify(int $org, User $user, string $message): void
    {
        if (! AdvancedPreferences::get($user)['notifications']) {
            return;
        }
        if (! DB::table('organization_user')
            ->where('organization_id', $org)
            ->where('user_id', $user->id)->exists()) {
            return;
        }

        DB::table('workspace_notifications')->insert([
            'organization_id' => $org,
            'user_id' => $user->id,
            'message' => mb_substr($message, 0, 255),
            'created_at' => now(),
        ]);
    }
}
