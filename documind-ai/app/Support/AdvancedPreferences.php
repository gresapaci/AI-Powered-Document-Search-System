<?php

namespace App\Support;

use App\Models\User;

class AdvancedPreferences
{
    public static function get(User $user): array
    {
        $saved = $user->advanced_preferences ?? [];
        if (is_string($saved)) {
            $saved = json_decode($saved, true) ?: [];
        }

        return array_replace([
            'language' => 'en',
            'answer_style' => 'concise',
            'page_size' => 25,
            'notifications' => true,
            'chat_model' => config('documind_advanced.default_model'),
        ], array_intersect_key((array) $saved, array_flip([
            'language', 'answer_style', 'page_size',
            'notifications', 'chat_model',
        ])));
    }
}
